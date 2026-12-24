<?php

declare(strict_types=1);

/**
 * Rueckblick auf die Planung (0.120.0): bereitet einen aufgezeichneten Tag fuer die Darstellung im NRG-Stack Dashboard auf und
 * stellt ihm die Messwerte aus dem Archiv gegenueber. Rein lesend. Anlage und Vorzeichen kommen aus getInverterEntry(), wie bei der
 * EMS-Bilanz: Netz + = Einspeisung, Akku + = Entladen.
 */
trait EMSPlanReview
{
    /**
     * Ein aufgezeichneter Tag als JSON, leer = nichts aufgezeichnet.
     * date, now (Unix), cap (kWh), curves {id: [Slot 0-191]}, runs [{t, s, soc0, est, ops, soc, P, V, L, M}], measured {Slot: {soc, pv,
     * house, gridCharge}} (W je Viertelstunde, Slot 96-191 = Folgetag), missing [grid|pv|battery|soc] = nicht verfuegbar oder ohne Archiv.
     */
    public function GetPlanReview(string $date): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) { return ''; }
        $day = json_decode($this->GetPlanRecording($date), true);
        if (!is_array($day) || empty($day['runs'])) { return ''; }
        $out = self::planReviewRuns($day);
        list($out['measured'], $out['missing']) = $this->planReviewMeasured($date);
        $out['measured'] = (object)$out['measured'];
        $out['date'] = $date; $out['now'] = time();
        return (string)json_encode($out, JSON_UNESCAPED_UNICODE);
    }

    /** Laeufe und Kurven aufbereiten (rein, Pruefstand). Der Ladestand wird aus den Entscheidungen nachgerechnet, nicht neu optimiert. */
    private static function planReviewRuns(array $day): array
    {
        $names = array('a' => 'auto', 'h' => 'hold', 'c' => 'charge');
        $curves = array(); $runs = array(); $cap = null;
        foreach ($day['runs'] as $r) {
            $b = array();
            foreach ($r['c'] as $n => $id) { $b[$n] = (array)($day['blobs'][$id] ?? array()); }
            foreach (array('P', 'V', 'L', 'M') as $n) {
                ksort($b[$n]); // 0.119.0 zeichnete heute und morgen abwechselnd auf
                $id = $r['c'][$n];
                if (!isset($curves[$id])) { $c = array(); for ($i = 0; $i < 192; $i++) { $c[$i] = $b[$n][$i] ?? null; } $curves[$id] = $c; }
            }
            $x = array_merge($b['X'], (array)$r['x'], array('chargeCurve' => $b['C']));
            $cap = (float)($x['capKwh'] ?? 0.0);
            // Ab dem ersten geschaetzten Preis legt sich der Plan nicht fest (die Automatik dort ist nur ein Platzhalter): offen = "?"
            $fix = min(192, $r['est'] ?? 192);
            $acts = array();
            foreach (str_split((string)$r['d']) as $k => $a) { if ($a !== '' && $r['s'] + $k < $fix) { $acts[] = $names[$a] ?? 'auto'; } }
            $soc = (new EMS_Planner((float)($x['etaAc'] ?? 1.0), (float)($x['etaPv'] ?? 1.0)))->replay($acts, $b['V'], $b['L'], (int)$r['s'], (float)$r['soc'], $x, (array)$r['f']);
            $runs[] = array('t' => date('H:i', (int)$r['t']), 's' => (int)$r['s'], 'soc0' => (float)$r['soc'], 'est' => $r['est'],
                'ops' => str_pad(substr($r['o'] . $r['m'], 0, $fix), 192, '?'), 'soc' => array_values($soc),
                'P' => $r['c']['P'], 'V' => $r['c']['V'], 'L' => $r['c']['L'], 'M' => $r['c']['M']);
        }
        return array('cap' => $cap, 'curves' => $curves, 'runs' => $runs);
    }

    /** Messwerte des Tages und des Folgetags: [Slot => Werte, fehlende Messstellen]. Nur Viertelstunden mit allen Werten. */
    private function planReviewMeasured(string $date): array
    {
        $archive = $this->getArchiveInstanceId();
        $inv = $this->getInverterEntry();
        $ids = array('grid' => (int)($inv['gridPowerID'] ?? 0), 'pv' => (int)($inv['pvPowerID'] ?? 0), 'battery' => (int)($inv['batPowerID'] ?? 0), 'soc' => (int)($inv['socID'] ?? 0));
        $missing = array();
        foreach ($ids as $n => $vid) { if ($archive <= 0 || $vid <= 0 || !@AC_GetLoggingStatus($archive, $vid)) { $missing[] = $n; } }
        if (!empty($missing)) { return array(array(), $missing); }
        // Gleiche Grenzen gegen Messfehler wie die EMS-Bilanz (einzelne Ausreisser im MW-Bereich, 0.115.2)
        $maxW = (float)$this->ReadPropertyInteger('EMS_Max_Power_W');
        $lim = $this->getBatteryPowerLimitsKw($inv, $maxW, $this->batteryCapacityKwh());
        $plaus = max(30000.0, 2000.0 * max((float)$lim['chargeKw'], (float)($lim['dischargeKw'] ?? 0), $maxW / 1000.0));
        $from = (int)strtotime($date . ' 00:00:00'); $mid = (int)strtotime($date . ' +1 day'); $to = min(time(), (int)strtotime($date . ' +2 days'));
        // Nur abgeschlossene Viertelstunden
        $to = $to - $to % 900;
        $series = function (int $vid, float $clip, bool $last = false) use ($archive, $from, $mid, $to): array {
            $sum = array(); $cnt = array(); $ts = array();
            foreach ((array)@AC_GetAggregatedValues($archive, $vid, 5, $from, $to - 1, 0) as $x) {
                $t = (int)$x['TimeStamp']; $v = (float)$x['Avg'];
                if ($t < $from || $t >= $to || ($clip > 0 && abs($v) > $clip)) { continue; }
                // Slot nach Uhrzeit wie im Tagesplan, damit es auch an Tagen mit Zeitumstellung passt
                $k = ($t >= $mid ? 96 : 0) + (int)date('G', $t) * 4 + intdiv((int)date('i', $t), 15);
                if ($last) { if ($t >= ($ts[$k] ?? 0)) { $ts[$k] = $t; $sum[$k] = $v; $cnt[$k] = 1; } continue; }
                $sum[$k] = ($sum[$k] ?? 0.0) + $v; $cnt[$k] = ($cnt[$k] ?? 0) + 1;
            }
            foreach ($sum as $k => $v) { $sum[$k] = $v / $cnt[$k]; }
            return $sum;
        };
        $grid = $series($ids['grid'], 10 * $plaus); $pv = $series($ids['pv'], 10 * $plaus); $bat = $series($ids['battery'], $plaus); $soc = $series($ids['soc'], 0.0, true);
        foreach ((array)($inv['extraPvIDs'] ?? array()) as $xid) {
            if ((int)$xid > 0 && @AC_GetLoggingStatus($archive, (int)$xid)) { foreach ($series((int)$xid, 10 * $plaus) as $k => $v) { if (isset($pv[$k])) { $pv[$k] += $v; } } }
        }
        $out = array();
        foreach ($grid as $k => $g) {
            if (!isset($pv[$k], $bat[$k], $soc[$k])) { continue; }
            $out[$k] = array('soc' => round($soc[$k], 1), 'pv' => (int)round(max(0.0, $pv[$k])), 'house' => (int)round(max(0.0, $pv[$k] + $bat[$k] - $g)),
                'gridCharge' => (int)round(min(max(0.0, -$bat[$k]), max(0.0, -$g))));
        }
        ksort($out);
        return array($out, array());
    }
}
