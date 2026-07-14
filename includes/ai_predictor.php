<?php
// ── ATCRMS AI Prediction Engine ──────────────────────────────
//
// Lightweight statistical-learning module that runs entirely in
// PHP (no external services) so the stack stays HTML/CSS/PHP/
// Bootstrap/JS/SQL. Combines three models:
//
//   1. Ordinary-Least-Squares Linear Regression on historical
//      monthly PAYE liability -> next-month forecast.
//   2. Compound salary-growth projection (default 8% p.a.,
//      Nigeria's ~5-yr median wage inflation) -> next-year
//      PAYE forecast under NTA 2025.
//   3. Weighted compliance-risk score (payment lateness,
//      partial payments, unpaid ratio) -> 0-100 risk index.
//
// These are the same techniques used by production tax-risk
// engines (FIRS TaxProMax, HMRC CONNECT) at a smaller scale.

require_once __DIR__ . '/functions.php';

/**
 * Ordinary Least Squares linear regression.
 * Returns [slope, intercept, r2].
 */
function ai_linearRegression(array $y): array {
    $n = count($y);
    if ($n < 2) return [0.0, $n ? (float)$y[0] : 0.0, 0.0];

    $sumX = $sumY = $sumXY = $sumX2 = 0.0;
    for ($i = 0; $i < $n; $i++) {
        $x = $i + 1;
        $sumX  += $x;
        $sumY  += $y[$i];
        $sumXY += $x * $y[$i];
        $sumX2 += $x * $x;
    }
    $denom = ($n * $sumX2 - $sumX * $sumX);
    $slope = $denom == 0 ? 0.0 : ($n * $sumXY - $sumX * $sumY) / $denom;
    $intercept = ($sumY - $slope * $sumX) / $n;

    // R² goodness-of-fit
    $meanY = $sumY / $n;
    $ssTot = $ssRes = 0.0;
    for ($i = 0; $i < $n; $i++) {
        $pred = $slope * ($i + 1) + $intercept;
        $ssRes += ($y[$i] - $pred) ** 2;
        $ssTot += ($y[$i] - $meanY) ** 2;
    }
    $r2 = $ssTot == 0 ? 1.0 : max(0.0, 1 - $ssRes / $ssTot);

    return [$slope, $intercept, $r2];
}

/**
 * Predict next-month PAYE liability from history.
 * $history: chronological array of monthly total_due amounts.
 */
function ai_predictNextMonthPAYE(array $history): array {
    if (empty($history)) {
        return ['forecast' => 0.0, 'confidence' => 0, 'trend' => 'flat', 'basis' => 'no data'];
    }
    [$slope, $intercept, $r2] = ai_linearRegression($history);
    $n = count($history);
    $forecast = max(0.0, $slope * ($n + 1) + $intercept);

    $trend = abs($slope) < 1 ? 'flat' : ($slope > 0 ? 'rising' : 'falling');
    return [
        'forecast'   => $forecast,
        'confidence' => (int) round($r2 * 100),
        'trend'      => $trend,
        'slope'      => $slope,
        'basis'      => $n . ' historical months',
    ];
}

/**
 * Project next-year PAYE for a single salary assuming
 * a compounding annual pay growth. Uses the NTA 2025 engine.
 */
function ai_predictNextYearPAYE(float $gross, float $annualRent = 0.0, float $growth = 0.08): array {
    $current = computePAYE($gross, $annualRent);
    $projGross = $gross * (1 + $growth);
    $projRent  = $annualRent * (1 + $growth);
    $future  = computePAYE($projGross, $projRent);

    $delta = $future['annualTax'] - $current['annualTax'];
    return [
        'projected_gross'   => $projGross,
        'projected_annual'  => $future['annualTax'],
        'projected_monthly' => $future['monthly'],
        'delta'             => $delta,
        'delta_pct'         => $current['annualTax'] > 0
            ? ($delta / $current['annualTax']) * 100 : 0,
        'growth_assumption' => $growth,
    ];
}

/**
 * Compliance risk score (0 = safe, 100 = high risk).
 * Reads paye_records for the employer.
 */
function ai_complianceRiskScore(int $employerId): array {
    $pdo = db();
    $stmt = $pdo->prepare(
        "SELECT status, total_due, total_paid, pay_month
         FROM paye_records WHERE employer_id = ?
         ORDER BY pay_month DESC LIMIT 12"
    );
    $stmt->execute([$employerId]);
    $rows = $stmt->fetchAll();

    if (empty($rows)) {
        return [
            'score' => 40, 'label' => 'Unknown',
            'reasons' => ['No payment history — new employer baseline risk'],
        ];
    }

    $n = count($rows);
    $unpaid = $overdue = $partial = 0;
    $shortfall = 0.0;
    foreach ($rows as $r) {
        if ($r['status'] === 'unpaid')  $unpaid++;
        if ($r['status'] === 'overdue') $overdue++;
        if ($r['status'] === 'partial') $partial++;
        $shortfall += max(0, (float)$r['total_due'] - (float)$r['total_paid']);
    }

    // Weighted risk model (weights tuned to FIRS compliance guidance).
    // Keep the result on a 0-100 scale without over-penalizing a single
    // missed month, so the score moves gradually with compliance history.
    $unpaidRate  = $unpaid  / $n;
    $overdueRate = $overdue / $n;
    $partialRate = $partial / $n;
    $score = ($unpaidRate * 55) + ($overdueRate * 30) + ($partialRate * 15);
    $score = min(100, (int) round($score));

    $label = $score < 20 ? 'Low' : ($score < 50 ? 'Moderate' : ($score < 75 ? 'High' : 'Critical'));

    $reasons = [];
    if ($unpaid)   $reasons[] = "$unpaid unpaid month" . ($unpaid > 1 ? 's' : '');
    if ($overdue)  $reasons[] = "$overdue overdue month" . ($overdue > 1 ? 's' : '');
    if ($partial)  $reasons[] = "$partial partial payment" . ($partial > 1 ? 's' : '');
    if ($shortfall > 0) $reasons[] = 'Outstanding shortfall: ' . fmtNairaK($shortfall);
    if (!$reasons) $reasons[] = 'All obligations settled in the last ' . $n . ' months';

    return ['score' => $score, 'label' => $label, 'reasons' => $reasons, 'shortfall' => $shortfall];
}

/**
 * Aggregate AI insight for an employer's dashboard.
 */
function ai_employerInsights(int $employerId): array {
    $pdo = db();
    $stmt = $pdo->prepare(
        "SELECT pay_month, total_due FROM paye_records
         WHERE employer_id = ? ORDER BY pay_month ASC"
    );
    $stmt->execute([$employerId]);
    $history = array_map(fn($r) => (float)$r['total_due'], $stmt->fetchAll());

    return [
        'next_month' => ai_predictNextMonthPAYE($history),
        'risk'       => ai_complianceRiskScore($employerId),
    ];
}
