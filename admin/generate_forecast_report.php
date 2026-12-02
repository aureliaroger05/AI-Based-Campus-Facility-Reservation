<?php
require_once '../auth.php';
if (!isLoggedIn() || !isAdmin()) {
    header('Location: ../login.php');
    exit;
}

require_once '../ai_forecast.php';
require_once '../config.php';
require_once '../facilities.php';

$forecasts = getAllForecasts();
$facilityNames = [];
foreach (getFacilities() as $facility) {
    $facilityNames[(int)$facility['id']] = (string)$facility['name'];
}

$monthlyForecasts = [];
$reportRows = [];
foreach ($forecasts as $facilityId => $facilityForecast) {
    $facilityId = (int)$facilityId;
    $facilityName = $facilityNames[$facilityId] ?? 'Facility #' . $facilityId;

    foreach ($facilityForecast as $point) {
        $forecastDate = new DateTimeImmutable($point['date']);
        $monthKey = $forecastDate->format('Y-m');
        $predictedUsage = max(0, (int)$point['predicted_usage']);
        $dailyRow = [
            'month' => $forecastDate->format('F Y'),
            'facility' => $facilityName,
            'date' => $forecastDate->format('Y-m-d'),
            'day_name' => $forecastDate->format('l'),
            'predicted_usage' => $predictedUsage,
        ];

        if (!isset($monthlyForecasts[$monthKey])) {
            $monthlyForecasts[$monthKey] = [
                'label' => $forecastDate->format('F Y'),
                'total' => 0,
                'days' => [],
                'facilities' => [],
                'rows' => [],
            ];
        }

        if (!isset($monthlyForecasts[$monthKey]['facilities'][$facilityId])) {
            $monthlyForecasts[$monthKey]['facilities'][$facilityId] = [
                'name' => $facilityName,
                'total' => 0,
                'days' => 0,
                'peak_date' => $dailyRow['date'],
                'peak_usage' => -1,
            ];
        }

        $monthlyForecasts[$monthKey]['total'] += $predictedUsage;
        $monthlyForecasts[$monthKey]['days'][$dailyRow['date']] = true;
        $monthlyForecasts[$monthKey]['facilities'][$facilityId]['total'] += $predictedUsage;
        $monthlyForecasts[$monthKey]['facilities'][$facilityId]['days']++;
        if ($predictedUsage > $monthlyForecasts[$monthKey]['facilities'][$facilityId]['peak_usage']) {
            $monthlyForecasts[$monthKey]['facilities'][$facilityId]['peak_usage'] = $predictedUsage;
            $monthlyForecasts[$monthKey]['facilities'][$facilityId]['peak_date'] = $dailyRow['date'];
        }
        $monthlyForecasts[$monthKey]['rows'][] = $dailyRow;
        $reportRows[] = $dailyRow;
    }
}

ksort($monthlyForecasts);
foreach ($monthlyForecasts as &$monthForecast) {
    $monthForecast['days'] = count($monthForecast['days']);
    uasort($monthForecast['facilities'], function ($left, $right) {
        return strcasecmp($left['name'], $right['name']);
    });
    usort($monthForecast['rows'], function ($left, $right) {
        $dateOrder = strcmp($left['date'], $right['date']);
        return $dateOrder !== 0 ? $dateOrder : strcasecmp($left['facility'], $right['facility']);
    });
}
unset($monthForecast);

$forecastFacilityCount = 0;
$forecastPointCount = 0;
$forecastWindow = 0;
foreach ($forecasts as $fcast) {
    if (empty($fcast)) continue;
    $forecastFacilityCount++;
    $forecastPointCount += count($fcast);
    $forecastWindow = max($forecastWindow, count($fcast));
}

function rtfEscape($text) {
    $text = str_replace('\\', '\\\\', $text);
    $text = str_replace('{', '\\{', $text);
    $text = str_replace('}', '\\}', $text);
    return $text;
}

$rtf = "{\\rtf1\\ansi\\deff0 {\\fonttbl {\\f0 Times New Roman;}}\n";
$rtf .= "\\f0\\fs24\n";
$rtf .= "\\b\\fs36 ACLC Reservation System - Usage Forecast Report\\b0\\fs24\\par\n";
$rtf .= "\\par\n";
$rtf .= "Generated: " . rtfEscape(date('F j, Y \\a\\t g:i A')) . "\\par\n";
$rtf .= "Forecast Period: 90-day outlook\\par\n";
$rtf .= "Facilities Tracked: " . rtfEscape((string)$forecastFacilityCount) . "\\par\n";
$rtf .= "Total Forecast Points: " . rtfEscape((string)$forecastPointCount) . "\\par\n";
$rtf .= "Longest Outlook: " . rtfEscape($forecastWindow > 0 ? $forecastWindow . ' days' : '—') . "\\par\n";
$rtf .= "\\par\n";
$rtf .= "\\b\\fs28 Executive Summary\\b0\\fs24\\par\n";
$rtf .= "\\par\n";
$rtf .= "This report provides a detailed 90-day facility usage forecast based on historical reservation data. ";
$rtf .= "Projections are calculated using weekday averages from the most recent 30 usage-log dates, ";
$rtf .= "with a 5% growth adjustment factor applied.\\par\n";
$rtf .= "\\par\n";

foreach ($monthlyForecasts as $monthForecast) {
    $rtf .= "\\b\\fs30 " . rtfEscape($monthForecast['label']) . "\\b0\\fs24\\par\n";
    $rtf .= "Monthly Total: " . rtfEscape((string)(int)$monthForecast['total']) . " projected usage\\par\n";
    $rtf .= "Forecast Days: " . rtfEscape((string)(int)$monthForecast['days']) . "\\par\n";
    $rtf .= "Active Facilities: " . rtfEscape((string)count($monthForecast['facilities'])) . "\\par\n";
    $rtf .= "\\par\n";

    $rtf .= "\\b Facility Breakdown:\\b0\\par\n";
    $rtf .= "{\\trowd\\trgaph70\\trleft0\n";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx3000\n";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx6000\n";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx9000\n";
    $rtf .= "\\b Facility\\b0\\cell\\b Total Projected\\b0\\cell\\b Peak Day (Usage)\\b0\\cell\\row\n";

    foreach ($monthForecast['facilities'] as $facilityForecast) {
        $peakDate = date('D, M j, Y', strtotime($facilityForecast['peak_date']));
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx3000\n";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx6000\n";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx9000\n";
        $rtf .= rtfEscape($facilityForecast['name']) . "\\cell";
        $rtf .= rtfEscape((string)(int)$facilityForecast['total']) . "\\cell";
        $rtf .= rtfEscape($peakDate . ' (' . (int)$facilityForecast['peak_usage'] . ')') . "\\cell\\row\n";
    }
    $rtf .= "}\\par\n";
    $rtf .= "\\par\n";

    $rtf .= "\\b Daily Projections:\\b0\\par\n";
    $rtf .= "{\\trowd\\trgaph70\\trleft0\n";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx3000\n";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx5000\n";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx7000\n";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx9000\n";
    $rtf .= "\\b Facility\\b0\\cell\\b Date\\b0\\cell\\b Day\\b0\\cell\\b Projected Usage\\b0\\cell\\row\n";

    foreach ($monthForecast['rows'] as $reportRow) {
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx3000\n";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx5000\n";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx7000\n";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx9000\n";
        $rtf .= rtfEscape($reportRow['facility']) . "\\cell";
        $rtf .= rtfEscape(date('M j, Y', strtotime($reportRow['date']))) . "\\cell";
        $rtf .= rtfEscape($reportRow['day_name']) . "\\cell";
        $rtf .= rtfEscape((string)(int)$reportRow['predicted_usage']) . "\\cell\\row\n";
    }
    $rtf .= "}\\par\n";
    $rtf .= "\\page\n";
}

$rtf .= "\\par\n";
$rtf .= "\\b\\fs24 Methodology\\b0\\fs24\\par\n";
$rtf .= "\\par\n";
$rtf .= "1. Historical data is collected from the most recent 30 usage-log dates per facility.\\par\n";
$rtf .= "2. Average usage is calculated per weekday (Monday through Sunday).\\par\n";
$rtf .= "3. A 5% growth adjustment factor is applied to account for trends.\\par\n";
$rtf .= "4. Forecasts project 90 days forward from the current date.\\par\n";
$rtf .= "5. Monthly totals aggregate daily projections by calendar month.\\par\n";
$rtf .= "\\par\n";
$rtf .= "End of Report\\par\n";
$rtf .= "}";

header('Content-Type: application/rtf');
header('Content-Disposition: attachment; filename="facility-usage-forecast-' . date('Y-m-d') . '.rtf"');
header('Content-Length: ' . strlen($rtf));
echo $rtf;
exit;