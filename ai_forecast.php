<?php
require_once 'config.php';
require_once 'facilities.php';

if (!function_exists('getForecast')) {
function getForecast($facility_id, $days_ahead = 90) {
    $pdo = getDB();
    $stmt = $pdo->prepare(
        "SELECT reserve_date, SUM(usage_count) AS count FROM usage_logs " .
        "WHERE facility_id = ? AND reserve_date <= CURDATE() " .
        "GROUP BY reserve_date ORDER BY reserve_date DESC LIMIT 30"
    );
    $stmt->execute([$facility_id]);
    $data = $stmt->fetchAll();

    if (empty($data)) return [];

    // Require minimum historical data for reliable forecast
    // With fewer than 7 days of data, the forecast is highly unreliable
    if (count($data) < 7) {
        return [];
    }

    $total_count = array_sum(array_column($data, 'count'));
    $days_count = count($data);
    $avg_usage = $days_count > 0 ? $total_count / $days_count : 0;

    // Use median for robustness against outlier days
    $counts = array_map('intval', array_column($data, 'count'));
    sort($counts);
    $mid = (int)floor(count($counts) / 2);
    $median_usage = count($counts) === 0 ? 0 : (count($counts) % 2 === 1
        ? $counts[$mid]
        : ($counts[$mid - 1] + $counts[$mid]) / 2);

    // Cap per-day baseline to avoid inflated single-day spikes
    $max_daily = !empty($counts) ? max($counts) : 0;
    $baseline_cap = max(1, (int)round($max_daily));

    $weekdayUsage = [];
    foreach ($data as $usageDay) {
        $weekday = (int)date('w', strtotime($usageDay['reserve_date']));
        if (!isset($weekdayUsage[$weekday])) {
            $weekdayUsage[$weekday] = ['total' => 0, 'days' => 0];
        }
        $weekdayUsage[$weekday]['total'] += min((int)$usageDay['count'], $baseline_cap);
        $weekdayUsage[$weekday]['days']++;
    }

    $weekdayAverages = [];
    foreach ($weekdayUsage as $weekday => $usage) {
        $weekdayAverages[$weekday] = $usage['days'] > 0 ? $usage['total'] / $usage['days'] : $avg_usage;
    }

    $trend_factor = 1.0;
    // Predict the next 3 months (skip current month)
    $startDate = new DateTimeImmutable('first day of next month');
    $daysAhead = 90;
    $forecast = [];
    for ($i = 0; $i < $daysAhead; $i++) {
        $date = $startDate->modify("+$i days")->format('Y-m-d');
        $weekday = (int)date('w', strtotime($date));
        $baseline = $weekdayAverages[$weekday] ?? $avg_usage;
        // Blend weekday pattern with overall median to smooth noise (favor median)
        $blended = (0.3 * $baseline) + (0.7 * $median_usage);
        $pred = round($blended * $trend_factor);
        // Cap projection at the historical median to keep it realistic
        $pred = min($pred, max(1, (int)round($median_usage)));
        if ($weekday === 0) {
            $pred = 0; // School closed on Sundays
        }
        $forecast[] = ['date' => $date, 'predicted_usage' => max(0, $pred)];
    }
    return $forecast;
}
}

if (!function_exists('getAllForecasts')) {
function getAllForecasts() {
    $facilities = getFacilities();
    $forecasts = [];
    foreach ($facilities as $f) {
        $forecasts[$f['id']] = getForecast($f['id']);
    }
    return $forecasts;
}
}

?>

