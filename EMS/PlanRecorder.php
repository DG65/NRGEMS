<?php

declare(strict_types=1);

/**
 * Aufzeichnung der Planungseingaenge fuer spaeteres Nachrechnen (Backtesting Schritt 1, 23.12.2026). PV- und Lastprognose heben ihre
 * Staende nur rund zwei Wochen auf; ohne den damaligen Wissensstand saehe jede Regelvariante im Rueckblick zu gut aus.
 *
 * Rein beobachtend: laeuft NACH der fertigen Planung und aendert weder Plan noch Steuerung. Standard aus (PLAN_Record_Days = 0).
 *
 * Tagesformat (JSON): {v, date, blobs: {Kennung: Wert}, runs: [{t, s, soc, est, c: {P,V,L,M,W,G,C,X: Kennung}, x: {...}, f, d, o, m}], cut}
 *   Kurven sind Listen ab Slot 0 = heute 00:00 und liegen je Inhalt nur einmal in blobs:
 *   P Preis EUR/kWh, V PV fuer den Optimierer W, L Last W, M PV p50 W, W PV p10 W, G Netzsignal-Aufschlag EUR, C Ladekurve kW, X Einstellungen.
 *   t Zeit, s aktueller Slot, est erster geschaetzter Preis-Slot (null = keiner), x veraenderliche Kontextwerte, f manuelle Vorgaben (Slot => Aktion),
 *   d Entscheidung des Optimierers ab Slot s (a = Automatik, h = Halten, c = Netzladen), o/m Betriebsart je Slot des fertigen Plans heute/morgen.
 */
trait EMSPlanRecorder
{
    /** Kontextwerte, die sich im Tagesverlauf aendern: stehen je Lauf, damit der Block X stabil bleibt und nur einmal gespeichert wird. */
    private static $planRecVarying = array('chargeKw', 'dischargeKw', 'thCharge', 'thDischarge', 'replacePrice', 'nightDone', 'gridCeil', 'socTargetDay', 'avgHouseW');

    /** Haengt einen Planungslauf an den Tag an (rein, Pruefstand). Kurven und Einstellungen werden nach Inhalt nur einmal abgelegt. */
    private static function planRecAppend(array $day, array $run, array $blobs): array
    {
        if (count((array)($day['runs'] ?? array())) >= EMS_PLANREC_MAX_RUNS) { $day['cut'] = true; return $day; }
        foreach ($blobs as $key => $value) {
            $id = substr(md5((string)json_encode($value)), 0, 10);
            $day['blobs'][$id] = $value;
            $run['c'][$key] = $id;
        }
        $day['runs'][] = $run;
        return $day;
    }

    /** Kurve nach Slot ordnen (die Planung fuellt heute und morgen abwechselnd) und runden; null bleibt null = kein Wert, nie 0. */
    private static function planRecRound(array $list, int $dec): array
    {
        ksort($list);
        return array_map(function ($v) use ($dec) { return $v === null ? null : round((float)$v, $dec); }, $list);
    }

    /** Betriebsart je Slot als Ziffernfolge, "-" = kein Eintrag. */
    private static function planRecOps(array $plan): string
    {
        $s = '';
        for ($i = 0; $i < 96; $i++) { $s .= isset($plan[$i]['op']) ? (string)(int)$plan[$i]['op'] : '-'; }
        return $s;
    }

    private static function planRecPack(array $day): string
    {
        return base64_encode((string)gzcompress((string)json_encode($day, JSON_UNESCAPED_UNICODE), 9));
    }

    private static function planRecUnpack(string $packed): ?array
    {
        $raw = base64_decode($packed, true);
        $json = ($raw === false || $raw === '') ? false : @gzuncompress($raw);
        $day = $json === false ? null : json_decode($json, true);
        return is_array($day) ? $day : null;
    }

    /** Planungseinstellungen, die eine Variante ausmachen. Bewusst eine feste Liste: keine Zugangsdaten, keine Objekt-IDs. */
    private function planRecSettings(): array
    {
        $out = array('version' => (string)$this->getOwnVersion(), 'etaAc' => $this->effAc(), 'etaPv' => $this->effPv());
        foreach (array('PLAN_Optimizer', 'PLAN_Restwert_Aktiv', 'PLAN_PreDischarge_Active', 'PLAN_NightGrid_Active', 'PLAN_NightGrid_NeedBased', 'PLAN_Bedarf_Aktiv', 'ENWG14A_Active') as $n) {
            $out[$n] = $this->ReadPropertyBoolean($n);
        }
        foreach (array('PLAN_NightGrid_EndHour', 'PLAN_NightGrid_ExtendHours', 'PLAN_Abend_MinSoc', 'PLAN_Abend_Hour', 'PLAN_GridSignal_Weight', 'BAT_SOC_Safety_Margin_Pct', 'ENWG14A_Start_Hour', 'ENWG14A_End_Hour') as $n) {
            $out[$n] = $this->ReadPropertyInteger($n);
        }
        foreach (array('PLAN_NightGrid_ExtendTol_ct', 'OPT_Arbitrage_Min_Spread_ct', 'NETZLADUNG_Sicherheit_Pct') as $n) {
            $out[$n] = $this->ReadPropertyFloat($n);
        }
        return $out;
    }

    /**
     * Schreibt einen Planungslauf mit. Fehler bleiben hier: die Aufzeichnung darf die Planung nie stoeren.
     * @param array $in Schluessel P, V, L, M, W (Kurven), slot, soc, est, ctx, forced, dp, plan, tomorrow
     */
    private function planRecord(array $in): void
    {
        $keep = $this->ReadPropertyInteger('PLAN_Record_Days');
        if ($keep <= 0) { return; }
        try {
            $ctx = $in['ctx'];
            $static = $this->planRecSettings(); $vary = array();
            foreach ($ctx as $k => $v) {
                if ($v !== null && !is_scalar($v)) { continue; } // Kurven stehen einzeln in den Bloecken
                if (in_array($k, self::$planRecVarying, true)) { $vary[$k] = is_float($v) ? round($v, 6) : $v; } else { $static[$k] = $v; }
            }
            $acts = '';
            foreach ($in['dp'] as $o) { $acts .= substr((string)$o['act'], 0, 1); }
            $run = array('t' => time(), 's' => (int)$in['slot'], 'soc' => round((float)$in['soc'], 2), 'est' => $in['est'] === PHP_INT_MAX ? null : (int)$in['est'],
                'x' => $vary, 'f' => $in['forced'], 'd' => $acts, 'o' => self::planRecOps($in['plan']), 'm' => self::planRecOps($in['tomorrow']));
            $blobs = array('P' => self::planRecRound($in['P'], 6), 'V' => self::planRecRound($in['V'], 1), 'L' => self::planRecRound($in['L'], 1),
                'M' => self::planRecRound($in['M'], 1), 'W' => self::planRecRound($in['W'], 1), 'G' => (array)($ctx['gridSig'] ?? array()),
                'C' => (array)($ctx['chargeCurve'] ?? array()), 'X' => $static);

            $today = date('Y-m-d');
            $store = $this->planRecCurrent();
            $day = isset($store[$today]) ? self::planRecUnpack((string)$store[$today]) : null;
            if ($day === null) { $day = array('v' => 1, 'date' => $today, 'blobs' => array(), 'runs' => array()); }
            $store[$today] = self::planRecPack(self::planRecAppend($day, $run, $blobs));
            // Abgeschlossene Tage einmal ins Medienobjekt; klappt das nicht, bleiben sie bis zum naechsten Lauf im Attribut (hoechstens 7 Tage)
            $done = array_diff_key($store, array($today => 1));
            if (!empty($done) && $this->planRecFlush($done, $keep)) { $store = array($today => $store[$today]); }
            krsort($store);
            $this->WriteAttributeString('PlanRecording', json_encode(array_slice($store, 0, 7, true)));
        } catch (Throwable $e) {
            $this->emsLog(EMS_LOG_BASIC, 'Planungsdaten nicht aufgezeichnet (Planung läuft unbeeinflusst weiter): ' . $e->getMessage());
        }
    }

    /** Noch nicht ausgelagerte Tage: Datum => gepackter Tag. */
    private function planRecCurrent(): array
    {
        $s = json_decode($this->ReadAttributeString('PlanRecording'), true);
        return is_array($s) ? $s : array();
    }

    private function planRecMediaId(): int
    {
        $id = @IPS_GetObjectIDByIdent('EMS_PlanRecording', $this->InstanceID);
        return ($id === false || !IPS_MediaExists($id)) ? 0 : (int)$id;
    }

    /** Ausgelagerte Tage; null = Datei vorhanden, aber nicht lesbar (dann nie ueberschreiben). */
    private function planRecArchive(): ?array
    {
        $id = $this->planRecMediaId();
        // Datei noch nie geschrieben (Objekt angelegt, erstes Speichern fehlgeschlagen): leer, nicht unlesbar
        if ($id === 0 || empty(IPS_GetMedia($id)['MediaIsAvailable'])) { return array(); }
        $s = json_decode((string)base64_decode((string)IPS_GetMediaContent($id)), true);
        return is_array($s) && is_array($s['days'] ?? null) ? $s['days'] : null;
    }

    /** Tage ins Medienobjekt unter der eigenen Instanz uebernehmen und aeltere als $keep Tage entfernen. */
    private function planRecFlush(array $done, int $keep): bool
    {
        $days = $this->planRecArchive();
        if ($days === null) {
            $this->emsLog(EMS_LOG_BASIC, 'Aufzeichnung der Planungsdaten nicht lesbar, sie wird nicht überschrieben');
            return false;
        }
        $days = array_merge($days, $done);
        $oldest = date('Y-m-d', strtotime('today -' . $keep . ' days'));
        $days = array_filter($days, function ($date) use ($oldest) { return $date >= $oldest; }, ARRAY_FILTER_USE_KEY);
        ksort($days);
        $id = $this->planRecMediaId();
        if ($id === 0) {
            $id = IPS_CreateMedia(5); // MEDIATYPE_DOCUMENT
            IPS_SetParent($id, $this->InstanceID);
            IPS_SetIdent($id, 'EMS_PlanRecording');
            IPS_SetName($id, $this->t('Recorded planning data'));
            IPS_SetMediaFile($id, 'media/EMS_Planung_' . $this->InstanceID . '.json', false);
        }
        if (@IPS_SetMediaContent($id, base64_encode((string)json_encode(array('v' => 1, 'days' => $days))))) { return true; }
        $this->emsLog(EMS_LOG_BASIC, 'Aufzeichnung der Planungsdaten konnte nicht gespeichert werden (Medienobjekt ' . $id . ')');
        return false;
    }

    /** Aufgezeichnete Tage als JSON-Liste (YYYY-MM-DD, aeltester zuerst), rein lesend. */
    public function GetPlanRecordingDays(): string
    {
        $days = array_keys(array_merge((array)$this->planRecArchive(), $this->planRecCurrent()));
        sort($days);
        return (string)json_encode($days);
    }

    /** Aufzeichnung eines Tages als JSON (Format siehe Kopf der Datei), leer = nichts aufgezeichnet. Rein lesend. */
    public function GetPlanRecording(string $date): string
    {
        $packed = $this->planRecCurrent()[$date] ?? ((array)$this->planRecArchive())[$date] ?? null;
        $day = $packed === null ? null : self::planRecUnpack((string)$packed);
        return $day === null ? '' : (string)json_encode($day, JSON_UNESCAPED_UNICODE);
    }

    private function planRecStatusLine(): string
    {
        $arch = $this->planRecArchive();
        if ($arch === null) { return $this->t('⚠️ Recorded planning data cannot be read. The file is left untouched, new days are not added.'); }
        $all = array_merge($arch, $this->planRecCurrent());
        if (empty($all)) {
            return $this->ReadPropertyInteger('PLAN_Record_Days') > 0
                ? $this->t('ℹ️ No planning data recorded yet. The first entry follows with the next calculation of the day plan.')
                : $this->t('ℹ️ Planning data is not recorded.');
        }
        ksort($all);
        $kb = (int)ceil(array_sum(array_map('strlen', $all)) / 1024);
        $text = sprintf($this->t('Recorded: %d days, %s to %s, %d KB'), count($all), $this->germanDate((string)array_key_first($all)), $this->germanDate((string)array_key_last($all)), $kb);
        return $this->ReadPropertyInteger('PLAN_Record_Days') > 0 ? '✅ ' . $text : 'ℹ️ ' . $text . ' ' . $this->t('(recording is switched off)');
    }
}
