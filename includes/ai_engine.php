<?php
/**
 * ─────────────────────────────────────────────────────────────
 *  ATCRMS AI ENGINE  —  Predictive Compliance & Revenue Intelligence
 * ─────────────────────────────────────────────────────────────
 *  Pure-PHP, dependency-free predictive layer. No external API
 *  keys required, so it runs identically on any XAMPP/WAMP/LAMP
 *  install. Every model below is intentionally transparent and
 *  explainable (documented inline) for academic defense.
 *
 *  Models implemented:
 *    1. forecastRevenue()        — Ordinary Least-Squares (OLS)
 *                                   linear regression trend model
 *                                   with weighted-moving-average
 *                                   fallback for short series.
 *    2. computeComplianceRisk()  — Weighted multi-factor scoring
 *                                   model (0–100 risk score).
 *    3. detectAnomalies()        — Rule-based deviation detection
 *                                   against the expected PAYE
 *                                   engine output.
 *    4. generateInsightNarrative() — Template-driven NLG that
 *                                   turns model output into plain
 *                                   English.
 * ─────────────────────────────────────────────────────────────
 */

// ── 1. REVENUE FORECASTING ──────────────────────────────────────
//
// Given a chronological series of monthly totals, fits a simple
// linear regression line  y = a + bx  using the least-squares
// method:
//
//    b = ( n·Σxy − Σx·Σy ) / ( n·Σx² − (Σx)² )
//    a = ( Σy − b·Σx ) / n
//
// then projects `months` steps beyond the series. If fewer than
// 3 data points exist (too little history for a trend line), it
// falls back to a weighted moving average (recent months weighted
// higher) so the module still produces a sensible number instead
// of an unstable regression on 1–2 points.
//
// Returns projected values plus a naive ±confidence band derived
// from the residual standard deviation of the fit (wider band =
// less predictable / more volatile history).

function forecastRevenue(array $series, int $months = 3): array {
    $n = count($series);
    $values = array_values($series);

    if ($n === 0) {
        return ['method' => 'insufficient_data', 'projections' => array_fill(0, $months, 0), 'band' => 0, 'trend' => 'flat'];
    }

    if ($n < 3) {
        // Weighted moving average fallback: most recent month counts most.
        $weights = range(1, $n);
        $weightSum = array_sum($weights);
        $wma = 0;
        foreach ($values as $i => $v) $wma += $v * $weights[$i];
        $wma /= $weightSum;
        return [
            'method'      => 'weighted_moving_average',
            'projections' => array_fill(0, $months, round($wma, 2)),
            'band'        => round($wma * 0.15, 2), // heuristic 15% band on thin data
            'trend'       => 'flat',
        ];
    }

    $xs = range(0, $n - 1);
    $sumX  = array_sum($xs);
    $sumY  = array_sum($values);
    $sumXY = 0; $sumX2 = 0;
    foreach ($xs as $i => $x) { $sumXY += $x * $values[$i]; $sumX2 += $x * $x; }

    $denominator = ($n * $sumX2) - ($sumX * $sumX);
    $b = $denominator != 0 ? (($n * $sumXY) - ($sumX * $sumY)) / $denominator : 0;
    $a = ($sumY - $b * $sumX) / $n;

    // Residual standard deviation → confidence band width
    $sqErr = 0;
    foreach ($xs as $i => $x) {
        $predicted = $a + $b * $x;
        $sqErr += pow($values[$i] - $predicted, 2);
    }
    $stdDev = sqrt($sqErr / $n);

    $projections = [];
    for ($i = 0; $i < $months; $i++) {
        $x = $n + $i;
        $projections[] = max(0, round($a + $b * $x, 2));
    }

    $trend = $b > (0.02 * max(1, $sumY / $n)) ? 'rising' : ($b < (-0.02 * max(1, $sumY / $n)) ? 'falling' : 'flat');

    return [
        'method'      => 'linear_regression',
        'slope'       => round($b, 2),
        'intercept'   => round($a, 2),
        'projections' => $projections,
        'band'        => round($stdDev, 2),
        'trend'       => $trend,
    ];
}

// ── 2. COMPLIANCE RISK SCORING ──────────────────────────────────
//
// Produces a 0–100 "risk of becoming/remaining non-compliant"
// score from four weighted, individually explainable factors.
// Weights sum to 100 so the score reads directly as a percentage.
//
//   Factor                         Weight   Rationale
//   ─────────────────────────────  ──────   ───────────────────────────
//   Late/overdue/partial ratio       40      Strongest direct signal —
//                                             history of missed remittance
//   Current streak of bad months     25      Recent trend matters more
//                                             than an old one-off miss
//   Remittance vs. payroll gap       20      Are they paying less PAYE
//                                             than their own payroll
//                                             implies they should?
//   Payment recency                  15      How long since last payment
//
// The function returns the score, tier (Low/Medium/High), and the
// individual factor contributions so the UI can show *why*.

function computeComplianceRisk(array $records, float $expectedMonthly = 0, ?string $lastPaymentDate = null): array {
    $total = count($records);
    if ($total === 0) {
        return ['score' => 0, 'tier' => 'Unrated', 'factors' => [], 'note' => 'No PAYE history yet.'];
    }

    // Factor 1: bad-month ratio (0-40 pts)
    $badStatuses = ['unpaid', 'overdue', 'partial'];
    $badCount = 0;
    foreach ($records as $r) if (in_array($r['status'], $badStatuses)) $badCount++;
    $badRatio = $badCount / $total;
    $f1 = round($badRatio * 40, 1);

    // Factor 2: current consecutive bad streak, counting back from most
    // recent month (0-25 pts, saturates at 4+ consecutive months)
    $streak = 0;
    for ($i = $total - 1; $i >= 0; $i--) {
        if (in_array($records[$i]['status'], $badStatuses)) { $streak++; } else { break; }
    }
    $f2 = round(min($streak / 4, 1) * 25, 1);

    // Factor 3: remittance-vs-payroll gap (0-20 pts)
    // Compares what was actually paid on average vs. what the PAYE
    // engine says should have been due, based on current payroll.
    $avgPaid = 0;
    foreach ($records as $r) $avgPaid += (float)$r['total_paid'];
    $avgPaid /= $total;
    $gapRatio = $expectedMonthly > 0 ? max(0, ($expectedMonthly - $avgPaid) / $expectedMonthly) : 0;
    $f3 = round(min($gapRatio, 1) * 20, 1);

    // Factor 4: payment recency (0-15 pts)
    $f4 = 0;
    if ($lastPaymentDate) {
        $daysSince = (time() - strtotime($lastPaymentDate)) / 86400;
        $f4 = round(min($daysSince / 90, 1) * 15, 1); // saturates at 90+ days
    } else {
        $f4 = 15; // never paid = max recency penalty
    }

    $score = round($f1 + $f2 + $f3 + $f4, 1);
    $score = max(0, min(100, $score));

    $tier = $score >= 65 ? 'High' : ($score >= 35 ? 'Medium' : 'Low');

    return [
        'score'   => $score,
        'tier'    => $tier,
        'factors' => [
            ['label' => 'Missed / overdue / partial history', 'points' => $f1, 'max' => 40],
            ['label' => 'Current consecutive bad-payment streak', 'points' => $f2, 'max' => 25],
            ['label' => 'Remittance shortfall vs. expected PAYE', 'points' => $f3, 'max' => 20],
            ['label' => 'Time since last payment', 'points' => $f4, 'max' => 15],
        ],
    ];
}

// ── 3. ANOMALY DETECTION ────────────────────────────────────────
//
// Flags payment discrepancies in three cases:
// 1. Payment status is 'unpaid' or 'overdue' — clear miss
// 2. Payment is 'partial' — underpaid vs. what was declared due
// 3. Payment amount materially differs from declared due (>15% gap)
//
// This aligns AI insights with actual payment performance, including
// both under-remittance and over-remittance anomalies.

function detectAnomalies(array $records, float $expectedMonthly = 0, float $thresholdPct = 0.15): array {
    $anomalies = [];

    foreach ($records as $r) {
        $due = (float)$r['total_due'];
        $paid = (float)$r['total_paid'];
        $status = $r['status'] ?? '';

        // Skip records with no due amount
        if ($due <= 0) continue;

        // Flag missed or unpaid months
        if (in_array($status, ['unpaid', 'overdue'])) {
            $anomalies[] = [
                'pay_month'   => $r['pay_month'],
                'declared'    => $due,
                'paid'        => 0,
                'deviation'   => -100,
                'direction'   => 'unpaid',
                'severity'    => 'critical',
            ];
            continue;
        }

        // Flag significantly underpaid months (paid < 85% of due)
        if ($status === 'partial' || ($paid > 0 && $paid < $due * (1 - $thresholdPct))) {
            $gap = (($due - $paid) / $due) * 100;
            $anomalies[] = [
                'pay_month'   => $r['pay_month'],
                'declared'    => round($due, 2),
                'paid'        => round($paid, 2),
                'deviation'   => round(-$gap, 1),
                'direction'   => 'underpaid',
                'severity'    => 'warning',
            ];
            continue;
        }

        // Flag materially overpaid months (paid > 115% of due)
        if ($paid > $due * (1 + $thresholdPct)) {
            $gap = (($paid - $due) / $due) * 100;
            $anomalies[] = [
                'pay_month'   => $r['pay_month'],
                'declared'    => round($due, 2),
                'paid'        => round($paid, 2),
                'deviation'   => round($gap, 1),
                'direction'   => 'overpaid',
                'severity'    => 'warning',
            ];
        }
    }
    return $anomalies;
}

// ── 4. NATURAL LANGUAGE INSIGHT GENERATOR ───────────────────────
//
// Rule-based NLG — no external API required. Converts model output
// into a short, decision-ready narrative. Highlights actual payment
// performance issues rather than structural discrepancies.

function generateInsightNarrative(string $companyName, array $risk, array $forecast, array $anomalies): string {
    $parts = [];

    $parts[] = "{$companyName} has a compliance risk score of {$risk['score']}/100 ({$risk['tier']} risk).";

    if ($risk['tier'] === 'High') {
        $parts[] = "This employer shows a strong pattern of missed or late remittances and should be prioritized for outreach or enforcement action.";
    } elseif ($risk['tier'] === 'Medium') {
        $parts[] = "Some payment irregularities exist; a compliance reminder now could prevent escalation.";
    } elseif ($risk['tier'] === 'Low') {
        $parts[] = "Payment history is largely healthy with no urgent action needed.";
    }

    if (!empty($forecast['projections'])) {
        $next = $forecast['projections'][0] ?? 0;
        $trendWord = $forecast['trend'] === 'rising' ? 'trending upward' : ($forecast['trend'] === 'falling' ? 'trending downward' : 'holding steady');
        $parts[] = "Projected remittance for next month is approximately " . fmtNairaK($next) . ", {$trendWord} based on recent history.";
    }

    if (!empty($anomalies)) {
        $criticalCount = count(array_filter($anomalies, fn($a) => $a['direction'] === 'unpaid'));
        $warningCount = count(array_filter($anomalies, fn($a) => $a['direction'] === 'underpaid'));
        
        if ($criticalCount > 0) {
            $parts[] = "{$criticalCount} month(s) have unpaid or overdue PAYE remittances requiring immediate attention.";
        }
        if ($warningCount > 0) {
            $parts[] = "{$warningCount} month(s) show partial payments below 85% of declared dues.";
        }
    }

    return implode(' ', $parts);
}

// ── 5. AUDIT LOGGING ─────────────────────────────────────────────
//
// Persists a snapshot of each prediction run so forecasts/risk
// scores are auditable over time (useful evidence for your project
// documentation and for tracking model drift).

function logAiPrediction(int $employerId, string $type, array $payload): void {
    try {
        db()->prepare("INSERT INTO ai_forecast_log (employer_id, prediction_type, payload) VALUES (?,?,?)")
            ->execute([$employerId, $type, json_encode($payload)]);
    } catch (Exception $e) { /* silent — non-critical */ }
}
