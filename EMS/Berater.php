<?php

declare(strict_types=1);

/**
 * EMS, Teil der Klasse EMS (0.121.0, 30.12.2026): Einrichtungsberater (Konzept EMS-Einrichtungsassistent-Konzept.md).
 * Liest den Objektbaum (nur lesend: IPS_GetInstanceList, IPS_GetInstance, IPS_GetModule) und fragt ab, was dort nicht
 * steht (Tarif, netzdienliche Angebote, §14a, Fahrzeug, Wärme, Komfort). Ergebnis: Liste "vorhanden / empfohlen / nützlich /
 * fremdes Modul vorhanden" im Panel "🧭 Einrichtungsberater". Installiert nichts, schreibt keine Eigenschaften, nur das
 * eigene Attribut BeraterAntworten. Assistent = PopupAlert mit festen Seiten (SUITE.md "Einrichtungsassistent", Regeln 1-8).
 */
trait EMSBerater
{
    /** Präfix im Objektbaum => Schlüssel des NRG-Stack-Bausteins. */
    private const BERATER_PREFIX = array(
        'SPOT' => 'spot', 'TIBBERGR' => 'tibber', 'NTP' => 'ntp', 'SGW' => 'sgw', 'SBH' => 'sbh', 'SBHE' => 'sbh',
        'PVF' => 'pvf', 'LFC' => 'lfc', 'WHUB' => 'whub',
        'MHUB' => 'mhub', 'MHUBV' => 'mhub', 'MHUBE' => 'mhub', 'RAVG' => 'ravg', 'RAUM' => 'raum',
        'IHUB' => 'ihub', 'GWET' => 'gwet',
        'CHUB' => 'chub', 'OHUBL' => 'ohub', 'OHUB' => 'ohub', 'CHEEB' => 'cheeb', 'TESSIE' => 'tessie', 'NRGCD' => 'bmw',
        'HEISHA' => 'heisha', 'WPHUB' => 'wphub', 'WPISM8' => 'wphub', 'WPMBHUB' => 'wpmb', 'WPEEB' => 'wpeeb', 'WPBSBL' => 'wpbsb',
        'SAMEHS' => 'samehs', 'CWIFI' => 'cwifi', 'CWIFIG' => 'cwifi', 'RLT' => 'rlt', 'VSCH' => 'vsch', 'IRKLIMA' => 'irhub',
        'NRGDASH' => 'dash', 'SZR' => 'szr', 'ARDOK' => 'ardok', 'BWACH' => 'bwach', 'EEBGW' => 'eebgw', 'MBSLV' => 'mbslv',
    );

    /** Bausteine: Schlüssel => [Store-Name, Kurznutzen (englischer Quelltext, Übersetzung in locale.json)]. */
    private const BERATER_BAUSTEINE = array(
        'spot'   => array('NRG-Stack Börsenpreis', 'Exchange prices per quarter hour, today and tomorrow – the basis of the day plan.'),
        'tibber' => array('NRG-Stack Tibber Grid Rewards', 'Lets Tibber shift the car charging and pays for it; the EMS then stays out of the way.'),
        'ntp'    => array('NRG-Stack Netztransparenz', 'Knows the hours with negative prices (EEG § 51) in which feeding in brings nothing.'),
        'sgw'    => array('NRG-Stack StromGedacht', 'Grid traffic light for Baden-Württemberg: use power when the grid is relieved.'),
        'sbh'    => array('NRG-Stack SteuerboxHub', 'Reads the dimming signal of the grid operator (§14a) so wallbox and heat pump follow it automatically.'),
        'pvf'    => array('NRG-Stack Prognose (PV-Prognose)', 'Predicts tomorrow\'s solar yield; avoids charging the battery from the grid when the sun will do it.'),
        'lfc'    => array('NRG-Stack Prognose (Lastprognose)', 'Predicts the house consumption per quarter hour so the battery lasts until morning.'),
        'whub'   => array('WarnHub', 'Official weather and civil-protection warnings; shading and ventilation can react.'),
        'mhub'   => array('NRG-Stack MeterHub', 'Brings grid, PV and consumption meters together – the basis of the honest balance.'),
        'ravg'   => array('DG65-Toolkit Messwertrechner', 'Smooths jumpy measurements.'),
        'raum'   => array('DG65-Toolkit Raumstruktur', 'Describes rooms and devices once; heating, shading and ventilation find their sensors there.'),
        'ihub'   => array('NRG-Stack InverterHub', 'Hybrid inverters of many brands with uniform control: charge, hold, discharge.'),
        'gwet'   => array('GoodweET', 'GoodWe ET with direct access to its EMS modes.'),
        'chub'   => array('NRG-Stack ChargerHub', 'Wallboxes of several brands: solar surplus or cheapest time window.'),
        'ohub'   => array('NRG-Stack OCPPHub', 'Wallboxes that speak OCPP, without cloud.'),
        'cheeb'  => array('ChargerEEBUSHub', 'Wallboxes via EEBUS.'),
        'tessie' => array('NRG-Stack Tessie', 'State of charge of the Tesla; the EMS charges exactly to the target by departure.'),
        'bmw'    => array('BMW CarData', 'State of charge of the BMW via the NRG-Stack vehicle contract.'),
        'heisha' => array('NRG-Stack HeishaMon', 'Panasonic heat pump via HeishaMon: heat when power is cheap or self-made.'),
        'wphub'  => array('NRG-Stack WPHub', 'Heat pumps via manufacturer cloud.'),
        'wpmb'   => array('NRG-Stack WPModbusHub', 'Heat pumps via local Modbus.'),
        'wpeeb'  => array('WPEEBUSHub', 'Heat pumps via EEBUS.'),
        'wpbsb'  => array('NRG-Stack WPBsbLan', 'Heating systems with BSB/LPB bus via BSB-LAN.'),
        'samehs' => array('NRG-Stack SamsungEhs', 'Samsung EHS heat pumps via Modbus.'),
        'cwifi'  => array('NRG-Stack CometWiFi', 'Radiator thermostats room by room.'),
        'rlt'    => array('NRG-Stack RLTHub', 'Ventilation with heat recovery.'),
        'vsch'   => array('NRG-Stack Verschattung', 'Shutters and awnings as free heating and cooling.'),
        'irhub'  => array('IRHub', 'Air conditioners via infrared.'),
        'dash'   => array('NRG-Stack Dashboard', 'Shows plan, energy flow and the honest balance at a glance.'),
        'szr'    => array('NRG-Stack Szenariorechner', 'Calculates with your own data what a bigger battery or another tariff would bring.'),
        'ardok'  => array('DG65-Toolkit Archiv-Doktor', 'Finds gaps and jumps in the archive before they distort the balance.'),
        'bwach'  => array('DG65-Toolkit Batteriewächter', 'Reports empty sensor batteries in time.'),
        'eebgw'  => array('EEBUSGateway', 'Bridge for all EEBUS devices.'),
        'mbslv'  => array('NRG-Stack ModbusServer', 'Passes Symcon values on to other devices via Modbus.'),
    );

    /** Netzdienliche Angebote (Recherche 30.12.2026, ohne Beträge, weil sie sich oft ändern): [Schlüssel, Name, Erklärung, Folge fürs EMS]. */
    private const BERATER_FLEX = array(
        array('tibber_gr', 'Tibber Grid Rewards', 'Tibber shifts the charging of the electric car and credits you for it (home battery and heating announced).', ''),
        array('octopus_io', 'Intelligent Octopus', 'Octopus Energy controls the charging of the electric car and pays a bonus per smartly charged kWh.', 'car'),
        array('v2g', 'Bidirectional charging with bonus', 'E.ON with BMW, Mercedes-Benz with The Mobility House, VW/Elli or Octopus with Ford pay for every hour the car is plugged in and released to them; the car also feeds back.', 'car'),
        array('hems', 'Complete system with own control', 'Providers such as 1KOMMA5° (Heartbeat), sonnen or Enpal control battery, wallbox and heat pump themselves via their cloud.', 'all'),
        array('vpp', 'Battery in a virtual power plant', 'A provider (e.g. Lichtblick, Next Kraftwerke, from 2027 also Rabot for small PV systems) charges and discharges your home battery for the electricity market and pays a flat rate or a share.', 'battery'),
        array('other', 'Another offer', 'Any other contract in which a provider controls one of your devices.', 'all'),
    );

    /** Fremde Module (anderer Autoren oder Symcon), an Namensteilen erkannt => Rolle. Nur Hinweis, keine Wertung. */
    private const BERATER_FREMD = array(
        'meter'    => array('Shelly', 'SMA Energy Meter', 'Smartmeter', 'Discovergy', 'Inexogy', 'Tasmota', 'EnergyMeter', 'Zähler'),
        'inverter' => array('Fronius', 'SolarEdge', 'Kostal', 'Huawei', 'Sungrow', 'Victron', 'E3DC', 'Senec', 'Sonnen', 'Growatt', 'Deye', 'Solis', 'FoxESS', 'SMA'),
        'charger'  => array('go-e', 'goe', 'Keba', 'Wallbe', 'openWB', 'Easee', 'Alfen', 'Wallbox', 'Zaptec', 'Heidelberg', 'cFos', 'Pulsar'),
        'heatpump' => array('Stiebel', 'Vaillant', 'Viessmann', 'Daikin', 'Mitsubishi', 'Nibe', 'Wolf', 'Buderus', 'Lambda', 'iDM', 'Kronoterm', 'Luxtronik'),
        'price'    => array('Tibber', 'aWATTar', 'Strompreis', 'EPEX', 'Ostrom'),
    );

    // ------------------------------------------------------------------ Bestand

    /** Instanzen im Objektbaum: ['own' => [schluessel => anzahl], 'foreign' => [rolle => [Modulname, ...]]]. Nur lesend. */
    private function beraterBestand(): array
    {
        $own = array();
        $foreign = array();
        $modCache = array();
        foreach (IPS_GetInstanceList() as $id) {
            $mid = (string)(IPS_GetInstance($id)['ModuleInfo']['ModuleID'] ?? '');
            if ($mid === '') { continue; }
            if (!isset($modCache[$mid])) { $m = @IPS_GetModule($mid); $modCache[$mid] = is_array($m) ? $m : array(); }
            $m = $modCache[$mid];
            $prefix = strtoupper((string)($m['Prefix'] ?? ''));
            if (isset(self::BERATER_PREFIX[$prefix])) {
                $k = self::BERATER_PREFIX[$prefix];
                $own[$k] = ($own[$k] ?? 0) + 1;
                continue;
            }
            if (strpos($prefix, 'NRGDASH') === 0) { $own['dash'] = ($own['dash'] ?? 0) + 1; continue; }
            $name = (string)($m['ModuleName'] ?? '');
            $lib = @IPS_GetLibrary((string)($m['LibraryID'] ?? ''));
            $libName = is_array($lib) ? (string)($lib['Name'] ?? '') : '';
            if (stripos($libName, 'NRG-Stack') !== false || stripos($libName, 'DG65') !== false) { continue; }
            foreach (self::BERATER_FREMD as $rolle => $worte) {
                foreach ($worte as $w) {
                    if (stripos($name, $w) !== false || stripos($libName, $w) !== false) {
                        $label = $libName !== '' && stripos($libName, $name) === false ? $name . ' (' . $libName . ')' : $name;
                        $foreign[$rolle][$label] = true;
                        continue 3;
                    }
                }
            }
        }
        foreach ($foreign as $r => $set) { $foreign[$r] = array_keys($set); }
        return array('own' => $own, 'foreign' => $foreign);
    }

    private function beraterAntworten(): array
    {
        $a = json_decode($this->ReadAttributeString('BeraterAntworten'), true);
        return is_array($a) ? $a : array();
    }

    // ------------------------------------------------------------------ Empfehlungen

    /**
     * Empfehlungsliste aus Bestand und Antworten. Je Eintrag: level (ok|need|useful|foreign|info), key, text.
     * Reihenfolge nach Nutzen: Preise, Zähler, Akku, Prognosen, Auto, Wärme, Komfort, Pflege.
     */
    private function beraterEmpfehlungen(): array
    {
        $b = $this->beraterBestand();
        $own = $b['own'];
        $fr = $b['foreign'];
        $a = $this->beraterAntworten();
        $has = function (string $k) use ($own): bool { return !empty($own[$k]); };
        $out = array();
        $add = function (string $level, string $key, string $why = '') use (&$out): void { $out[] = array('level' => $level, 'key' => $key, 'why' => $why); };

        $tarif = (int)($a['tarif'] ?? 0);           // 0 unbekannt, 1 fest, 2 dynamisch
        $flex = (string)($a['flex'] ?? '');         // '' unbekannt, 'none', Produktschlüssel
        $p14a = (int)($a['p14a'] ?? 0);             // 0 unbekannt, 1 nein, 2 M1, 3 M2, 4 M1+M3, 5 ja, Modul unbekannt
        $auto = (int)($a['auto'] ?? 0);             // 0 keins, 1 Tesla, 2 BMW, 3 andere
        $wp = (int)($a['wp'] ?? 0);                 // 0 keine, 1 Panasonic, 2 Samsung, 3 Modbus, 4 EEBUS, 5 BSB, 6 Cloud, 7 weiß nicht

        // 1. Preise
        if ($has('spot')) { $add('ok', 'spot'); }
        elseif ($tarif === 2 || !empty($fr['price'])) { $add('need', 'spot', $this->t('You have a dynamic tariff: without prices the EMS cannot plan.')); }
        elseif ($tarif === 0) { $add('useful', 'spot', $this->t('Only needed with a dynamic tariff – answer the tariff question in the assistant.')); }
        if ($has('tibber')) { $add('ok', 'tibber'); }
        elseif ($flex === 'tibber_gr') { $add('need', 'tibber', $this->t('You take part in Tibber Grid Rewards.')); }
        if ($flex !== '' && $flex !== 'none' && $flex !== 'tibber_gr') {
            $folge = 'all';
            foreach (self::BERATER_FLEX as $p) { if ($p[0] === $flex) { $folge = $p[3]; } }
            $hint = array(
                'car'     => $this->t('Do not let the EMS control this wallbox while the provider charges the car – otherwise the bonus can be lost. Remove the wallbox from the EMS or switch its charging off there.'),
                'battery' => $this->t('Do not let the EMS control the home battery – two controllers for one battery work against each other. Use the EMS for planning and the balance only.'),
                'all'     => $this->t('Leave the devices concerned to the provider and use the EMS only to observe and for the balance.'),
            );
            $add('info', 'flex', sprintf($this->t('You use "%s".'), $this->t($this->beraterFlexName($flex))) . ' ' . ($hint[$folge] ?? $hint['all']));
        }
        if ($has('sbh')) { $add('ok', 'sbh'); }
        elseif ($p14a >= 2) { $add('need', 'sbh', $this->t('Your grid operator may dim wallbox or heat pump (§14a).')); }
        if ($p14a === 4) {
            // Anbieterpreise (Tibber, laut Dietmar 30.12. mit §14a) enthalten die Netzentgelte schon: nicht doppelt eintragen
            $add('info', 'p14a3', $has('tibber')
                ? $this->t('Module 3: the price from your provider (e.g. Tibber) already contains the time-dependent grid fees. Do not enter the windows again in the exchange price module, otherwise they count twice.')
                : $this->t('Module 3: if the EMS calculates your price from the exchange price, enter the cheap and expensive grid-fee windows in the exchange price module. If the price comes from your provider, it already contains them – then do not enter them again.'));
        }
        if ($has('sgw')) { $add('ok', 'sgw'); } elseif (!empty($a['bw'])) { $add('useful', 'sgw', $this->t('Your system is in Baden-Württemberg.')); }
        if ($has('ntp')) { $add('ok', 'ntp'); }

        // 2. Zähler
        if ($has('mhub')) { $add('ok', 'mhub'); }
        else { $add('need', 'mhub', !empty($fr['meter']) ? sprintf($this->t('Found: %s. MeterHub can read many of these meters directly.'), implode(', ', $fr['meter'])) : ''); }

        // 3. Akku und PV
        if ($has('ihub') || $has('gwet')) { $add('ok', $has('ihub') ? 'ihub' : 'gwet'); if ($has('ihub') && $has('gwet')) { $add('ok', 'gwet'); } }
        else { $add('need', 'ihub', !empty($fr['inverter']) ? sprintf($this->t('Found: %s. The EMS controls the battery via InverterHub; check whether your inverter is supported.'), implode(', ', $fr['inverter'])) : $this->t('Needed if you have a battery storage.')); }

        // 4. Prognosen
        $add($has('pvf') ? 'ok' : 'need', 'pvf');
        $add($has('lfc') ? 'ok' : 'need', 'lfc');

        // 5. Auto
        $charger = $has('chub') || $has('ohub') || $has('cheeb');
        foreach (array('chub', 'ohub', 'cheeb') as $k) { if ($has($k)) { $add('ok', $k); } }
        if (!$charger && ($auto > 0 || !empty($fr['charger']))) {
            $add('need', 'chub', !empty($fr['charger']) ? sprintf($this->t('Found: %s. ChargerHub or OCPPHub connects many wallboxes.'), implode(', ', $fr['charger'])) : $this->t('You have an electric car.'));
        }
        if ($has('tessie')) { $add('ok', 'tessie'); } elseif ($auto === 1) { $add('need', 'tessie'); }
        if ($has('bmw')) { $add('ok', 'bmw'); } elseif ($auto === 2) { $add('useful', 'bmw'); }
        if ($auto === 3 && !$has('tessie') && !$has('bmw')) { $add('info', 'auto', $this->t('For your car there is no vehicle module yet. The wallbox alone is enough for surplus charging; charging to a target by departure needs the state of charge.')); }

        // 6. Wärme
        $wpOwn = array('heisha', 'wphub', 'wpmb', 'wpeeb', 'wpbsb', 'samehs');
        $wpDa = false;
        foreach ($wpOwn as $k) { if ($has($k)) { $add('ok', $k); $wpDa = true; } }
        if (!$wpDa) {
            $map = array(1 => 'heisha', 2 => 'samehs', 3 => 'wpmb', 4 => 'wpeeb', 5 => 'wpbsb', 6 => 'wphub');
            if (isset($map[$wp])) { $add('need', $map[$wp]); }
            elseif (!empty($fr['heatpump'])) { $add('foreign', 'heatpump', sprintf($this->t('Found: %s. Check whether WPModbusHub or WPHub supports your heat pump.'), implode(', ', $fr['heatpump']))); }
            elseif ($wp === 7) { $add('info', 'wp', $this->t('Look up the manufacturer on the type plate of the outdoor unit, then run the assistant again.')); }
        }

        // 7. Komfort und Struktur
        if ($has('raum')) { $add('ok', 'raum'); } elseif ($wpDa || !empty($a['luft']) || !empty($a['schatten'])) { $add('useful', 'raum'); }
        if ($has('cwifi')) { $add('ok', 'cwifi'); }
        if ($has('rlt')) { $add('ok', 'rlt'); } elseif (!empty($a['luft'])) { $add('useful', 'rlt'); }
        if ($has('vsch')) { $add('ok', 'vsch'); } elseif (!empty($a['schatten'])) { $add('useful', 'vsch'); }
        if ($has('irhub')) { $add('ok', 'irhub'); } elseif (!empty($a['klima'])) { $add('useful', 'irhub'); }
        if ($has('whub')) { $add('ok', 'whub'); } elseif (!empty($a['schatten']) || !empty($a['luft'])) { $add('useful', 'whub'); }

        // 8. Anzeige und Pflege
        $add($has('dash') ? 'ok' : 'useful', 'dash');
        foreach (array('szr', 'ardok', 'bwach', 'ravg', 'eebgw', 'mbslv') as $k) { if ($has($k)) { $add('ok', $k); } }
        if (!$has('ardok')) { $add('useful', 'ardok'); }
        return $out;
    }

    /** Zeilen fürs Panel. */
    private function beraterZeilen(): array
    {
        $icons = array('ok' => '✅', 'need' => '➕', 'useful' => '💡', 'foreign' => '🔄', 'info' => 'ℹ️');
        $titel = array('need' => $this->t('Recommended'), 'useful' => $this->t('Useful'), 'foreign' => $this->t('Other module present'), 'info' => $this->t('Note'), 'ok' => $this->t('Present'));
        $rows = array();
        foreach (array('need', 'useful', 'foreign', 'info', 'ok') as $lvl) {
            $block = array_values(array_filter($this->beraterEmpfehlungen(), function ($e) use ($lvl) { return $e['level'] === $lvl; }));
            if ($block === array()) { continue; }
            $rows[] = array('type' => 'Label', 'caption' => $icons[$lvl] . ' ' . $titel[$lvl], 'bold' => true);
            foreach ($block as $e) {
                $bs = self::BERATER_BAUSTEINE[$e['key']] ?? null;
                if ($bs !== null) {
                    $txt = $bs[0] . ' – ' . $this->t($bs[1]);
                    if ($e['why'] !== '') { $txt .= ' ' . $e['why']; }
                } else {
                    $txt = $e['why'];
                }
                $rows[] = array('type' => 'Label', 'caption' => '   ' . $txt);
            }
        }
        return $rows;
    }

    /** Panel "🧭 Einrichtungsberater" fürs Formular. */
    private function beraterPanel(): array
    {
        $done = $this->beraterAntworten() !== array();
        $need = count(array_filter($this->beraterEmpfehlungen(), function ($e) { return $e['level'] === 'need'; }));
        $neu = version_compare((string)IPS_GetKernelVersion(), '9.1', '>=');
        $items = array(
            array('type' => 'Label', 'caption' => $this->t('Which NRG-Stack modules bring the most for your home? The advisor looks at the object tree (read only) and asks what it cannot see there. It installs nothing.')),
        );
        if ($neu) {
            $items[] = array('type' => 'Button', 'caption' => $done ? $this->t('🧭 Run the assistant again') : $this->t('🧭 Start the assistant'), 'onClick' => 'EMS_BeraterOeffnen($id);');
        } else {
            $items[] = array('type' => 'Label', 'caption' => $this->t('The assistant needs Symcon 9.1 or newer; the list below only shows what the object tree reveals.'));
        }
        if (!$done) {
            $items[] = array('type' => 'Label', 'caption' => $this->t('Without answers the list only shows what the object tree reveals.'));
        }
        $items = array_merge($items, $this->beraterZeilen());
        $items[] = array('type' => 'Label', 'caption' => $this->t('Install modules via Modules → Module Store; the documentation of each module explains the setup.'));
        return array(
            'type' => 'ExpansionPanel', 'name' => 'PanelBerater',
            'caption' => $need > 0 ? sprintf($this->t('🧭 Setup advisor (%d recommendations)'), $need) : self::fest('🧭 Setup advisor'),
            'expanded' => false,
            'items' => $items,
        );
    }

    // ------------------------------------------------------------------ Assistent

    private function beraterFlexName(string $key): string
    {
        foreach (self::BERATER_FLEX as $p) { if ($p[0] === $key) { return $p[1]; } }
        return $key;
    }

    /** Auswahlliste mit "Weiß ich nicht" (Wert 0) an erster Stelle. */
    private function beraterSelect(string $name, string $caption, array $opts, int $value): array
    {
        $o = array();
        foreach ($opts as $v => $c) { $o[] = array('caption' => $c, 'value' => $v); }
        // Frage als eigene Zeile, Feld mit kurzer Beschriftung (Eingabefelder höchstens 40 Zeichen, SUITE.md)
        return array('type' => 'RowLayout', 'items' => array(
            array('type' => 'Label', 'caption' => $caption, 'bold' => true),
            array('type' => 'Select', 'name' => $name, 'caption' => $this->t('Answer'), 'options' => $o, 'value' => $value, 'width' => '420px'),
        ));
    }

    private function beraterErklaerung(string $text): array
    {
        return array('type' => 'Label', 'caption' => $text, 'italic' => true);
    }

    /** PopupAlert "Berater" mit festen Seiten. Öffnet nur auf Knopfdruck. */
    private function beraterPopup(): array
    {
        $a = $this->beraterAntworten();
        $b = $this->beraterBestand();
        $n = count(array_filter($b['own']));
        $fremd = array();
        foreach ($b['foreign'] as $list) { foreach ($list as $x) { $fremd[] = $x; } }
        $flexOpts = array(0 => $this->t("Don't know"), 1 => $this->t('No'));
        $flexKeys = array(0 => '', 1 => 'none');
        $i = 2;
        foreach (self::BERATER_FLEX as $p) { $flexOpts[$i] = $this->t($p[1]); $flexKeys[$i] = $p[0]; $i++; }
        $flexWert = (int)(array_search((string)($a['flex'] ?? ''), $flexKeys, true) ?: 0);
        $flexHinweise = array();
        foreach (self::BERATER_FLEX as $p) { $flexHinweise[] = '• ' . $this->t($p[1]) . ': ' . $this->t($p[2]); }
        $seite = function (string $name, int $nr, string $titel, array $items, string $felder): array {
            return array(
                'name' => $name, 'caption' => sprintf($this->t('Step %d of 6 · %s'), $nr, $titel), 'items' => $items,
                'onConfirm' => 'EMS_BeraterMerken($id, "' . $name . '", json_encode([' . $felder . ']));',
                'onUndo' => 'EMS_BeraterZurueck($id, "' . $name . '");',
            );
        };
        $seiten = array(
            array(
                'name' => 'start', 'caption' => sprintf($this->t('Step %d of 6 · %s'), 1, $this->t('What is already there')),
                'items' => array(
                    array('type' => 'Label', 'caption' => $this->t('The advisor has looked at the object tree. It only reads and changes nothing.')),
                    array('type' => 'Label', 'caption' => sprintf($this->t('NRG-Stack and toolkit modules found: %d types.'), $n)),
                    array('type' => 'Label', 'caption' => $fremd === array() ? $this->t('Energy modules of other authors: none recognised.') : sprintf($this->t('Energy modules of other authors: %s. The EMS works alongside them; the result says what connects them.'), implode(', ', $fremd))),
                    array('type' => 'Label', 'caption' => $this->t('Some things cannot be seen in the object tree. The next pages ask about them. "Don\'t know" is always a valid answer.')),
                ),
                'onConfirm' => 'EMS_BeraterMerken($id, "start", "{}");',
                'onUndo' => 'EMS_BeraterZurueck($id, "start");',
            ),
            $seite('tarif', 2, $this->t('Electricity tariff'), array(
                $this->beraterSelect('BTarif', $this->t('How is your electricity billed?'), array(0 => $this->t("Don't know"), 1 => $this->t('Fixed price per kWh'), 2 => $this->t('Price changes hourly or every quarter hour (dynamic tariff)')), (int)($a['tarif'] ?? 0)),
                $this->beraterErklaerung($this->t('With a fixed tariff every kilowatt hour costs the same. With a dynamic tariff the price follows the power exchange: often cheap at night or with lots of wind, expensive in the early evening. Providers are for example Tibber, Ostrom, Rabot, Octopus, 1KOMMA5°, and more and more municipal utilities. Your bill says which one you have, usually under "tariff" or "price per kWh".')),
                $this->beraterErklaerung($this->t('Why it matters: only with a dynamic tariff does it pay to charge battery or car in cheap hours. With a fixed tariff the EMS concentrates on using your own solar power.')),
                array('type' => 'CheckBox', 'name' => 'BBW', 'caption' => $this->t('My system is in Baden-Württemberg'), 'value' => !empty($a['bw'])),
                $this->beraterErklaerung($this->t('Only there does the grid operator TransnetBW publish the "StromGedacht" grid traffic light.')),
            ), '"tarif" => (int)$BTarif, "bw" => (bool)$BBW'),
            $seite('flex', 3, $this->t('Flexibility offers'), array_merge(array(
                $this->beraterSelect('BFlex', $this->t('Does a provider pay you for controlling car, battery or heat pump?'), $flexOpts, $flexWert),
                $this->beraterErklaerung($this->t('Some providers bundle many cars, home batteries or heat pumps and sell their flexibility on the electricity market or to the grid operator. In return they decide when the device charges, and pay you a bonus, a credit or a lower price. The EMS must know this: if two systems control the same device they work against each other.')),
            ), array_map(function ($t) { return array('type' => 'Label', 'caption' => $t); }, $flexHinweise)), '"flex" => ' . var_export($flexKeys, true) . '[(int)$BFlex] ?? ""'),
            $seite('p14a', 4, $this->t('§14a: controllable devices'), array(
                $this->beraterSelect('BP14a', $this->t('Has your grid operator registered heat pump, wallbox or battery as a controllable device (§14a EnWG)?'), array(0 => $this->t("Don't know"), 1 => $this->t('No'), 2 => $this->t('Yes, module 1'), 3 => $this->t('Yes, module 2'), 4 => $this->t('Yes, module 1 plus module 3'), 5 => $this->t('Yes, but I do not know which module')), (int)($a['p14a'] ?? 0)),
                $this->beraterErklaerung($this->t('Since 2024 grid operators may briefly dim large consumers when the local grid is overloaded – never below 4.2 kW, so the heat pump keeps running and the car keeps charging slowly. Concerns wallboxes, heat pumps, air conditioners and batteries above 4.2 kW that were connected from 2024. In return you pay less grid fee:')),
                $this->beraterErklaerung($this->t('Module 1: a fixed discount per year on the grid fee, no extra meter needed. Module 2: a 60 % lower grid-fee energy price for the device, which needs its own meter. Module 3: in addition to module 1, a time-dependent grid fee with cheap and expensive windows (since April 2025).')),
                $this->beraterErklaerung($this->t('Where to find it: in the grid connection documents or on the grid-fee line of your electricity bill. If you only got a control box (FNN box) in the meter cabinet, you are probably registered.')),
            ), '"p14a" => (int)$BP14a'),
            $seite('geraete', 5, $this->t('Car, heat and comfort'), array(
                $this->beraterSelect('BAuto', $this->t('Do you have an electric car?'), array(0 => $this->t('No'), 1 => 'Tesla', 2 => 'BMW / Mini', 3 => $this->t('Another brand')), (int)($a['auto'] ?? 0)),
                $this->beraterErklaerung($this->t('With the state of charge of the car the EMS can charge exactly enough by departure, in the cheapest hours.')),
                $this->beraterSelect('BWP', $this->t('Heat pump not yet connected?'), array(0 => $this->t('No heat pump, or already connected'), 1 => 'Panasonic (HeishaMon)', 2 => 'Samsung EHS', 3 => $this->t('Other brand with Modbus'), 4 => $this->t('Other brand with EEBUS'), 5 => $this->t('Heating with BSB/LPB bus (e.g. Brötje, Elco)'), 6 => $this->t('Only via manufacturer app/cloud'), 7 => $this->t("Don't know")), (int)($a['wp'] ?? 0)),
                $this->beraterErklaerung($this->t('A heat pump can heat a little earlier or later without anyone noticing – ideal for using cheap or self-made power.')),
                array('type' => 'CheckBox', 'name' => 'BLuft', 'caption' => $this->t('Ventilation system with heat recovery'), 'value' => !empty($a['luft'])),
                array('type' => 'CheckBox', 'name' => 'BSchatten', 'caption' => $this->t('Electric shutters or awnings'), 'value' => !empty($a['schatten'])),
                array('type' => 'CheckBox', 'name' => 'BKlima', 'caption' => $this->t('Air conditioner with remote control'), 'value' => !empty($a['klima'])),
            ), '"auto" => (int)$BAuto, "wp" => (int)$BWP, "luft" => (bool)$BLuft, "schatten" => (bool)$BSchatten, "klima" => (bool)$BKlima'),
            array(
                'name' => 'fertig', 'caption' => sprintf($this->t('Step %d of 6 · %s'), 6, $this->t('Done')),
                'items' => array(
                    array('type' => 'Label', 'caption' => $this->t('"OK" saves your answers. The list "🧭 Setup advisor" in the form then shows what is present, what is recommended and why.')),
                    array('type' => 'Label', 'caption' => $this->t('You can run the assistant again at any time; it remembers your answers.')),
                ),
                'nextPage' => -1,
                'onConfirm' => 'EMS_BeraterFertig($id);',
            ),
        );
        return array(
            'type' => 'PopupAlert', 'name' => 'Berater', 'visible' => false,
            'popup' => array('caption' => $this->t('Setup advisor'), 'width' => '900px', 'closeCaption' => $this->t('Cancel'), 'initialPage' => 'start', 'pages' => $seiten),
        );
    }

    /** Assistent öffnen, immer ab Seite 1; Entwurf = bisherige Antworten. */
    public function BeraterOeffnen(): void
    {
        $this->WriteAttributeString('BeraterEntwurf', $this->ReadAttributeString('BeraterAntworten'));
        $this->UpdateFormField('Berater', 'popup.initialPage', 'start');
        $this->UpdateFormField('Berater', 'visible', true);
    }

    /** Antworten einer Seite in den Entwurf übernehmen. */
    public function BeraterMerken(string $seite, string $daten): void
    {
        $d = json_decode($daten, true);
        if (!is_array($d)) { return; }
        $e = json_decode($this->ReadAttributeString('BeraterEntwurf'), true);
        if (!is_array($e)) { $e = array(); }
        $e['_seiten'][$seite] = array_keys($d);
        foreach ($d as $k => $v) { $e[$k] = $v; }
        $this->WriteAttributeString('BeraterEntwurf', json_encode($e));
    }

    /** "Zurück": Werte dieser Seite aus dem Entwurf nehmen. */
    public function BeraterZurueck(string $seite): void
    {
        $e = json_decode($this->ReadAttributeString('BeraterEntwurf'), true);
        if (!is_array($e)) { return; }
        foreach ((array)($e['_seiten'][$seite] ?? array()) as $k) { unset($e[$k]); }
        unset($e['_seiten'][$seite]);
        $this->WriteAttributeString('BeraterEntwurf', json_encode($e));
    }

    /** "OK" auf der letzten Seite: Entwurf speichern, Formular neu aufbauen. */
    public function BeraterFertig(): void
    {
        $e = json_decode($this->ReadAttributeString('BeraterEntwurf'), true);
        if (!is_array($e)) { $e = array(); }
        unset($e['_seiten']);
        $e['ts'] = time();
        $this->WriteAttributeString('BeraterAntworten', json_encode($e));
        $this->ReloadForm();
    }

    /** Empfehlungen als JSON (für Dashboard oder Skripte; nur lesend). */
    public function GetSetupAdvice(): string
    {
        $out = array();
        foreach ($this->beraterEmpfehlungen() as $e) {
            $bs = self::BERATER_BAUSTEINE[$e['key']] ?? null;
            $out[] = array('level' => $e['level'], 'key' => $e['key'], 'module' => $bs[0] ?? '', 'benefit' => $bs !== null ? $this->t($bs[1]) : '', 'note' => $e['why']);
        }
        return json_encode(array('answers' => $this->beraterAntworten(), 'advice' => $out));
    }
}
