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
require_once '../vendor/autoload.php';

use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Style\Table as TableStyle;
use PhpOffice\PhpWord\Style\Font;
use PhpOffice\PhpWord\Style\Paragraph;
use PhpOffice\PhpWord\SimpleType\TblWidth;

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

$phpWord = new PhpWord();

$sectionStyle = [
    'marginLeft' => 720,
    'marginRight' => 720,
    'marginTop' => 720,
    'marginBottom' => 720,
];
$section = $phpWord->addSection($sectionStyle);

$headerFont = ['name' => 'Calibri', 'bold' => true, 'color' => '003366', 'size' => 20];
$subHeaderFont = ['name' => 'Calibri', 'bold' => true, 'color' => '006699', 'size' => 14];
$titleFont = ['name' => 'Calibri', 'bold' => true, 'color' => '003366', 'size' => 26];
$bodyFont = ['name' => 'Calibri', 'size' => 11];
$smallFont = ['name' => 'Calibri', 'size' => 10, 'color' => '647387'];
$tableHeaderFont = ['name' => 'Calibri', 'bold' => true, 'color' => 'FFFFFF', 'size' => 10];
$tableCellFont = ['name' => 'Calibri', 'size' => 9];
$tableCellBoldFont = ['name' => 'Calibri', 'bold' => true, 'size' => 9];

$tableStyle = [
    'borderSize' => 6,
    'borderColor' => 'DCE6F2',
    'cellMargin' => 60,
    'alignment' => 'center',
    'width' => 100 * 50,
    'unit' => TblWidth::PERCENT,
];

$headerRowStyle = ['bgColor' => '003366'];
$altRowStyle = ['bgColor' => 'E6F0FA'];
$whiteRowStyle = ['bgColor' => 'FFFFFF'];

$section->addText('ACLC Reservation System', $headerFont, ['alignment' => 'center', 'spaceAfter' => 60]);
$section->addText('Annual Facility Usage Forecast Report', $titleFont, ['alignment' => 'center', 'spaceAfter' => 120]);
$section->addText("{$reportYear} Forecast Outlook \u2014 90-Day Projection", $subHeaderFont, ['alignment' => 'center', 'spaceAfter' => 120]);
$section->addText('Generated: ' . date('F j, Y \a\t g:i A'), $smallFont, ['alignment' => 'center', 'spaceAfter' => 240]);

$section->addText('Executive Summary', $headerFont, ['spaceBefore' => 120, 'spaceAfter' => 120]);

$kpiTable = $section->addTable($tableStyle);
$kpiTable->addRow();
$kpiTable->addCell(2000, $headerRowStyle)->addText('KPI', $tableHeaderFont, ['alignment' => 'center']);
$kpiTable->addCell(3500, $headerRowStyle)->addText('Value', $tableHeaderFont, ['alignment' => 'center']);
$kpiTable->addCell(5000, $headerRowStyle)->addText('Description', $tableHeaderFont, ['alignment' => 'center']);

$kpiRows = [
    ['Facilities Tracked', (string)$forecastFacilityCount, 'Active facilities with historical usage data'],
    ['Forecast Window', $forecastWindow . ' days', 'Projection horizon from today'],
    ['Total Forecast Points', (string)$forecastPointCount, 'Daily projections across all facilities'],
    ['Annual Projected Usage', number_format((int)$annualTotal), 'Sum of all daily projections'],
    ['Average Daily Usage', number_format($avgDailyUsage), 'Mean projected usage per day'],
    ['Report Period', $reportYear . ' (90-day outlook from ' . $startDate->format('M j, Y') . ')', 'Forecast generated from current date'],
    ['Methodology', 'Weekday averages + 5% growth', 'Based on last 30 usage-log dates per facility'],
];

foreach ($kpiRows as $i => $row) {
    $rowStyle = $i % 2 === 0 ? $whiteRowStyle : $altRowStyle;
    $kpiTable->addRow();
    $kpiTable->addCell(2000, $rowStyle)->addText($row[0], $tableCellFont);
    $kpiTable->addCell(3500, $rowStyle)->addText($row[1], $tableCellBoldFont, ['alignment' => 'center']);
    $kpiTable->addCell(5000, $rowStyle)->addText($row[2], $tableCellFont, ['alignment' => 'left']);
}

$section->addText('Annual Facility Ranking', $headerFont, ['spaceBefore' => 240, 'spaceAfter' => 120]);

$rankTable = $section->addTable($tableStyle);
$rankTable->addRow();
$rankTable->addCell(1000, $headerRowStyle)->addText('Rank', $tableHeaderFont, ['alignment' => 'center']);
$rankTable->addCell(3000, $headerRowStyle)->addText('Facility', $tableHeaderFont, ['alignment' => 'center']);
$rankTable->addCell(2500, $headerRowStyle)->addText('Total Projected', $tableHeaderFont, ['alignment' => 'center']);
$rankTable->addCell(3000, $headerRowStyle)->addText('Peak Day (Usage)', $tableHeaderFont, ['alignment' => 'center']);
$rankTable->addCell(1500, $headerRowStyle)->addText('Utilization %', $tableHeaderFont, ['alignment' => 'center']);

$rank = 1;
foreach ($annualFacilityTotals as $facility) {
    $peakDate = $facility['peak_date'] ? date('D, M j, Y', strtotime($facility['peak_date'])) : '\u2014';
    $utilPct = $annualTotal > 0 ? round(($facility['total'] / $annualTotal) * 100, 1) : 0;
    $rowStyle = $rank % 2 === 0 ? $altRowStyle : $whiteRowStyle;
    
    $rankTable->addRow();
    $rankTable->addCell(1000, $rowStyle)->addText((string)$rank, $tableCellFont, ['alignment' => 'center']);
    $rankTable->addCell(3000, $rowStyle)->addText($facility['name'], $tableCellFont);
    $rankTable->addCell(2500, $rowStyle)->addText(number_format((int)$facility['total']), $tableCellBoldFont, ['alignment' => 'right']);
    $cell = $rankTable->addCell(3000, $rowStyle);
    $cell->addText($peakDate . ' (' . (int)$facility['peak_usage'] . ')', $tableCellFont, ['alignment' => 'center']);
    $rankTable->addCell(1500, $rowStyle)->addText((string)$utilPct . '%', $tableCellFont, ['alignment' => 'center']);
    $rank++;
}

$monthKeys = array_keys($monthlyForecasts);
$monthNum = 1;
foreach ($monthlyForecasts as $monthForecast) {
    $monthLabel = $monthForecast['label'];
    
    if ($monthNum > 1) {
        $section->addPageBreak();
    }
    
    $section->addText("Month {$monthNum}: {$monthLabel}", ['name' => 'Calibri', 'bold' => true, 'color' => '003366', 'size' => 16], ['spaceBefore' => 120, 'spaceAfter' => 120]);

    $section->addText('Summary', ['name' => 'Calibri', 'bold' => true, 'color' => '006699', 'size' => 13], ['spaceBefore' => 60, 'spaceAfter' => 60]);

    $summaryTable = $section->addTable($tableStyle);
    $summaryTable->addRow();
    $summaryTable->addCell(3000, $headerRowStyle)->addText('Summary Metric', $tableHeaderFont, ['alignment' => 'center']);
    $summaryTable->addCell(3500, $headerRowStyle)->addText('Value', $tableHeaderFont, ['alignment' => 'center']);
    $summaryTable->addCell(3500, $headerRowStyle)->addText('Details', $tableHeaderFont, ['alignment' => 'center']);

    $summaryRows = [
        ['Monthly Total', number_format((int)$monthForecast['total']) . ' projected', 'Aggregate of all daily projections'],
        ['Forecast Days', (string)(int)$monthForecast['days'], 'Unique dates in this month'],
        ['Active Facilities', (string)count($monthForecast['facilities']), 'Facilities with projections this month'],
        ['Avg Daily Total', $monthForecast['days'] > 0 ? number_format(round($monthForecast['total'] / $monthForecast['days'])) : '0', 'Mean across forecast days'],
    ];

    foreach ($summaryRows as $i => $row) {
        $rowStyle = $i % 2 === 0 ? $whiteRowStyle : $altRowStyle;
        $summaryTable->addRow();
        $summaryTable->addCell(3000, $rowStyle)->addText($row[0], $tableCellFont);
        $summaryTable->addCell(3500, $rowStyle)->addText($row[1], $tableCellBoldFont, ['alignment' => 'center']);
        $summaryTable->addCell(3500, $rowStyle)->addText($row[2], $tableCellFont);
    }

    $section->addText('Facility Breakdown', ['name' => 'Calibri', 'bold' => true, 'color' => '006699', 'size' => 13], ['spaceBefore' => 120, 'spaceAfter' => 60]);

    $facilityTable = $section->addTable($tableStyle);
    $facilityTable->addRow();
    $facilityTable->addCell(2500, $headerRowStyle)->addText('Facility', $tableHeaderFont, ['alignment' => 'center']);
    $facilityTable->addCell(2000, $headerRowStyle)->addText('Total Projected', $tableHeaderFont, ['alignment' => 'center']);
    $facilityTable->addCell(2500, $headerRowStyle)->addText('Peak Day (Usage)', $tableHeaderFont, ['alignment' => 'center']);
    $facilityTable->addCell(1500, $headerRowStyle)->addText('Avg Daily', $tableHeaderFont, ['alignment' => 'center']);
    $facilityTable->addCell(1500, $headerRowStyle)->addText('Share %', $tableHeaderFont, ['alignment' => 'center']);

    foreach ($monthForecast['facilities'] as $i => $facilityForecast) {
        $peakDate = date('D, M j, Y', strtotime($facilityForecast['peak_date']));
        $avgDaily = $facilityForecast['days'] > 0 ? round($facilityForecast['total'] / $facilityForecast['days']) : 0;
        $sharePct = $monthForecast['total'] > 0 ? round(($facilityForecast['total'] / $monthForecast['total']) * 100, 1) : 0;
        $rowStyle = $i % 2 === 0 ? $whiteRowStyle : $altRowStyle;
        
        $facilityTable->addRow();
        $facilityTable->addCell(2500, $rowStyle)->addText($facilityForecast['name'], $tableCellFont);
        $facilityTable->addCell(2000, $rowStyle)->addText(number_format((int)$facilityForecast['total']), $tableCellBoldFont, ['alignment' => 'right']);
        $cell = $facilityTable->addCell(2500, $rowStyle);
        $cell->addText($peakDate . ' (' . (int)$facilityForecast['peak_usage'] . ')', $tableCellFont, ['alignment' => 'center']);
        $facilityTable->addCell(1500, $rowStyle)->addText(number_format($avgDaily), $tableCellFont, ['alignment' => 'right']);
        $facilityTable->addCell(1500, $rowStyle)->addText((string)$sharePct . '%', $tableCellFont, ['alignment' => 'center']);
    }

    $section->addText('Daily Projections', ['name' => 'Calibri', 'bold' => true, 'color' => '006699', 'size' => 13], ['spaceBefore' => 120, 'spaceAfter' => 60]);

    $dailyTable = $section->addTable($tableStyle);
    $dailyTable->addRow();
    $dailyTable->addCell(2000, $headerRowStyle)->addText('Facility', $tableHeaderFont, ['alignment' => 'center']);
    $dailyTable->addCell(1800, $headerRowStyle)->addText('Date', $tableHeaderFont, ['alignment' => 'center']);
    $dailyTable->addCell(1500, $headerRowStyle)->addText('Day', $tableHeaderFont, ['alignment' => 'center']);
    $dailyTable->addCell(1800, $headerRowStyle)->addText('Projected Usage', $tableHeaderFont, ['alignment' => 'center']);
    $dailyTable->addCell(1800, $headerRowStyle)->addText('Utilization Level', $tableHeaderFont, ['alignment' => 'center']);

    $rowCount = 0;
    foreach ($monthForecast['rows'] as $reportRow) {
        $usage = (int)$reportRow['predicted_usage'];
        $level = $usage === 0 ? 'None' : ($usage <= 2 ? 'Low' : ($usage <= 5 ? 'Medium' : 'High'));
        $levelColor = $usage === 0 ? '647387' : ($usage <= 2 ? '006699' : ($usage <= 5 ? '003366' : 'FD87A0'));
        $rowStyle = $rowCount % 2 === 0 ? $whiteRowStyle : $altRowStyle;
        
        $dailyTable->addRow();
        $dailyTable->addCell(2000, $rowStyle)->addText($reportRow['facility'], $tableCellFont);
        $dailyTable->addCell(1800, $rowStyle)->addText(date('M j, Y', strtotime($reportRow['date'])), $tableCellFont, ['alignment' => 'center']);
        $dailyTable->addCell(1500, $rowStyle)->addText($reportRow['day_name'], $tableCellFont, ['alignment' => 'center']);
        $dailyTable->addCell(1800, $rowStyle)->addText(number_format($usage), $tableCellBoldFont, ['alignment' => 'right']);
        $cell = $dailyTable->addCell(1800, $rowStyle);
        $cell->addText($level, ['name' => 'Calibri', 'size' => 9, 'color' => $levelColor, 'bold' => true], ['alignment' => 'center']);
        
        $rowCount++;
    }

    $monthNum++;
}

$section->addPageBreak();
$section->addText('Methodology & Notes', $headerFont, ['spaceBefore' => 120, 'spaceAfter' => 120]);

$methodologyText = [
    'This forecast is generated using the following methodology:',
    '',
    '\u2022 Historical data is collected from the most recent 30 usage-log dates per facility.',
    '\u2022 Average usage is calculated per weekday (Monday through Sunday) to capture weekly patterns.',
    '\u2022 A 5% growth adjustment factor is applied to account for anticipated trends.',
    '\u2022 Forecasts project 90 days forward from the current date (' . $startDate->format('F j, Y') . ').',
    '\u2022 Monthly totals aggregate daily projections by calendar month.',
    '\u2022 Peak usage days are identified per facility per month for capacity planning.',
    '',
    'Important Notes:',
    '\u2022 Projections are estimates based on historical patterns and may not reflect actual future usage.',
    '\u2022 External factors (holidays, events, maintenance) are not explicitly modeled.',
    '\u2022 This report should be used for planning purposes alongside operational judgment.',
    '\u2022 Regenerate monthly to incorporate latest reservation data.',
];

foreach ($methodologyText as $line) {
    if ($line === '') {
        $section->addText('', $bodyFont);
    } elseif (str_starts_with($line, '\u2022')) {
        $section->addListItem($line, 0, $bodyFont, ['spaceAfter' => 60]);
    } else {
        $section->addText($line, $bodyFont, ['spaceAfter' => 60]);
    }
}

$section->addText('', $smallFont, ['spaceBefore' => 240]);
$section->addText('\u2014 End of Report \u2014 ACLC Reservation System \u2014 ' . date('F Y'), $smallFont, ['alignment' => 'center']);

$filename = 'ACLC_Annual_Usage_Forecast_' . $reportYear . '_' . date('Y-m-d') . '.docx';

header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: max-age=0');

$objWriter = \PhpOffice\PhpWord\IOFactory::createWriter($phpWord, 'Word2007');
$objWriter->save('php://output');
exit;