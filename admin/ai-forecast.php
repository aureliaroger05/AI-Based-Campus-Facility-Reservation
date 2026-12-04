<?php
$page_title = 'AI Usage Forecast - Admin';
$body_class = 'admin-forecast-page';

require '../auth.php';

if (!isLoggedIn()) {
    header('Location: ../login.php');
    exit;
}

if (!isAdmin()) {
    header('Location: ../login.php');
    exit;
}

require '../header.php';

$pdo = getDB();
require '../ai_forecast.php';

$forecasts = getAllForecasts();

$forecastFacilityCount = 0;
$forecastPointCount = 0;
$forecastWindow = 0;

// Count forecast facilities and forecast days
foreach ($forecasts as $fid => $fcast) {
    if (empty($fcast)) {
        continue;
    }

    $forecastFacilityCount++;
    $forecastPointCount += count($fcast);
    $forecastWindow = max($forecastWindow, count($fcast));
}

// Get facility names
$facilityNames = [];

foreach (getFacilities() as $facility) {
    $facilityNames[(int)$facility['id']] = (string)$facility['name'];
}

// Prepare monthly forecasts and report data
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

        if ($predictedUsage >= $monthlyForecasts[$monthKey]['facilities'][$facilityId]['peak_usage'] && $predictedUsage > 0) {
            $monthlyForecasts[$monthKey]['facilities'][$facilityId]['peak_usage'] = $predictedUsage;
            $monthlyForecasts[$monthKey]['facilities'][$facilityId]['peak_date'] = $dailyRow['date'];
        }

        $monthlyForecasts[$monthKey]['rows'][] = $dailyRow;
        $reportRows[] = $dailyRow;
    }
}

// Sort monthly forecasts
ksort($monthlyForecasts);

foreach ($monthlyForecasts as &$monthForecast) {
    $monthForecast['days'] = count($monthForecast['days']);

    uasort($monthForecast['facilities'], function ($left, $right) {
        return strcasecmp($left['name'], $right['name']);
    });

    usort($monthForecast['rows'], function ($left, $right) {
        $dateOrder = strcmp($left['date'], $right['date']);

        return $dateOrder !== 0
            ? $dateOrder
            : strcasecmp($left['facility'], $right['facility']);
    });
}

unset($monthForecast);

$reportJsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR;
?>

<nav class="navbar navbar-expand-lg navbar-dark bg-primary fixed-top">
    <div class="container">
        <img src="../images/aclc logo.png" alt="ACLC Logo" class="navbar-aclc-logo">

        <a class="navbar-brand fw-bold" href="index.php">
            <i class="bi bi-building me-2"></i>ACLC Reservation
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="navbarNav">
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="../index.php">
                    <i class="bi bi-house"></i> Home
                </a>

                <a class="nav-link" href="../profile.php">
                    <i class="bi bi-person"></i> Profile
                </a>

                <a class="nav-link" href="index.php">
                    <i class="bi bi-speedometer2"></i> Dashboard
                </a>

                <a class="nav-link active" href="ai-forecast.php">
                    <i class="bi bi-graph-up"></i> Forecast
                </a>

                <a class="nav-link" href="reservations.php">
                    <i class="bi bi-clipboard-check"></i> Reservations
                </a>

                <a class="nav-link" href="../logout.php" data-confirm="Are you sure you want to log out?">
                    <i class="bi bi-box-arrow-right"></i>
                    Logout (<?php echo htmlspecialchars($_SESSION['username']); ?>)
                </a>
            </div>
        </div>
    </div>
</nav>

<main class="py-4 admin-forecast-main">
    <div class="container admin-forecast-content">

        <section class="forecast-hero">
            <div class="forecast-hero-copy">
                <span class="forecast-eyebrow">
                    <i class="bi bi-stars me-2"></i>Operations intelligence
                </span>

                <h1>Usage forecast</h1>

                <p>
                    Plan ahead with a next-month facility demand outlook grouped by calendar month. Projections are based on your last 30 days of booking patterns, adjusted for day-of-week trends.
                </p>
            </div>

            <div class="forecast-hero-mark" aria-hidden="true">
                <i class="bi bi-graph-up-arrow"></i>
            </div>
        </section>

        <section class="forecast-explainer" aria-labelledby="forecast-explainer-title">
            <h3 id="forecast-explainer-title" class="forecast-explainer-heading">
                <i class="bi bi-info-circle me-2"></i>How to read this forecast
            </h3>

            <div class="forecast-explainer-grid">

                <article class="forecast-explainer-card">
                    <span class="forecast-explainer-icon">
                        <i class="bi bi-bar-chart"></i>
                    </span>

                    <div>
                        <h4>Projected usage</h4>
                        <p>
                            The number shows expected daily reservations based on your last
                            30 days of booking patterns, using median usage and day-of-week
                            trends for a realistic estimate.
                        </p>
                    </div>
                </article>

                <article class="forecast-explainer-card">
                    <span class="forecast-explainer-icon">
                        <i class="bi bi-calendar-week"></i>
                    </span>

                    <div>
                        <h4>Weekly patterns matter</h4>
                        <p>
                            Mondays may differ from Fridays. The model learns each facility's
                            weekly rhythm and projects it forward.
                        </p>
                    </div>
                </article>

                <article class="forecast-explainer-card">
                    <span class="forecast-explainer-icon">
                        <i class="bi bi-graph-up"></i>
                    </span>

                    <div>
                        <h4>Conservative projection</h4>
                        <p>
                            Projections use your median usage and weekday patterns,
                            capped to avoid inflated spikes. No artificial growth is applied.
                            Treat forecasts as planning guides, not guarantees.
                        </p>
                    </div>
                </article>

                <article class="forecast-explainer-card">
                    <span class="forecast-explainer-icon">
                        <i class="bi bi-clock-history"></i>
                    </span>

                    <div>
                        <h4>Minimum data required</h4>
                        <p>
                            Facilities need at least <strong>7 days of reservation history</strong>
                            within the last 30 days to generate a forecast. With fewer data
                            points, projections would be unreliable. More history = better predictions.
                        </p>
                    </div>
                </article>

            </div>
        </section>

        <section class="forecast-summary" aria-label="Forecast summary">

            <article class="forecast-summary-card">
                <span class="forecast-summary-icon forecast-summary-blue">
                    <i class="bi bi-buildings"></i>
                </span>

                <div>
                    <span class="forecast-summary-label">Facilities with forecasts</span>
                    <strong><?php echo $forecastFacilityCount; ?></strong>
                </div>
            </article>

            <article class="forecast-summary-card">
                <span class="forecast-summary-icon forecast-summary-violet">
                    <i class="bi bi-calendar3"></i>
                </span>

                <div>
                    <span class="forecast-summary-label">Forecast horizon</span>
                    <strong>
                        <?php echo $forecastWindow > 0 ? $forecastWindow . ' days' : '&mdash;'; ?>
                    </strong>
                </div>
            </article>

            <article class="forecast-summary-card">
                <span class="forecast-summary-icon forecast-summary-green">
                    <i class="bi bi-graph-up"></i>
                </span>

                <div>
                    <span class="forecast-summary-label">Total projected bookings</span>
                    <strong>
                        <?php echo array_sum(array_column($monthlyForecasts, 'total')); ?>
                    </strong>
                </div>
            </article>

        </section>

        <?php if (!empty($monthlyForecasts)): ?>

            <section class="forecast-monthly-section" aria-labelledby="forecast-monthly-title">

                <div class="forecast-monthly-heading">
                    <div>
                        <span class="forecast-section-kicker">Monthly outlook</span>

                        <h2 id="forecast-monthly-title">Demand by month</h2>

                        <p>
                            See which months will be busiest and plan staffing or maintenance accordingly.
                        </p>
                    </div>

                    <button
                        type="button"
                        class="btn btn-primary"
                        id="generateForecastReport"
                    >
                        <i class="bi bi-file-earmark-bar-graph me-2" aria-hidden="true"></i>
                        Generate detailed report
                    </button>
                </div>

                <div class="forecast-month-grid">

                    <?php $monthCount = 0; foreach ($monthlyForecasts as $monthForecast): if ($monthCount >= 3) break; $monthCount++; ?>

                        <article class="forecast-month-card">

                            <div class="forecast-month-card-heading">
                                <div>
                                    <span class="forecast-card-kicker">Forecast month</span>

                                    <h3>
                                        <?php echo htmlspecialchars($monthForecast['label'], ENT_QUOTES, 'UTF-8'); ?>
                                    </h3>
                                </div>

                                <span class="forecast-month-total">
                                    <?php echo (int)$monthForecast['total']; ?>
                                    <small> projected bookings</small>
                                </span>
                            </div>

                            <p class="forecast-month-meta">
                                <?php echo (int)$monthForecast['days']; ?> forecast days ·
                                <?php echo count($monthForecast['facilities']); ?> active facilities
                            </p>

                            <ul class="forecast-month-facilities">

                                <?php foreach ($monthForecast['facilities'] as $facilityForecast): ?>

                                    <li>
                                        <span>
                                            <strong>
                                                <?php echo htmlspecialchars($facilityForecast['name'], ENT_QUOTES, 'UTF-8'); ?>
                                            </strong>

                                            <small>
                                                Busiest:
                                                <?php echo htmlspecialchars(date('M j', strtotime($facilityForecast['peak_date'])), ENT_QUOTES, 'UTF-8'); ?>
                                                 (<?php echo max(0, (int)$facilityForecast['peak_usage']); ?> projected)
                                            </small>
                                        </span>

                                        <b><?php echo (int)$facilityForecast['total']; ?></b>
                                    </li>

                                <?php endforeach; ?>

                            </ul>

                            <div class="forecast-month-insight">
                                <i class="bi bi-lightbulb"></i>

                                <span>
                                    Peak demand:

                                    <strong>
                                        <?php
                                        $peakUsage = 0;
                                        $peakFac = null;

                                        if (!empty($monthForecast['facilities'])) {
                                            $peakUsages = array_column(
                                                $monthForecast['facilities'],
                                                'peak_usage'
                                            );

                                            if (!empty($peakUsages)) {
                                                $peakUsage = (int)max($peakUsages);
                                            }

                                            $peakFac = array_reduce(
                                                $monthForecast['facilities'],
                                                function ($a, $b) {
                                                    $aUsage = $a['peak_usage'] ?? 0;
                                                    $bUsage = $b['peak_usage'] ?? 0;

                                                    return $bUsage >= $aUsage ? $b : $a;
                                                }
                                            );
                                        }

                                        echo $peakUsage;
                                        ?>
                                    </strong>

                                    on

                                    <strong>
                                        <?php
                                        if ($peakFac) {
                                            echo htmlspecialchars(
                                                date('M j', strtotime($peakFac['peak_date'])),
                                                ENT_QUOTES,
                                                'UTF-8'
                                            );
                                        } else {
                                            echo '—';
                                        }
                                        ?>
                                    </strong>

                                    (<?php
                                    echo $peakFac
                                        ? htmlspecialchars($peakFac['name'], ENT_QUOTES, 'UTF-8')
                                        : '—';
                                    ?>)
                                </span>
                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>
            </section>

        <?php endif; ?>

        <div class="forecast-section-heading">
            <div>
                <span class="forecast-section-kicker">Facility insights</span>
                <h2>Upcoming demand per facility</h2>
            </div>

            <?php if ($forecastFacilityCount > 0): ?>
                <span class="forecast-live-indicator">
                    <span></span>Forecast ready
                </span>
            <?php endif; ?>
        </div>

        <?php if ($forecastFacilityCount === 0): ?>

            <section class="forecast-empty-state">
                <span class="forecast-empty-icon">
                    <i class="bi bi-bar-chart-line"></i>
                </span>

                <h3>No forecasts to show yet</h3>

                <p>
                    Once reservation activity is available, facility projections will appear here.
                </p>

                <a class="btn btn-primary" href="reservations.php">
                    <i class="bi bi-calendar2-check me-2"></i>
                    View reservations
                </a>
            </section>

        <?php else: ?>

            <div class="row g-4 forecast-grid">

                <?php foreach ($forecasts as $fid => $fcast): ?>

                    <?php if (!empty($fcast)): ?>

                        <?php
                        $forecastLabels = array_column($fcast, 'date');
                        $forecastValues = array_column($fcast, 'predicted_usage');

                        $jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR;

                        $forecastLabelsJson = json_encode($forecastLabels, $jsonFlags);
                        $forecastValuesJson = json_encode($forecastValues, $jsonFlags);

                        $avgUsage = array_sum($forecastValues) / count($forecastValues);
                        $maxUsage = max($forecastValues);
                        $maxDate = $forecastLabels[array_search($maxUsage, $forecastValues)];
                        $totalProjected = array_sum($forecastValues);
                        ?>

                        <div class="col-12 col-lg-6">

                            <section class="card forecast-card">

                                <div class="card-header forecast-card-heading">

                                    <div>
                                        <span class="forecast-facility-icon">
                                            <i class="bi bi-building"></i>
                                        </span>

                                        <div>
                                            <span class="forecast-card-kicker">Facility</span>

                                            <h3 class="mb-0">
                                                <?php
                                                echo htmlspecialchars(
                                                    $facilityNames[(int)$fid] ?? 'Facility #' . (int)$fid,
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                );
                                                ?>
                                            </h3>
                                        </div>
                                    </div>

                                    <span class="forecast-range-badge">
                                        <i class="bi bi-calendar3 me-1"></i>
                                        <?php echo count($fcast); ?> days
                                    </span>

                                </div>

                                <div class="card-body">

                                    <div class="forecast-kpis">

                                        <div class="forecast-kpi">
                                            <span class="forecast-kpi-value">
                                                <?php echo (int)$totalProjected; ?>
                                            </span>

                                            <span class="forecast-kpi-label">
                                                Total projected bookings
                                            </span>
                                        </div>

                                        <div class="forecast-kpi">
                                            <span class="forecast-kpi-value">
                                                <?php echo number_format($avgUsage, 1); ?>
                                            </span>

                                            <span class="forecast-kpi-label">
                                                Daily average
                                            </span>
                                        </div>

                                        <div class="forecast-kpi">
                                            <span class="forecast-kpi-value">
                                                <?php echo (int)$maxUsage; ?>
                                            </span>

                                            <span class="forecast-kpi-label">
                                                Peak day (<?php echo date('M j', strtotime($maxDate)); ?>)
                                            </span>
                                        </div>

                                    </div>

                                    <div class="forecast-chart-label">
                                        <span>Projected daily usage</span>
                                        <span>
                                            <i class="bi bi-arrow-up-right"></i> Trend line
                                        </span>
                                    </div>

                                    <div class="forecast-chart-wrap">
                                        <canvas id="adminForecast<?php echo (int)$fid; ?>"></canvas>
                                    </div>

                                    <div class="forecast-insight">
                                        <i class="bi bi-lightbulb"></i>

                                        <span>
                                            <?php if ($maxUsage > $avgUsage * 1.5): ?>

                                                Expect a spike around
                                                <strong><?php echo date('M j', strtotime($maxDate)); ?></strong>
                                                (<?php echo (int)$maxUsage; ?> bookings vs
                                                <?php echo number_format($avgUsage, 1); ?> avg).
                                                Consider extra staffing.

                                            <?php else: ?>

                                                Demand is relatively steady.
                                                Average
                                                <strong><?php echo number_format($avgUsage, 1); ?></strong>
                                                bookings/day.

                                            <?php endif; ?>
                                        </span>
                                    </div>

                                    <div class="forecast-table-wrap mt-3">
                                        <table class="table table-sm forecast-daily-table">
                                            <thead>
                                                <tr>
                                                    <th>Date</th>
                                                    <th>Day</th>
                                                    <th>Projected Usage</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($fcast as $point): ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars(date('M j, Y', strtotime($point['date'])), ENT_QUOTES, 'UTF-8'); ?></td>
                                                    <td><?php echo htmlspecialchars(date('l', strtotime($point['date'])), ENT_QUOTES, 'UTF-8'); ?></td>
                                                    <td><?php echo (int)max(0, $point['predicted_usage']); ?></td>
                                                </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>

                                </div>
                            </section>
                        </div>

                        <script>
                            (function () {
                                const el = document.getElementById(
                                    'adminForecast<?php echo (int)$fid; ?>'
                                );

                                if (!el) return;

                                const isDarkTheme =
                                    document.documentElement.dataset.adminTheme === 'dark';

                                const chartTickColor = isDarkTheme ? '#c1ccda' : '#687b90';

                                const chartGridColor = isDarkTheme
                                    ? 'rgba(170,184,204,0.2)'
                                    : 'rgba(100,116,139,0.1)';

                                new Chart(el, {
                                    type: 'line',

                                    data: {
                                        labels: <?php echo $forecastLabelsJson; ?>,

                                        datasets: [{
                                            label: 'Forecasted usage',
                                            data: <?php echo $forecastValuesJson; ?>,
                                            borderColor: '#1769aa',
                                            backgroundColor: 'rgba(23,105,170,0.12)',
                                            pointBackgroundColor: '#1769aa',
                                            pointBorderColor: '#1769aa',
                                            pointBorderWidth: 3,
                                            pointRadius: 0,
                                            pointHoverRadius: 6,
                                            borderWidth: 2.5,
                                            fill: true,
                                            tension: 0.45,
                                            cubicInterpolationMode: 'monotone'
                                        }]
                                    },

                                    options: {
                                        responsive: true,
                                        maintainAspectRatio: false,

                                        interaction: {
                                            mode: 'index',
                                            intersect: false
                                        },

                                        scales: {
                                            y: {
                                                beginAtZero: true,
                                                border: {
                                                    display: false
                                                },
                                                grid: {
                                                    color: chartGridColor
                                                },
                                                ticks: {
                                                    precision: 0,
                                                    padding: 10,
                                                    color: chartTickColor
                                                },
                                                title: {
                                                    display: true,
                                                    text: 'Projected bookings',
                                                    color: chartTickColor,
                                                    font: {
                                                        size: 11,
                                                        weight: '500'
                                                    }
                                                }
                                            },

                                            x: {
                                                border: {
                                                    display: false
                                                },
                                                grid: {
                                                    display: false
                                                },
                                                ticks: {
                                                    maxRotation: 0,
                                                    autoSkip: true,
                                                    maxTicksLimit: 7,

                                                    callback: function (value) {
                                                        const label = this.getLabelForValue(value);
                                                        const d = new Date(label + 'T00:00:00');

                                                        return isNaN(d)
                                                            ? label
                                                            : d.toLocaleDateString(undefined, {
                                                                month: 'short',
                                                                day: 'numeric'
                                                            });
                                                    },

                                                    color: chartTickColor
                                                }
                                            }
                                        },

                                        plugins: {
                                            legend: {
                                                display: false
                                            },

                                            tooltip: {
                                                backgroundColor: isDarkTheme
                                                    ? '#25334a'
                                                    : '#172b4d',

                                                titleColor: isDarkTheme
                                                    ? '#f4f7fc'
                                                    : '#fff',

                                                bodyColor: isDarkTheme
                                                    ? '#e5eaf2'
                                                    : '#fff',

                                                titleFont: {
                                                    weight: '600'
                                                },

                                                padding: 12,
                                                displayColors: false,

                                                callbacks: {
                                                    label: function (context) {
                                                        return ' ' + context.parsed.y +
                                                            ' projected bookings';
                                                    }
                                                }
                                            }
                                        }
                                    }
                                });
                            })();
                        </script>

                    <?php endif; ?>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

        <script>
            (function () {
                const generateButton = document.getElementById('generateForecastReport');

                if (!generateButton) {
                    return;
                }

                generateButton.addEventListener('click', function () {
                    generateButton.disabled = true;

                    generateButton.innerHTML =
                        '<i class="bi bi-hourglass-split me-2" aria-hidden="true"></i>Generating report...';

                    const link = document.createElement('a');

                    link.href = 'generate_forecast_report.php';

                    const today = new Date().toISOString().split('T')[0];
                    const year = new Date().getFullYear();

                    link.download =
                        'ACLC_Annual_Usage_Forecast_' + year + '_' + today + '.rtf';

                    document.body.appendChild(link);
                    link.click();
                    document.body.removeChild(link);

                    setTimeout(function () {
                        generateButton.disabled = false;

                        generateButton.innerHTML =
                            '<i class="bi bi-file-earmark-bar-graph me-2" aria-hidden="true"></i>Generate detailed report';
                    }, 2000);
                });
            })();
        </script>

    </div>
</main>

<?php require '../footer.php'; ?>
