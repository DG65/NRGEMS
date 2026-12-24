<?php
// Kapitel des EMS-Pruefstands: praktisch voller Akku waehrend geplantem Netzladen (0.119.3, Messung 24.12.2026).

echo "\n18) Voller Akku: halten statt pendeln\n";
$ems = freshEms();
pricesToday(0.10);
prop('BAT_Capacity_kWh', 40.0);
dayPlanAll(EMS_OP_NET_CHARGE, GW_MODE_BAT_CHARGE, 4000);
$voll = function (float $soc, array $o = []) use ($ems): array { return call($ems, 'optimize', [state(array_merge(['bat_soc' => $soc], $o))]); };
$folge = []; $texte = [];
foreach ([96.0, 97.0, 98.0, 97.0, 98.0, 97.0, 96.0, 94.0, 93.0, 97.0, 98.0] as $soc) { $d = $voll($soc); $folge[] = $d['op_mode'] === EMS_OP_NET_CHARGE ? 'L' : ($d['op_mode'] === EMS_OP_HOLD ? 'H' : 'A'); $texte[] = $d['reason']; }
check('Laden bis 98 %, dann halten bis 93 %, erst dann wieder laden (vorher bei jedem Wechsel 97/98 neu)', implode('', $folge) === 'LLHHHHHHLLH', implode('', $folge));
check('Halten = Modus 8 mit 0 W, Grund nennt den vollen Akku', $d['gw_mode'] === GW_MODE_STANDBY && (int)$d['gw_power_w'] === 0 && $d['gw_enable'] === true && strpos($d['reason'], 'Akku ist voll (98 %)') !== false, fmt($d));
$d = $voll(97.0, ['pv_total_w' => 3000.0]);
check('PV-Ueberschuss bei vollem Akku: Automatik nimmt ihn auf', isNativeAuto($d), fmt($d));

$slotM = ['op' => EMS_OP_NET_CHARGE, 'gw' => GW_MODE_BAT_CHARGE, 'power' => 4000, 'reason' => 'Hand', 'price' => 0.1, 'soc' => 100, 'man' => 1];
attr('DayPlan', json_encode(array_fill(0, 96, $slotM)));
check('Eintrag von Hand laedt weiter bis 99,5 %', $voll(98.0)['op_mode'] === EMS_OP_NET_CHARGE && $voll(99.6)['op_mode'] !== EMS_OP_NET_CHARGE);

foreach ([5.0, 10.0, 114.0] as $kwh) {
    $ems = freshEms(); pricesToday(0.10); prop('BAT_Capacity_kWh', $kwh); dayPlanAll(EMS_OP_NET_CHARGE, GW_MODE_BAT_CHARGE, 2000);
    $a = call($ems, 'optimize', [state(['bat_soc' => 97.0])]); $b = call($ems, 'optimize', [state(['bat_soc' => 98.0])]);
    check(sprintf('%.0f kWh: laedt bei 97 %%, haelt ab 98 %% (Grenze unabhaengig von der Kapazitaet)', $kwh), $a['op_mode'] === EMS_OP_NET_CHARGE && $b['op_mode'] === EMS_OP_HOLD, fmt($a) . ' // ' . fmt($b));
}

// Voller Planungslauf: das Kennzeichen erreicht den Optimierer und die Aufzeichnung, Nachrechnen bleibt gleich
$emsV = $recSetup(90); prop('VAR_BAT1_SOC', vari('SOC', 0, '', 96.0, 2)); attr('BatFull', true); $emsV->BuildDayPlan(true);
$tagV = json_decode($emsV->GetPlanRecording(date('Y-m-d')), true); $rV = end($tagV['runs']); $bV = function (string $k) use ($tagV, $rV) { return $tagV['blobs'][$rV['c'][$k]]; };
$pV = new EMS_Planner($bV('X')['etaAc'], $bV('X')['etaPv']);
$oV = $pV->optimizeBattery($bV('P'), $bV('V'), $bV('L'), $rV['s'], $rV['soc'], array_merge($bV('X'), $rV['x'], ['chargeCurve' => $bV('C'), 'gridSig' => $bV('G')]), $rV['f'], $rV['est'] ?? PHP_INT_MAX);
check('Planungslauf: Kennzeichen aufgezeichnet, Nachrechnen ergibt dieselben Entscheidungen', (float)($rV['x']['gridCeil'] ?? 0) === 96.0 && implode('', array_map(function ($o) { return $o['act'][0]; }, $oV)) === $rV['d'], json_encode($rV['x']));
