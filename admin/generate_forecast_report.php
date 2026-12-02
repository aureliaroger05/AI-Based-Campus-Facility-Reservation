<?php
ob_start();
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
$annualTotal = 0;
$annualFacilityTotals = [];

foreach ($forecasts as $facilityId => $facilityForecast) {
    $facilityId = (int)$facilityId;
    $facilityName = $facilityNames[$facilityId] ?? 'Facility #' . $facilityId;

    if (!isset($annualFacilityTotals[$facilityId])) {
        $annualFacilityTotals[$facilityId] = [
            'name' => $facilityName,
            'total' => 0,
            'peak_usage' => 0,
            'peak_date' => '',
        ];
    }

    foreach ($facilityForecast as $point) {
        $forecastDate = new DateTimeImmutable($point['date']);
        $monthKey = $forecastDate->format('Y-m');
        $predictedUsage = max(0, (int)$point['predicted_usage']);
        $dailyRow = [
            'month' => $forecastDate->format('F Y'),
            'month_key' => $monthKey,
            'facility' => $facilityName,
            'facility_id' => $facilityId,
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

        $annualTotal += $predictedUsage;
        $annualFacilityTotals[$facilityId]['total'] += $predictedUsage;
        if ($predictedUsage > $annualFacilityTotals[$facilityId]['peak_usage']) {
            $annualFacilityTotals[$facilityId]['peak_usage'] = $predictedUsage;
            $annualFacilityTotals[$facilityId]['peak_date'] = $dailyRow['date'];
        }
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

uasort($annualFacilityTotals, function ($left, $right) {
    return $right['total'] <=> $left['total'];
});

$forecastFacilityCount = 0;
$forecastPointCount = 0;
$forecastWindow = 0;
foreach ($forecasts as $fcast) {
    if (empty($fcast)) continue;
    $forecastFacilityCount++;
    $forecastPointCount += count($fcast);
    $forecastWindow = max($forecastWindow, count($fcast));
}

$startDate = new DateTimeImmutable();
$endDate = $startDate->modify("+{$forecastWindow} days");
$reportYear = $startDate->format('Y');

function rtfEscape($text) {
    $text = str_replace('\\', '\\\\', $text);
    $text = str_replace('{', '\\{', $text);
    $text = str_replace('}', '\\}', $text);
    return $text;
}

$rtf = "{\\rtf1\\ansi\\deff0 {\\fonttbl {\\f0 Calibri;}{\\f1 Calibri Light;}{\\f2 Consolas;}}";
$rtf .= "{\\colortbl;\\red0\\green51\\blue102;\\red0\\green102\\blue153;\\red255\\green255\\blue255;\\red230\\green240\\blue250;}";
$rtf .= "\\paperw12240\\paperh15840\\margl1440\\margr1440\\margt1440\\margb1440";
$rtf .= "\\deftab720\\fs22\\f0\\cb3 ";

$rtf .= "\\pard\\qc\\b\\fs48\\cf1 ACLC Reservation System\\b0\\fs24\\cf0\\par";
$rtf .= "\\pard\\qc\\b\\fs36\\cf2 Annual Facility Usage Forecast Report\\b0\\fs24\\cf0\\par";
$rtf .= "\\par";
$rtf .= "\\pard\\qc\\fs24\\cf2 " . $reportYear . " Forecast Outlook (90-Day Projection)\\cf0\\par";
$rtf .= "\\par";
$rtf .= "\\pard\\qc\\brdrb\\brdrs\\brdrw20\\brsp20\\brdrcf2\\fs20 Generated: " . rtfEscape(date('F j, Y \\a\\t g:i A')) . "\\par";
$rtf .= "\\par\\par";

$rtf .= "\\pard\\b\\fs28\\cf1 Executive Summary\\b0\\fs24\\cf0\\par";
$rtf .= "\\par";
$rtf .= "{\\trowd\\trgaph70\\trleft0\\trrh280";
$rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat4\\cellx3500";
$rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat4\\cellx6000";
$rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat4\\cellx9000";
$rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat4\\cellx12240";
$rtf .= "\\b Metric\\b0\\cell\\b Value\\b0\\cell\\b Description\\b0\\cell\\b\\cell\\row";

$rows = [
    ['Report Period', $reportYear . ' (90-day outlook from ' . $startDate->format('M j, Y') . ')', 'Forecast generated from current date'],
    ['Facilities Tracked', (string)$forecastFacilityCount, 'Active facilities with historical usage data'],
    ['Total Forecast Points', (string)$forecastPointCount, 'Daily projections across all facilities'],
    ['Forecast Window', $forecastWindow . ' days', 'Projection horizon from today'],
    ['Annual Projected Usage', number_format((int)$annualTotal), 'Sum of all daily projections'],
    ['Average Daily Usage', $forecastPointCount > 0 ? number_format(round($annualTotal / $forecastPointCount)) : '0', 'Mean projected usage per day'],
    ['Methodology', 'Weekday averages + 5% growth', 'Based on last 30 usage-log dates per facility'],
];

foreach ($rows as $row) {
    $rtf .= "\\trowd\\trgaph70\\trleft0";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx3500";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx6000";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx9000";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx12240";
    $rtf .= rtfEscape($row[0]) . "\\cell";
    $rtf .= rtfEscape($row[1]) . "\\cell";
    $rtf .= rtfEscape($row[2]) . "\\cell\\cell\\row";
}
$rtf .= "}\\par\\par";

$rtf .= "\\pard\\b\\fs28\\cf1 Annual Facility Ranking\\b0\\fs24\\cf0\\par";
$rtf .= "\\par";
$rtf .= "{\\trowd\\trgaph70\\trleft0\\trrh280";
$rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat4\\cellx1000";
$rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat4\\cellx4000";
$rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat4\\cellx7000";
$rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat4\\cellx9000";
$rtf .= "\\b Rank\\b0\\cell\\b Facility\\b0\\cell\\b Total Projected\\b0\\cell\\b Peak Day (Usage)\\b0\\cell\\row";

$rank = 1;
foreach ($annualFacilityTotals as $facility) {
    $peakDate = $facility['peak_date'] ? date('D, M j, Y', strtotime($facility['peak_date'])) : '—';
    $rtf .= "\\trowd\\trgaph70\\trleft0";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx1000";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx4000";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx7000";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx9000";
    $rtf .= rtfEscape((string)$rank) . "\\cell";
    $rtf .= rtfEscape($facility['name']) . "\\cell";
    $rtf .= rtfEscape(number_format((int)$facility['total'])) . "\\cell";
    $rtf .= rtfEscape($peakDate . ' (' . (int)$facility['peak_usage'] . ')') . "\\cell\\row";
    $rank++;
}
$rtf .= "}\\par\\par";

$rtf .= "\\pard\\page\\b\\fs28\\cf1 Monthly Detailed Breakdown\\b0\\fs24\\cf0\\par";
$rtf .= "\\par";

$monthNum = 1;
foreach ($monthlyForecasts as $monthForecast) {
    $monthDate = DateTime::createFromFormat('Y-m', key($monthlyForecasts) === $monthForecast['label'] ? '' : array_search($monthForecast, $monthlyForecasts));
    $monthLabel = $monthForecast['label'];

    $rtf .= "\\pard\\b\\fs26\\cf1 Month " . $monthNum . ": " . rtfEscape($monthLabel) . "\\b0\\fs22\\cf0\\par";
    $rtf .= "\\par";

    $rtf .= "{\\trowd\\trgaph70\\trleft0\\trrh280";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat4\\cellx3500";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat4\\cellx6000";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat4\\cellx9000";
    $rtf .= "\\b Summary\\b0\\cell\\b Value\\b0\\cell\\b Notes\\b0\\cell\\row";

    $summaryRows = [
        ['Monthly Total', number_format((int)$monthForecast['total']) . ' projected', 'Aggregate of all daily projections'],
        ['Forecast Days', (string)(int)$monthForecast['days'], 'Unique dates in this month'],
        ['Active Facilities', (string)count($monthForecast['facilities']), 'Facilities with projections this month'],
        ['Avg Daily Total', $monthForecast['days'] > 0 ? number_format(round($monthForecast['total'] / $monthForecast['days'])) : '0', 'Mean across forecast days'],
    ];

    foreach ($summaryRows as $row) {
        $rtf .= "\\trowd\\trgaph70\\trleft0";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx3500";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx6000";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx9000";
        $rtf .= rtfEscape($row[0]) . "\\cell";
        $rtf .= rtfEscape($row[1]) . "\\cell";
        $rtf .= rtfEscape($row[2]) . "\\cell\\cell\\row";
    }
    $rtf .= "}\\par\\par";

    $rtf .= "\\pard\\b\\fs24 Facility Breakdown\\b0\\fs22\\par";
    $rtf .= "\\par";
    $rtf .= "{\\trowd\\trgaph70\\trleft0\\trrh280";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat4\\cellx3500";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat4\\cellx6000";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat4\\cellx9000";
    $rtf .= "\\b Facility\\b0\\cell\\b Total Projected\\b0\\cell\\b Peak Day (Usage)\\b0\\cell\\row";

    foreach ($monthForecast['facilities'] as $facilityForecast) {
        $peakDate = date('D, M j, Y', strtotime($facilityForecast['peak_date']));
        $rtf .= "\\trowd\\trgaph70\\trleft0";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx3500";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx6000";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\cellx9000";
        $rtf .= rtfEscape($facilityForecast['name']) . "\\cell";
        $rtf .= rtfEscape(number_format((int)$facilityForecast['total'])) . "\\cell";
        $rtf .= rtfEscape($peakDate . ' (' . (int)$facilityForecast['peak_usage'] . ')') . "\\cell\\row";
    }
    $rtf .= "}\\par\\par";

    $rtf .= "\\pard\\b\\fs24 Daily Projections\\b0\\fs22\\par";
    $rtf .= "\\par";

    $colWidths = [2800, 2200, 1800, 2200];
    $colHeaders = ['Facility', 'Date', 'Day', 'Projected Usage'];

    $rtf .= "{\\trowd\\trgaph70\\trleft0\\trrh280";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat4\\cellx2800";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat4\\cellx5000";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat4\\cellx6800";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat4\\cellx9000";
    foreach ($colHeaders as $i => $header) {
        $rtf .= "\\b " . rtfEscape($header) . "\\b0\\cell";
    }
    $rtf .= "\\row";

    $rowCount = 0;
    foreach ($monthForecast['rows'] as $reportRow) {
        $bg = $rowCount % 2 === 0 ? '\\clcbpat3' : '';
        $rtf .= "\\trowd\\trgaph70\\trleft0";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs" . $bg . "\\cellx2800";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs" . $bg . "\\cellx5000";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs" . $bg . "\\cellx6800";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs" . $bg . "\\cellx9000";
        $rtf .= rtfEscape($reportRow['facility']) . "\\cell";
        $rtf .= rtfEscape(date('M j, Y', strtotime($reportRow['date']))) . "\\cell";
        $rtf .= rtfEscape($reportRow['day_name']) . "\\cell";
        $rtf .= rtfEscape(number_format((int)$reportRow['predicted_usage'])) . "\\cell\\row";
        $rowCount++;
    }
    $rtf .= "}\\par\\par";

    if ($monthNum < count($monthlyForecasts)) {
        $rtf .= "\\page";
    }
    $monthNum++;
}

$rtf .= "\\pard\\page\\b\\fs28\\cf1 Methodology & Notes\\b0\\fs24\\cf0\\par";
$rtf .= "\\par";
$rtf .= "\\pard\\fi720 This forecast is generated using the following methodology:\\par\\par";
$rtf .= "\\pard\\fi720 \\bullet\\tab Historical data is collected from the most recent 30 usage-log dates per facility.\\par";
$rtf .= "\\pard\\fi720 \\bullet\\tab Average usage is calculated per weekday (Monday through Sunday) to capture weekly patterns.\\par";
$rtf .= "\\pard\\fi720 \\bullet\\tab A 5% growth adjustment factor is applied to account for anticipated trends.\\par";
$rtf .= "\\pard\\fi720 \\bullet\\tab Forecasts project 90 days forward from the current date (" . $startDate->format('F j, Y') . ").\\par";
$rtf .= "\\pard\\fi720 \\bullet\\tab Monthly totals aggregate daily projections by calendar month.\\par";
$rtf .= "\\pard\\fi720 \\bullet\\tab Peak usage days are identified per facility per month for capacity planning.\\par\\par";

$rtf .= "\\pard\\b\\fs22\\cf2 Important Notes:\\b0\\cf0\\par";
$rtf .= "\\pard\\fi720 \\bullet\\tab Projections are estimates based on historical patterns and may not reflect actual future usage.\\par";
$rtf .= "\\pard\\fi720 \\bullet\\tab External factors (holidays, events, maintenance) are not explicitly modeled.\\par";
$rtf .= "\\pard\\fi720 \\bullet\\tab This report should be used for planning purposes alongside operational judgment.\\par";
$rtf .= "\\pard\\fi720 \\bullet\\tab Regenerate monthly to incorporate latest reservation data.\\par\\par";

$rtf .= "\\pard\\qc\\brdrt\\brdrs\\brdrw20\\brsp20\\brdrcf2\\fs20";
$rtf .= "End of Report \\emdash ACLC Reservation System \\emdash " . rtfEscape(date('F Y')) . "\\par";
$rtf .= "}";

ob_end_clean();
header('Content-Type: application/rtf');
header('Content-Disposition: attachment; filename="ACLC_Annual_Usage_Forecast_' . $reportYear . '_' . date('Y-m-d') . '.rtf"');
header('Content-Length: ' . strlen($rtf));
echo $rtf;
exit;