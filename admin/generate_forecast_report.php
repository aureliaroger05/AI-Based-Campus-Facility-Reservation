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
        $annualFacilityTotals[$facilityId] = ['name' => $facilityName, 'total' => 0, 'peak_usage' => 0, 'peak_date' => ''];
    }
    foreach ($facilityForecast as $point) {
        $forecastDate = new DateTimeImmutable($point['date']);
        $monthKey = $forecastDate->format('Y-m');
        $predictedUsage = max(0, (int)$point['predicted_usage']);
        $dailyRow = ['month' => $forecastDate->format('F Y'), 'facility' => $facilityName, 'date' => $forecastDate->format('Y-m-d'), 'day_name' => $forecastDate->format('l'), 'predicted_usage' => $predictedUsage];
        if (!isset($monthlyForecasts[$monthKey])) {
            $monthlyForecasts[$monthKey] = ['label' => $forecastDate->format('F Y'), 'total' => 0, 'days' => [], 'facilities' => [], 'rows' => []];
        }
        if (!isset($monthlyForecasts[$monthKey]['facilities'][$facilityId])) {
            $monthlyForecasts[$monthKey]['facilities'][$facilityId] = ['name' => $facilityName, 'total' => 0, 'days' => 0, 'peak_date' => $dailyRow['date'], 'peak_usage' => -1];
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
$startDate = new DateTimeImmutable('today');
$reportYear = (int)$startDate->format('Y');
$monthNum = 1;

ob_end_clean();
header('Content-Type: text/html; charset=UTF-8');
header('Content-Disposition: attachment; filename="ACLC_Usage_Forecast_Report_' . date('Y-m-d') . '.html"');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>ACLC Usage Forecast Report</title>
<style>
  body { font-family: 'Segoe UI', Arial, sans-serif; margin: 2rem; color: #1d273b; }
  h1 { color: #123b66; }
  h2 { color: #1769aa; margin-top: 1.5rem; border-bottom: 2px solid #1769aa; padding-bottom: .3rem; }
  h3 { color: #294766; }
  table { width: 100%; border-collapse: collapse; margin: 1rem 0; }
  th, td { border: 1px solid #999; padding: .5rem .7rem; text-align: left; }
  th { background: #eaf3fc; color: #123b66; }
  tr:nth-child(even) { background: #f7fafd; }
  .text-center { text-align: center; }
  .text-right { text-align: right; }
  ul { padding-left: 1.4rem; }
  @media print {
    body { margin: 1rem; }
    .no-print { display: none; }
  }
</style>
</head>
<body>
<div class="no-print" style="margin-bottom:1rem;">
  <button onclick="window.print()" style="padding:.5rem 1rem; background:#1769aa; color:#fff; border:none; border-radius:.4rem; cursor:pointer;">Print / Save as PDF</button>
</div>
<h1>ACLC Campus Facility Reservation System</h1>
<h2>Usage Forecast Report</h2>
<p><strong>Generated:</strong> <?php echo date('F j, Y g:i A'); ?> &nbsp;|&nbsp; <strong>Forecast horizon:</strong> 90 days (from <?php echo $startDate->format('F j, Y'); ?>)</p>

<h3>Executive Summary</h3>
<ul>
  <li><strong>Total projected bookings:</strong> <?php echo number_format($annualTotal); ?></li>
  <li><strong>Facilities with forecasts:</strong> <?php echo count($annualFacilityTotals); ?></li>
  <li><strong>Months covered:</strong> <?php echo count($monthlyForecasts); ?></li>
</ul>

<h3>Annual Facility Ranking</h3>
<table>
  <thead><tr><th>Rank</th><th>Facility</th><th>Total Projected</th><th>Peak Day</th><th>Peak Usage</th></tr></thead>
  <tbody>
  <?php
  $ranked = $annualFacilityTotals;
  uasort($ranked, function ($a, $b) { return $b['total'] <=> $a['total']; });
  $rank = 1;
  foreach ($ranked as $f): ?>
    <tr>
      <td class="text-center"><?php echo $rank++; ?></td>
      <td><?php echo htmlspecialchars($f['name'], ENT_QUOTES, 'UTF-8'); ?></td>
      <td class="text-right"><?php echo number_format($f['total']); ?></td>
      <td><?php echo $f['peak_date'] ? date('M j, Y', strtotime($f['peak_date'])) : '&mdash;'; ?></td>
      <td class="text-right"><?php echo number_format($f['peak_usage']); ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>

<?php foreach ($monthlyForecasts as $monthKey => $monthForecast): ?>
<h3><?php echo htmlspecialchars($monthForecast['label'], ENT_QUOTES, 'UTF-8'); ?> &mdash; <?php echo number_format($monthForecast['total']); ?> projected bookings</h3>
<table>
  <thead><tr><th>Facility</th><th>Date</th><th>Day</th><th>Projected Usage</th><th>Utilization Level</th></tr></thead>
  <tbody>
  <?php foreach ($monthForecast['rows'] as $row): ?>
    <?php $usage = (int)$row['predicted_usage']; $level = $usage === 0 ? 'None' : ($usage <= 2 ? 'Low' : ($usage <= 5 ? 'Medium' : 'High')); ?>
    <tr>
      <td><?php echo htmlspecialchars($row['facility'], ENT_QUOTES, 'UTF-8'); ?></td>
      <td><?php echo date('M j, Y', strtotime($row['date'])); ?></td>
      <td><?php echo htmlspecialchars($row['day_name'], ENT_QUOTES, 'UTF-8'); ?></td>
      <td class="text-right"><?php echo number_format($usage); ?></td>
      <td><?php echo $level; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endforeach; ?>

<h3>Methodology &amp; Notes</h3>
<ul>
  <li>Historical data is collected from the most recent 30 usage-log dates per facility.</li>
  <li>Average usage is calculated per weekday (Monday through Sunday) to capture weekly patterns.</li>
  <li>A 5% growth adjustment factor is applied to account for anticipated trends.</li>
  <li>Forecasts project 90 days forward from the current date (<?php echo $startDate->format('F j, Y'); ?>).</li>
  <li>Monthly totals aggregate daily projections by calendar month.</li>
  <li>Peak usage days are identified per facility per month for capacity planning.</li>
</ul>
<p><strong>Important Notes:</strong></p>
<ul>
  <li>Projections are estimates based on historical patterns and may not reflect actual future usage.</li>
  <li>External factors (holidays, events, maintenance) are not explicitly modeled.</li>
  <li>This report should be used for planning purposes alongside operational judgment.</li>
  <li>Regenerate monthly to incorporate latest reservation data.</li>
</ul>
<p style="text-align:center; color:#687b90; font-size:.85rem; margin-top:2rem; border-top:1px solid #ccc; padding-top:1rem;">End of Report &mdash; ACLC Reservation System &mdash; <?php echo date('F Y'); ?></p>
<script>window.onload = function(){ window.print(); };</script>
</body>
</html>
<?php exit;