<?php
// Kapitel des EMS-Pruefstands: Rueckblick-Daten fuer das Dashboard (PlanReview.php, 0.120.0).

echo "\n19a) Rueckblick: Daten aus der Aufzeichnung\n";
$emsR = $recSetup(90); $emsR->BuildDayPlan(true); $heute = date('Y-m-d');
$rohR = json_decode($emsR->GetPlanRecording($heute), true); $rr = $rohR['runs'][0]; $bR = function (string $k) use ($rohR, $rr) { return $rohR['blobs'][$rr['c'][$k]]; };
$rv = json_decode($emsR->GetPlanReview($heute), true);
$pR = new EMS_Planner($bR('X')['etaAc'], $bR('X')['etaPv']);
$dpR = $pR->optimizeBattery($bR('P'), $bR('V'), $bR('L'), $rr['s'], $rr['soc'], array_merge($bR('X'), $rr['x'], ['chargeCurve' => $bR('C'), 'gridSig' => $bR('G')]), $rr['f'], $rr['est'] ?? PHP_INT_MAX);
$sollR = []; foreach ($dpR as $i => $o) { if ($i < min(192, $rr['est'] ?? 192)) { $sollR[] = $o['soc']; } }
$abw = 0.0; foreach ($sollR as $k => $v) { $abw = max($abw, abs($v - ($rv['runs'][0]['soc'][$k] ?? 999))); }
check('Nachgerechneter Ladestand = Ladestand des Optimierers', count($sollR) > 90 && count($sollR) === count($rv['runs'][0]['soc']) && $abw < 0.051, (string)$abw);
check('Kurven als Liste 0-191, Betriebsarten 192 Zeichen, Kapazitaet dabei', count($rv['curves'][$rr['c']['P']]) === 192 && strlen($rv['runs'][0]['ops']) === 192 && $rv['cap'] == 20.0);
check('Ohne Wechselrichterwerte: alle vier Messstellen als fehlend genannt, Tag trotzdem lesbar', $rv['missing'] === ['grid', 'pv', 'battery', 'soc'] && $rv['measured'] === []);
check('Unbekannter Tag und unsinnige Eingabe: leer, kein Fehler', $emsR->GetPlanReview('2001-01-01') === '' && $emsR->GetPlanReview("' OR 1") === '');
$unten = $pR->replay(['auto', 'charge'], [], [0 => 2000.0, 1 => 0.0], 0, 5.0, ['capKwh' => 10.0, 'chargeKw' => 4.0, 'dischargeKw' => 4.0, 'maxW' => 9000.0, 'socMin' => 5.0, 'socReserve' => 15.0]);
check('Ladestand unter der Reserve: wird nicht weiter entladen, Netzladen zaehlt', $unten[0] === 5.0 && $unten[1] > 10.0, json_encode($unten));

echo "\n19b) Rueckblick: Messwerte aus dem Archiv, Vorzeichen Netz + = Einspeisung, Akku + = Entladen\n";
if (!function_exists('AC_GetAggregatedValues')) {
    function AC_GetAggregatedValues($a, $v, $stufe, $von, $bis, $max) {
        $f = $GLOBALS['REV_AGG'][$v] ?? null; $o = [];
        if ($f !== null) { for ($t = $von; $t <= $bis; $t += 300) { $w = $f((int)date('G', $t)); $o[] = ['TimeStamp' => $t, 'Avg' => $w, 'Min' => $w, 'Max' => $w, 'Duration' => 300]; } }
        return array_reverse($o);
    }
}
$GLOBALS['INSTMOD'][7300] = '{43192F0B-135B-4CE7-A0A7-1475603F3060}'; obj(7300, 1, 'Archiv', 0);
$g = vari('R Netz', 0, '', 0.0, 2); $p = vari('R PV', 0, '', 0.0, 2); $a = vari('R Akku', 0, '', 0.0, 2); $s = vari('R SOC', 0, '', 0.0, 2); $p2 = vari('R PV2', 0, '', 0.0, 2);
$GLOBALS['REV_AGG'] = [$g => fn($h) => $h < 6 ? -5000.0 : 1000.0, $p => fn($h) => $h < 6 ? 0.0 : 3000.0, $a => fn($h) => $h < 6 ? -4000.0 : -1500.0, $s => fn($h) => 50.0 + $h, $p2 => fn($h) => 500.0];
attr('PartnerCache', json_encode(['inverterhub' => [['instanceID' => 1, 'gridPowerID' => $g, 'pvPowerID' => $p, 'batPowerID' => $a, 'socID' => $s, 'contractVersion' => '1.3'], ['instanceID' => 2, 'pvPowerID' => $p2]]]));
foreach ([$g, $p, $a, $s, $p2] as $v) { $GLOBALS['LOGGED'][$v] = true; }
$tagM = date('Y-m-d', strtotime('today -3 days'));
list($mess, $fehlt) = call($emsR, 'planReviewMeasured', [$tagM]);
check('Zwei volle Tage: 192 Viertelstunden, nichts fehlt', $fehlt === [] && (count($mess) === 192 || date('I', strtotime($tagM)) !== date('I', strtotime($tagM . ' +2 days'))), count($mess) . ' ' . json_encode($fehlt));
check('Nachts: Netzladen 4 kW, Haus 1 kW plus zweiter Wechselrichter', ($mess[8]['gridCharge'] ?? null) === 4000 && ($mess[8]['house'] ?? null) === 1500 && $mess[8]['pv'] === 500, json_encode($mess[8] ?? null));
check('Tags: Laden aus PV zaehlt nicht als Netzladen, Haus 1 kW', ($mess[48]['gridCharge'] ?? null) === 0 && $mess[48]['house'] === 1000, json_encode($mess[48] ?? null));
check('Folgetag schliesst ab Slot 96 an', $mess[96]['soc'] == 50.0 && $mess[95]['soc'] == 73.0);
$GLOBALS['LOGGED'][$a] = false;
check('Akku nicht im Archiv: genannt, keine halben Werte', call($emsR, 'planReviewMeasured', [$tagM]) === [[], ['battery']]);
$GLOBALS['LOGGED'][$a] = true;
