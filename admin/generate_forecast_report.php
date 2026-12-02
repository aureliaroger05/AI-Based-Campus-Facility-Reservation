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
$avgDailyUsage = $forecastPointCount > 0 ? round($annualTotal / $forecastPointCount) : 0;

// Additional summary metrics
$topFacility = $annualFacilityTotals ? array_values($annualFacilityTotals)[0] : null;
$bottomFacility = $annualFacilityTotals ? array_values(array_reverse($annualFacilityTotals))[0] : null;
$peakUsageOverall = 0;
$peakDateOverall = '';
$peakFacilityOverall = '';

foreach ($annualFacilityTotals as $facility) {
    if ($facility['peak_usage'] > $peakUsageOverall) {
        $peakUsageOverall = $facility['peak_usage'];
        $peakDateOverall = $facility['peak_date'];
        $peakFacilityOverall = $facility['name'];
    }
}

// Find busiest month
$busiestMonth = null;
$busiestMonthTotal = 0;
foreach ($monthlyForecasts as $monthKey => $monthForecast) {
    if ($monthForecast['total'] > $busiestMonthTotal) {
        $busiestMonthTotal = $monthForecast['total'];
        $busiestMonth = $monthForecast['label'];
    }
}

// Weekday analysis
$weekdayTotals = [0,0,0,0,0,0,0];
$weekdayCounts = [0,0,0,0,0,0,0];
foreach ($reportRows as $row) {
    $weekday = (int)date('w', strtotime($row['date']));
    $weekdayTotals[$weekday] += $row['predicted_usage'];
    $weekdayCounts[$weekday]++;
}
$weekdayNames = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
$busiestWeekday = 0;
$busiestWeekdayAvg = 0;
for ($i = 0; $i < 7; $i++) {
    if ($weekdayCounts[$i] > 0) {
        $avg = $weekdayTotals[$i] / $weekdayCounts[$i];
        if ($avg > $busiestWeekdayAvg) {
            $busiestWeekdayAvg = $avg;
            $busiestWeekday = $i;
        }
    }
}

function rtfEscape($text) {
    $text = str_replace('\\', '\\\\', $text);
    $text = str_replace('{', '\\{', $text);
    $text = str_replace('}', '\\}', $text);
    return $text;
}

$rtf = "{\\rtf1\\ansi\\deff0 {\\fonttbl {\\f0 Calibri;}{\\f1 Calibri Light;}{\\f2 Consolas;}}";
$rtf .= "{\\colortbl;";
$rtf .= "\\red0\\green51\\blue102;";      // 1 - Dark Navy #003366
$rtf .= "\\red0\\green102\\blue153;";     // 2 - Medium Blue #006699
$rtf .= "\\red255\\green255\\blue255;";   // 3 - White
$rtf .= "\\red230\\green240\\blue250;";   // 4 - Light Blue #E6F0FA (alt row)
$rtf .= "\\red253\\green135\\blue160;";   // 5 - Alert Pink #FD87A0 (peak highlights)
$rtf .= "\\red80\\green90\\blue100;";     // 6 - Dark Gray text #505A64
$rtf .= "\\red100\\green115\\blue135;";   // 7 - Medium Gray #647387
$rtf .= "}";
$rtf .= "\\paperw12240\\paperh15840\\margl1080\\margr1080\\margt1080\\margb1080";
$rtf .= "\\deftab720\\fs22\\f0\\cb3 ";

$rtf .= "\\pard\\qc\\b\\fs44\\cf1 ACLC Reservation System\\b0\\fs22\\cf0\\par";
$rtf .= "\\pard\\qc\\brdrb\\brdrs\\brdrw15\\brsp120\\brdrcf2\\fs18\\cf2 Annual Facility Usage Forecast Report\\cf0\\par";
$rtf .= "\\par";
$rtf .= "\\pard\\qc\\fs22\\cf7 " . $reportYear . " Forecast Outlook \\u8212\\u8201 90-Day Projection\\cf0\\par";
$rtf .= "\\par";
$rtf .= "\\pard\\qc\\brdrb\\brdrs\\brdrw10\\brsp80\\brdrcf6\\fs18 Generated: " . rtfEscape(date('F j, Y \\a\\t g:i A')) . "\\par";
$rtf .= "\\par\\par";

$rtf .= "\\pard\\b\\fs30\\cf1 Executive Summary\\b0\\fs22\\cf0\\par";
$rtf .= "\\par";

$rtf .= "{\\trowd\\trgaph70\\trleft0\\trrh320";
$rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat1\\clvertalc\\cellx3200";
$rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat1\\clvertalc\\cellx5500";
$rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat1\\clvertalc\\cellx12240";
$rtf .= "\\b\\cf3 KPI\\cf0\\b0\\cell\\b\\cf3 Value\\cf0\\b0\\cell\\b\\cf3 Description\\cf0\\b0\\cell\\row";

$kpiRows = [
    ['Facilities Tracked', (string)$forecastFacilityCount, 'Active facilities with historical usage data'],
    ['Forecast Window', $forecastWindow . ' days', 'Projection horizon from today'],
    ['Total Forecast Points', (string)$forecastPointCount, 'Daily projections across all facilities'],
    ['Annual Projected Usage', number_format((int)$annualTotal), 'Sum of all daily projections'],
    ['Average Daily Usage', number_format($avgDailyUsage), 'Mean projected usage per day'],
    ['Most Used Facility', $topFacility ? $topFacility['name'] . ' (' . number_format((int)$topFacility['total']) . ')' : 'N/A', 'Highest projected usage across 90 days'],
    ['Least Used Facility', $bottomFacility ? $bottomFacility['name'] . ' (' . number_format((int)$bottomFacility['total']) . ')' : 'N/A', 'Lowest projected usage across 90 days'],
    ['Overall Peak Demand', $peakFacilityOverall . ' on ' . ($peakDateOverall ? date('D, M j, Y', strtotime($peakDateOverall)) : 'N/A') . ' (' . (int)$peakUsageOverall . ')', 'Highest single-day projection'],
    ['Busiest Month', $busiestMonth ? $busiestMonth . ' (' . number_format((int)$busiestMonthTotal) . ')' : 'N/A', 'Month with highest total projected usage'],
    ['Peak Weekday', $weekdayNames[$busiestWeekday] . ' (avg ' . round($busiestWeekdayAvg) . '/day)', 'Day of week with highest average demand'],
    ['Report Period', $reportYear . ' (90-day outlook from ' . $startDate->format('M j, Y') . ')', 'Forecast generated from current date'],
    ['Methodology', 'Weekday averages + 5% growth', 'Based on last 30 usage-log dates per facility'],
];

foreach ($kpiRows as $row) {
    $rtf .= "\\trowd\\trgaph70\\trleft0\\trrh280";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clvertalc\\cellx3200";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clvertalc\\cellx5500";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clvertalc\\cellx12240";
    $rtf .= rtfEscape($row[0]) . "\\cell";
    $rtf .= "\\b\\qc " . rtfEscape($row[1]) . "\\b0\\cell";
    $rtf .= "\\cf7 " . rtfEscape($row[2]) . "\\cf0\\cell\\row";
}
$rtf .= "}\\par\\par";

$rtf .= "\\pard\\b\\fs30\\cf1 Annual Facility Ranking\\b0\\fs22\\cf0\\par";
$rtf .= "\\par";

$rtf .= "{\\trowd\\trgaph70\\trleft0\\trrh320";
$rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat1\\clvertalc\\cellx1000";
$rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat1\\clvertalc\\cellx3800";
$rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat1\\clvertalc\\cellx6500";
$rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat1\\clvertalc\\cellx9500";
$rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat1\\clvertalc\\cellx12240";
$rtf .= "\\b\\cf3 Rank\\cf0\\b0\\cell\\b\\cf3 Facility\\cf0\\b0\\cell\\b\\cf3 Total Projected\\cf0\\b0\\cell\\b\\cf3 Peak Day (Usage)\\cf0\\b0\\cell\\b\\cf3 Utilization %\\cf0\\b0\\cell\\row";

$rank = 1;
foreach ($annualFacilityTotals as $facility) {
    $peakDate = $facility['peak_date'] ? date('D, M j, Y', strtotime($facility['peak_date'])) : '\u8212';
    $utilPct = $annualTotal > 0 ? round(($facility['total'] / $annualTotal) * 100, 1) : 0;
    $bg = $rank % 2 === 0 ? '\\clcbpat4' : '';
    $rtf .= "\\trowd\\trgaph70\\trleft0\\trrh280";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs" . $bg . "\\clvertalc\\cellx1000";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs" . $bg . "\\clvertalc\\cellx3800";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs" . $bg . "\\clvertalc\\cellx6500";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs" . $bg . "\\clvertalc\\cellx9500";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs" . $bg . "\\clvertalc\\cellx12240";
    $rtf .= "\\b\\qc " . rtfEscape((string)$rank) . "\\b0\\cell";
    $rtf .= rtfEscape($facility['name']) . "\\cell";
    $rtf .= "\\b\\qr " . rtfEscape(number_format((int)$facility['total'])) . "\\b0\\cell";
    $rtf .= "\\cf5 " . rtfEscape($peakDate . ' (' . (int)$facility['peak_usage'] . ')') . "\\cf0\\cell";
    $rtf .= "\\qc " . rtfEscape((string)$utilPct . '%') . "\\cell\\row";
    $rank++;
}
$rtf .= "}\\par\\par";

$monthKeys = array_keys($monthlyForecasts);
$monthNum = 1;
foreach ($monthlyForecasts as $monthForecast) {
    $monthLabel = $monthForecast['label'];
    
    if ($monthNum > 1) {
        $rtf .= "\\page";
    }
    
    $rtf .= "\\pard\\b\\fs26\\cf1 Month " . $monthNum . ": " . rtfEscape($monthLabel) . "\\b0\\fs22\\cf0\\par";
    $rtf .= "\\par";

    $rtf .= "{\\trowd\\trgaph70\\trleft0\\trrh300";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat1\\clvertalc\\cellx3200";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat1\\clvertalc\\cellx5500";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat1\\clvertalc\\cellx12240";
    $rtf .= "\\b\\cf3 Summary Metric\\cf0\\b0\\cell\\b\\cf3 Value\\cf0\\b0\\cell\\b\\cf3 Details\\cf0\\b0\\cell\\row";

    $summaryRows = [
        ['Monthly Total', number_format((int)$monthForecast['total']) . ' projected', 'Aggregate of all daily projections'],
        ['Forecast Days', (string)(int)$monthForecast['days'], 'Unique dates in this month'],
        ['Active Facilities', (string)count($monthForecast['facilities']), 'Facilities with projections this month'],
        ['Avg Daily Total', $monthForecast['days'] > 0 ? number_format(round($monthForecast['total'] / $monthForecast['days'])) : '0', 'Mean across forecast days'],
    ];

    foreach ($summaryRows as $row) {
        $rtf .= "\\trowd\\trgaph70\\trleft0\\trrh260";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clvertalc\\cellx3200";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clvertalc\\cellx5500";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clvertalc\\cellx12240";
        $rtf .= rtfEscape($row[0]) . "\\cell";
        $rtf .= "\\b\\qc " . rtfEscape($row[1]) . "\\b0\\cell";
        $rtf .= "\\cf7 " . rtfEscape($row[2]) . "\\cf0\\cell\\row";
    }
    $rtf .= "}\\par\\par";

    $rtf .= "\\pard\\b\\fs24\\cf2 Facility Breakdown\\b0\\fs22\\cf0\\par";
    $rtf .= "\\par";

    $rtf .= "{\\trowd\\trgaph70\\trleft0\\trrh300";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat1\\clvertalc\\cellx3200";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat1\\clvertalc\\cellx5500";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat1\\clvertalc\\cellx8000";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat1\\clvertalc\\cellx10500";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat1\\clvertalc\\cellx12240";
    $rtf .= "\\b\\cf3 Facility\\cf0\\b0\\cell\\b\\cf3 Total Projected\\cf0\\b0\\cell\\b\\cf3 Peak Day (Usage)\\cf0\\b0\\cell\\b\\cf3 Avg Daily\\cf0\\b0\\cell\\b\\cf3 Share %\\cf0\\b0\\cell\\row";

    foreach ($monthForecast['facilities'] as $facilityForecast) {
        $peakDate = date('D, M j, Y', strtotime($facilityForecast['peak_date']));
        $avgDaily = $facilityForecast['days'] > 0 ? round($facilityForecast['total'] / $facilityForecast['days']) : 0;
        $sharePct = $monthForecast['total'] > 0 ? round(($facilityForecast['total'] / $monthForecast['total']) * 100, 1) : 0;
        $rtf .= "\\trowd\\trgaph70\\trleft0\\trrh260";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clvertalc\\cellx3200";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clvertalc\\cellx5500";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clvertalc\\cellx8000";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clvertalc\\cellx10500";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clvertalc\\cellx12240";
        $rtf .= rtfEscape($facilityForecast['name']) . "\\cell";
        $rtf .= "\\b\\qr " . rtfEscape(number_format((int)$facilityForecast['total'])) . "\\b0\\cell";
        $rtf .= "\\cf5 " . rtfEscape($peakDate . ' (' . (int)$facilityForecast['peak_usage'] . ')') . "\\cf0\\cell";
        $rtf .= "\\qr " . rtfEscape(number_format($avgDaily)) . "\\cell";
        $rtf .= "\\qc " . rtfEscape((string)$sharePct . '%') . "\\cell\\row";
    }
    $rtf .= "}\\par\\par";

    $rtf .= "\\pard\\b\\fs24\\cf2 Daily Projections\\b0\\fs22\\cf0\\par";
    $rtf .= "\\par";

    $rtf .= "{\\trowd\\trgaph70\\trleft0\\trrh300";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat1\\clvertalc\\cellx2800";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat1\\clvertalc\\cellx4800";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat1\\clvertalc\\cellx6600";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat1\\clvertalc\\cellx9000";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat1\\clvertalc\\cellx11000";
    $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs\\clcbpat1\\clvertalc\\cellx12240";
    $rtf .= "\\b\\cf3 Facility\\cf0\\b0\\cell\\b\\cf3 Date\\cf0\\b0\\cell\\b\\cf3 Day\\cf0\\b0\\cell\\b\\cf3 Projected Usage\\cf0\\b0\\cell\\b\\cf3 Utilization Level\\cf0\\b0\\cell\\row";

    $rowCount = 0;
    foreach ($monthForecast['rows'] as $reportRow) {
        $bg = $rowCount % 2 === 0 ? '\\clcbpat4' : '';
        $usage = (int)$reportRow['predicted_usage'];
        $level = $usage === 0 ? 'None' : ($usage <= 2 ? 'Low' : ($usage <= 5 ? 'Medium' : 'High'));
        $levelColor = $usage === 0 ? '\\cf7' : ($usage <= 2 ? '\\cf2' : ($usage <= 5 ? '\\cf1' : '\\cf5'));
        $rtf .= "\\trowd\\trgaph70\\trleft0\\trrh240";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs" . $bg . "\\clvertalc\\cellx2800";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs" . $bg . "\\clvertalc\\cellx4800";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs" . $bg . "\\clvertalc\\cellx6600";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs" . $bg . "\\clvertalc\\cellx9000";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs" . $bg . "\\clvertalc\\cellx11000";
        $rtf .= "\\clbrdrt\\brdrs\\clbrdrl\\brdrs\\clbrdrb\\brdrs\\clbrdrr\\brdrs" . $bg . "\\clvertalc\\cellx12240";
        $rtf .= rtfEscape($reportRow['facility']) . "\\cell";
        $rtf .= "\\qc " . rtfEscape(date('M j, Y', strtotime($reportRow['date']))) . "\\cell";
        $rtf .= "\\qc " . rtfEscape($reportRow['day_name']) . "\\cell";
        $rtf .= "\\b\\qr " . rtfEscape(number_format($usage)) . "\\b0\\cell";
        $rtf .= $levelColor . "\\qc " . rtfEscape($level) . "\\cf0\\cell\\row";
        $rowCount++;
    }
    $rtf .= "}\\par\\par";

    $monthNum++;
}

$rtf .= "\\pard\\page\\b\\fs30\\cf1 Methodology & Notes\\b0\\fs22\\cf0\\par";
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

$rtf .= "\\pard\\qc\\brdrt\\brdrs\\brdrw20\\brsp20\\brdrcf2\\fs18\\cf6";
$rtf .= "End of Report \\u8212\\u8201 ACLC Reservation System \\u8212\\u8201 " . rtfEscape(date('F Y')) . "\\par";
$rtf .= "}";

ob_end_clean();
header('Content-Type: application/rtf');
header('Content-Disposition: attachment; filename="ACLC_Annual_Usage_Forecast_' . $reportYear . '_' . date('Y-m-d') . '.rtf"');
header('Content-Length: ' . strlen($rtf));
echo $rtf;
exit;