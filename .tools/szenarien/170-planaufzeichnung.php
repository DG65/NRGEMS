<?php
// Kapitel des EMS-Pruefstands: Aufzeichnung der Planungseingaenge (PlanRecorder.php) mit einem vollstaendigen BuildDayPlan()-Lauf.

echo "\n17a) Aufzeichnung der Planungseingaenge: aus = nichts, an = vollstaendig und nachrechenbar\n";
$GLOBALS['MEDIA'] = [];
if (!function_exists('IPS_CreateEvent')) { function IPS_CreateEvent($t) { $id = $GLOBALS['NEXTID']++; obj($id, 4, 'Ereignis', 0); $GLOBALS['EVT'][$id] = []; return $id; } }
if (!function_exists('IPS_SetEventActive')) { function IPS_SetEventActive($id, $a) { return true; } }
if (!function_exists('IPS_GetEvent')) { function IPS_GetEvent($id) { return ['ScheduleActions' => []]; } }
function IPS_CreateMedia($type) { $id = $GLOBALS['NEXTID']++; obj($id, 5, 'Medien', 0); $GLOBALS['MEDIA'][$id] = ['type' => $type, 'file' => '', 'content' => null]; return $id; }
function IPS_MediaExists($id) { return isset($GLOBALS['MEDIA'][$id]); }
function IPS_GetMedia($id) { return ['MediaIsAvailable' => $GLOBALS['MEDIA'][$id]['content'] !== null]; }
function IPS_SetMediaFile($id, $file, $check) { $GLOBALS['MEDIA'][$id]['file'] = $file; return true; }
function IPS_SetMediaContent($id, $b64) { if (!empty($GLOBALS['MEDIA_FAIL'])) { return false; } $GLOBALS['MEDIA'][$id]['content'] = $b64; return true; }
function IPS_GetMediaContent($id) { return $GLOBALS['MEDIA'][$id]['content']; }

$recSetup = function (int $days): EMS {
    $ems = freshEms();
    $GLOBALS['INSTMOD'][7100] = GUID_PVFORECAST; obj(7100, 1, 'PV', 0);
    $pv = []; $p10 = []; $price = []; $price2 = [];
    for ($i = 0; $i < 96; $i++) {
        $h = $i / 4;
        $pv[$i] = ($h > 8 && $h < 16) ? 3000.123 * sin(($h - 8) / 8 * M_PI) : 0.0; $p10[$i] = $pv[$i] * 0.4;
        $price[$i] = round(0.30 + 0.12 * sin(($h - 9) / 24 * 4 * M_PI), 4); $price2[$i] = round(0.28 + 0.14 * sin(($h - 9) / 24 * 4 * M_PI), 4);
    }
    $GLOBALS['PVF_FC'] = [0 => ['p10' => $p10, 'p50' => $pv], 1 => ['p10' => $p10, 'p50' => $pv]];
    prop('VAR_TIB_PT15M_Today', vari('PT15M heute', 0, '', json_encode($price), 3));
    prop('VAR_TIB_PT15M_Tomorrow', vari('PT15M morgen', 0, '', json_encode($price2), 3));
    prop('TIBBER_Active', true); prop('BAT_Active', true); prop('PLAN_Optimizer', true); prop('BAT_Capacity_kWh', 20.0);
    prop('VAR_BAT1_SOC', vari('SOC', 0, '', 55.0, 2)); prop('PLAN_Record_Days', $days); prop('AI_Model', 'geheim-darf-nicht-hinein');
    attr('ChargeLimitCurve', json_encode([10 => [6.0, time()], 18 => [3.0, time()]]));
    return $ems;
};
$today = date('Y-m-d');
$emsA = $recSetup(0); $txA = $emsA->BuildDayPlan(true); $planA = $emsA->ReadAttributeString('DayPlan'); $tmrA = $emsA->ReadAttributeString('DayPlanTomorrow');
check('Voller Planungslauf im Pruefstand', count(json_decode($planA, true) ?: []) === 96, (string)$txA);
check('Aus (Standard): nichts aufgezeichnet, kein Medienobjekt', $emsA->GetPlanRecording($today) === '' && $emsA->GetPlanRecordingDays() === '[]' && $GLOBALS['MEDIA'] === []);
$emsB = $recSetup(90); $emsB->BuildDayPlan(true);
if (date('Y-m-d') === $today) {
    check('An: Plan heute und morgen unveraendert gegenueber aus', $emsB->ReadAttributeString('DayPlan') === $planA && $emsB->ReadAttributeString('DayPlanTomorrow') === $tmrA);
}
$raw = $emsB->GetPlanRecording($today); $day = json_decode($raw, true); $run = $day['runs'][0] ?? [];
check('Ein Lauf mit allen acht Bloecken', count($day['runs'] ?? []) === 1 && array_keys($run['c']) === ['P', 'V', 'L', 'M', 'W', 'G', 'C', 'X'], json_encode(array_keys($run['c'] ?? [])));
$b = function (string $k) use ($day, $run) { return $day['blobs'][$run['c'][$k]]; };
check('PV p10 und p50 getrennt, Ladekurve und Startladestand enthalten', count($b('M')) === 192 && abs($b('M')[48] - 3000.1) < 0.01 && abs($b('W')[48] - 1200.0) < 0.1 && count($b('C')) === 2 && $run['soc'] == 55.0, json_encode([$b('M')[48], $b('W')[48], $b('C'), $run['soc']]));
$ordnung = []; foreach (['P', 'V', 'L', 'M', 'W'] as $n) { $ordnung[$n] = array_keys($b($n)) === range(0, count($b($n)) - 1); }
check('Alle Kurven als Liste in zeitlicher Reihenfolge ab 0:00 heute (0.119.1)', !in_array(false, $ordnung, true), json_encode($ordnung));
check('Einstellungen vorhanden, nichts ausserhalb der festen Liste (z. B. KI-Modell)', ($b('X')['PLAN_Optimizer'] ?? null) === true && $b('X')['capKwh'] == 20.0 && strpos($raw, 'geheim') === false);

// Nachrechnen NUR aus der Aufzeichnung, ohne Modul: beweist, dass kein Eingang fehlt
$planer = new EMS_Planner($b('X')['etaAc'], $b('X')['etaPv']);
$ctxR = array_merge($b('X'), $run['x'], ['chargeCurve' => $b('C'), 'gridSig' => $b('G')]);
$replay = $planer->optimizeBattery($b('P'), $b('V'), $b('L'), $run['s'], $run['soc'], $ctxR, $run['f'], $run['est'] ?? PHP_INT_MAX);
$acts = implode('', array_map(function ($o) { return $o['act'][0]; }, $replay));
check('Nachrechnen aus der Aufzeichnung ergibt dieselben Entscheidungen, und zwar nicht nur Automatik', $acts === $run['d'] && strlen($acts) > 90 && strlen(count_chars($acts, 3)) > 1, $acts . ' / ' . $run['d']);
$ops = json_decode($planA, true); $soll = ''; for ($i = 0; $i < 96; $i++) { $soll .= $ops[$i]['op']; }
check('Betriebsarten des fertigen Plans mitgeschrieben', $run['o'] === $soll && strlen($run['m']) === 96, $run['o']);

$emsB->BuildDayPlan(true); $d2 = json_decode($emsB->GetPlanRecording($today), true);
check('Zweiter Lauf mit gleichen Kurven: zwei Laeufe, Bloecke nicht doppelt', count($d2['runs']) === 2 && count($d2['blobs']) === count($day['blobs']), count($d2['blobs']) . '/' . count($day['blobs']));
$emsB->BuildDayPlan(false);
check('Unveraenderte Daten ohne Neuberechnung: kein weiterer Lauf', count(json_decode($emsB->GetPlanRecording($today), true)['runs']) === 2 || date('i') % 15 === 0);

echo "\n17b) Aufzeichnung: Tageswechsel, Aufbewahrung, Fehlerfaelle\n";
$pack = function (string $date) { return call($GLOBALS['emsB'], 'planRecPack', [['v' => 1, 'date' => $date, 'blobs' => [], 'runs' => [['t' => 1]]]]); };
$gestern = date('Y-m-d', strtotime('yesterday')); $alt = date('Y-m-d', strtotime('today -200 days'));
$cur = json_decode($emsB->ReadAttributeString('PlanRecording'), true);
attr('PlanRecording', json_encode($cur + [$gestern => $pack($gestern), $alt => $pack($alt)]));
$emsB->BuildDayPlan(true);
$mid = array_key_first($GLOBALS['MEDIA']);
check('Tageswechsel: gestern liegt im Medienobjekt unter der Instanz, im Attribut nur noch heute', count($GLOBALS['MEDIA']) === 1 && $GLOBALS['OBJ'][$mid]['ParentID'] === EMS_IID && $GLOBALS['MEDIA'][$mid]['type'] === 5 && array_keys(json_decode($emsB->ReadAttributeString('PlanRecording'), true)) === [$today]);
check('Aelter als die Aufbewahrung: entfernt; gestern und heute lesbar', $emsB->GetPlanRecordingDays() === json_encode([$gestern, $today]) && json_decode($emsB->GetPlanRecording($gestern), true)['date'] === $gestern, $emsB->GetPlanRecordingDays());
$vor2 = date('Y-m-d', strtotime('today -2 days'));
$GLOBALS['MEDIA_FAIL'] = true; attr('PlanRecording', json_encode(json_decode($emsB->ReadAttributeString('PlanRecording'), true) + [$vor2 => $pack($vor2)]));
$emsB->BuildDayPlan(true);
check('Speichern schlaegt fehl: Tag bleibt im Attribut, Plan steht trotzdem', isset(json_decode($emsB->ReadAttributeString('PlanRecording'), true)[$vor2]) && count(json_decode($emsB->ReadAttributeString('DayPlan'), true)) === 96);
$GLOBALS['MEDIA_FAIL'] = false; $gut = $GLOBALS['MEDIA'][$mid]['content']; $GLOBALS['MEDIA'][$mid]['content'] = base64_encode('kaputt');
$emsB->BuildDayPlan(true);
check('Datei unlesbar: nie ueberschrieben, Hinweis in der Statuszeile', $GLOBALS['MEDIA'][$mid]['content'] === base64_encode('kaputt') && strpos(call($emsB, 'planRecStatusLine'), 'nicht lesbar') !== false, call($emsB, 'planRecStatusLine'));
$GLOBALS['MEDIA'][$mid]['content'] = $gut; $emsB->BuildDayPlan(true);
check('Danach nachgeholt: drei Tage', count(json_decode($emsB->GetPlanRecordingDays(), true)) === 3, $emsB->GetPlanRecordingDays());
attr('PlanRecording', 'kein json'); $emsB->BuildDayPlan(true);
check('Beschaedigtes Attribut: Aufzeichnung beginnt neu, Plan steht', count(json_decode($emsB->GetPlanRecording($today), true)['runs']) === 1);
$voll = ['v' => 1, 'date' => $today, 'blobs' => [], 'runs' => array_fill(0, EMS_PLANREC_MAX_RUNS, ['t' => 1])];
$cut = call($emsB, 'planRecAppend', [$voll, ['t' => 2], ['P' => [1]]]);
check('Obergrenze je Tag: nichts mehr angehaengt, Kennzeichen gesetzt', count($cut['runs']) === EMS_PLANREC_MAX_RUNS && $cut['cut'] === true && $cut['blobs'] === []);

echo "\n17c) Aufzeichnung: Formular und Groesse\n";
$finde = function ($n, $name) use (&$finde) { if (!is_array($n)) { return null; } if (($n['name'] ?? '') === $name) { return $n; } foreach ($n as $x) { $r = $finde($x, $name); if ($r !== null) { return $r; } } return null; };
$fR = json_decode(emsFormDe($emsB->GetConfigurationForm()), true);
check('Feld und Statuszeile im fertigen Formular', ($finde($fR, 'PLAN_Record_Days')['caption'] ?? '') === 'Planungsdaten aufzeichnen' && strpos($finde($fR, 'PLAN_RecordStatus')['caption'] ?? '', '✅ Aufgezeichnet: 3 Tage') === 0, json_encode($finde($fR, 'PLAN_RecordStatus'), JSON_UNESCAPED_UNICODE));
prop('PLAN_Record_Days', 0);
check('Ausgeschaltet: vorhandene Tage bleiben, Hinweis nennt es', strpos(call($emsB, 'planRecStatusLine'), 'ausgeschaltet') !== false && count(json_decode($emsB->GetPlanRecordingDays(), true)) === 3);
// Groesse eines ungünstigen Tages: 96 Laeufe, Prognosekurven aendern sich stuendlich
mt_srand(7); $g = ['v' => 1, 'date' => $today, 'blobs' => [], 'runs' => []];
for ($s = 0; $s < 96; $s++) {
    if ($s % 4 === 0) { $k = []; foreach (['P', 'V', 'L', 'M', 'W'] as $n) { $k[$n] = array_map(function () { return mt_rand(0, 90000) / 10; }, range(1, $n === 'M' || $n === 'W' ? 192 : 288)); } }
    $rr = $run; unset($rr['c']); $rr['s'] = $s; $rr['soc'] = mt_rand(0, 10000) / 100; $rr['d'] = substr(str_repeat('ahc', 96), $s); $g = call($emsB, 'planRecAppend', [$g, $rr, $k]);
}
$kb = strlen(call($emsB, 'planRecPack', [$g])) / 1024; echo '        ungünstiger Tag: ' . round($kb) . " KB, Zufallskurven stündlich neu\n";
check('Auch ein unguenstiger Tag bleibt unter 200 KB', $kb < 200, round($kb) . ' KB');
unset($GLOBALS['INSTMOD'][7100]); $GLOBALS['PVF_FC'] = [];
