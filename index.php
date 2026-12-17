<?php
declare(strict_types=1);
$dataFile = __DIR__ . '/covid.json';

//HELPER FUNCTIONS
function numberValue(mixed $value): float
{
    $value = preg_replace('/[\s,]+/', '', (string)($value ?? '0'));

    return is_numeric($value) ? (float)$value : 0.0;
}

function h(string $value): string
{
    return htmlspecialchars(
        $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function countFormat(float $value): string
{
    return number_format($value, 0, '.', ',');
}

function getField(array $record, string $field): mixed
{
    if (array_key_exists($field, $record)) {
        return $record[$field];
    }

    $normalise = static function (string $key): string {
        return strtolower(trim(
            preg_replace('/\s+/', ' ', $key)
        ));
    };

    $target = $normalise($field);

    foreach ($record as $key => $value) {
        if (is_string($key) && $normalise($key) === $target) {
            return $value;
        }
    }

    return 0;
}

//Validate a date in YYYY-MM-DD format
function isValidDate(string $date): bool
{
    $parsed = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $date
    );

    $errors = DateTimeImmutable::getLastErrors();

    return $parsed !== false
        && ($errors === false ||
            ($errors['warning_count'] === 0 &&
             $errors['error_count'] === 0))
        && $parsed->format('Y-m-d') === $date;
}

//LOAD JSON DATA
if (!is_file($dataFile)) {
    http_response_code(500);
    exit('Error: covid.json was not found.');
}

$rawData = file_get_contents($dataFile);

if ($rawData === false) {
    http_response_code(500);
    exit('Error: Unable to read covid.json.');
}

$source = json_decode($rawData, true);

if (!is_array($source) || json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(500);

    exit(
        'Invalid JSON data: ' .
        h(json_last_error_msg())
    );
}

//CLEAN AND PROCESS DATA
$rows = [];

foreach ($source as $item) {

    if (!is_array($item) || empty($item['Date'])) {
        continue;
    }

    try {
        $date = new DateTimeImmutable(
            (string)$item['Date']
        );
    } catch (Exception $e) {
        continue;
    }

    $rows[] = [
        'date' => $date->format('Y-m-d'),

        'confirmed' => numberValue(
            getField($item, 'Total Confirmed Cases')
        ),

        'deaths' => numberValue(
            getField($item, 'Total Deaths')
        ),

        'recovered' => numberValue(
            getField($item, 'Total Recovered')
        ),

        'active' => numberValue(
            getField($item, 'Active Cases')
        ),

        'dailyCases' => numberValue(
            getField($item, 'Daily Confirmed Cases')
        ),

        'dailyDeaths' => numberValue(
            getField($item, 'Daily deaths')
        ),
    ];
}

//SORT RECORDS CHRONOLOGICALLY
usort(
    $rows,
    static fn(array $a, array $b): int =>
        strcmp($a['date'], $b['date'])
);

if (empty($rows)) {
    http_response_code(500);
    exit('No valid dated records were found.');
}

//DETERMINE AVAILABLE DATE RANGE
$minDate = $rows[0]['date'];

$maxDate = $rows[count($rows) - 1]['date'];

$start = $_GET['start'] ?? $minDate;

$end = $_GET['end'] ?? $maxDate;

//VALIDATE DATE FILTERS
if (
    !is_string($start) ||
    !isValidDate($start) ||
    $start < $minDate ||
    $start > $maxDate
) {
    $start = $minDate;
}

if (
    !is_string($end) ||
    !isValidDate($end) ||
    $end < $minDate ||
    $end > $maxDate
) {
    $end = $maxDate;
}

//FILTER DATA
if ($start > $end) {
    [$start, $end] = [$end, $start];
}

$filtered = array_values(
    array_filter(
        $rows,
        static fn(array $row): bool =>
            $row['date'] >= $start &&
            $row['date'] <= $end
    )
);

if (empty($filtered)) {
    $filtered = $rows;
}

//CALCULATE SUMMARY STATISTICS
$latest = $filtered[count($filtered) - 1];

$totalConfirmed = $latest['confirmed'];

$totalDeaths = $latest['deaths'];

$totalRecovered = $latest['recovered'];

$totalActive = $latest['active'];

//RECOVERY RATE
$recoveryRate = $totalConfirmed > 0
    ? ($totalRecovered / $totalConfirmed) * 100
    : 0;

//CASE FATALITY RATE
$fatalityRate = $totalConfirmed > 0
    ? ($totalDeaths / $totalConfirmed) * 100
    : 0;

//EXPORT FILTERED DATA TO CSV
if (($_GET['export'] ?? '') === 'csv') {

    header('Content-Type: text/csv; charset=utf-8');

    header(
        'Content-Disposition: attachment; filename="covid_filtered_data.csv"'
    );

    $fp = fopen('php://output', 'w');

    fputcsv($fp, [
        'Date',
        'Total Confirmed Cases',
        'Total Deaths',
        'Total Recovered',
        'Active Cases',
        'Daily Confirmed Cases',
        'Daily Deaths'
    ]);

    foreach ($filtered as $row) {

        fputcsv($fp, [
            $row['date'],
            $row['confirmed'],
            $row['deaths'],
            $row['recovered'],
            $row['active'],
            $row['dailyCases'],
            $row['dailyDeaths']
        ]);
    }

    fclose($fp);

    exit;
}

//PREPARE DATA FOR CHART.JS
$chartData = [

    'dates' => array_column($filtered, 'date'),

    'confirmed' => array_column($filtered, 'confirmed'),

    'deaths' => array_column($filtered, 'deaths'),

    'recovered' => array_column($filtered, 'recovered'),

    'active' => array_column($filtered, 'active'),

    'dailyCases' => array_column($filtered, 'dailyCases'),

    'dailyDeaths' => array_column($filtered, 'dailyDeaths')

];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>COVID-19 Data Analytics Dashboard</title>

    <!-- Chart.js Library -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>

        /* GLOBAL STYLING */

        :root {
            --bg: #f3f5f9;
            --card: #ffffff;
            --ink: #182230;
            --muted: #667085;
            --line: #e5e9f0;
            --blue: #3157c8;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: var(--bg);
            color: var(--ink);
            font-family: Arial, sans-serif;
        }

        main {
            width: min(1200px, 94%);
            margin: 32px auto;
        }

        h1 {
            margin: 0 0 8px;
            font-size: clamp(25px, 4vw, 34px);
        }

        h2 {
            font-size: 17px;
            margin: 0 0 16px;
        }

        .sub {
            color: var(--muted);
        }

        /* CARDS */

        .panel,
        .metric {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 14px;
            padding: 18px;
            box-shadow: 0 3px 14px #1018280a;
        }

        /* DATE FILTERS */

        .filters {
            display: flex;
            gap: 14px;
            align-items: end;
            flex-wrap: wrap;
            margin: 22px 0;
        }

        .field {
            display: grid;
            gap: 6px;
        }

        label {
            font-size: 13px;
            color: var(--muted);
        }

        input,
        button,
        .export {
            padding: 10px 12px;
            border: 1px solid #ccd2dc;
            border-radius: 8px;
            font: inherit;
            min-height: 40px;
        }

        button,
        .export {
            background: var(--blue);
            color: white;
            border: 0;
            text-decoration: none;
            cursor: pointer;
        }

        .export {
            background: #344054;
            display: inline-flex;
            align-items: center;
        }

        /* SUMMARY CARDS */

        .metrics {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 14px;
            margin-bottom: 16px;
        }

        .metric .label {
            font-size: 13px;
            color: var(--muted);
        }

        .metric strong {
            display: block;
            font-size: clamp(22px, 3vw, 30px);
            margin: 9px 0;
        }

        .metric small {
            color: var(--muted);
        }

        /* CHARTS */

        .chart {
            height: 320px;
            position: relative;
        }

        .grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
            margin: 16px 0;
        }

        /* DATA TABLE */

        .table-wrap {
            overflow-x: auto;
        }

        table {
            border-collapse: collapse;
            width: 100%;
            font-size: 13px;
            white-space: nowrap;
        }

        th,
        td {
            padding: 11px;
            border-bottom: 1px solid var(--line);
            text-align: right;
        }

        th:first-child,
        td:first-child {
            text-align: left;
        }

        th {
            background: #f8fafc;
            color: var(--muted);
        }

        /* FOOTER NOTE */

        .note {
            font-size: 13px;
            line-height: 1.6;
            color: var(--muted);
            margin: 18px 0;
        }

        /* RESPONSIVE DESIGN */

        @media (max-width: 800px) {

            .metrics {
                grid-template-columns: repeat(2, 1fr);
            }

            .grid {
                grid-template-columns: 1fr;
            }

        }

        @media (max-width: 480px) {

            .filters {
                align-items: stretch;
                flex-direction: column;
            }

            .filters input,
            .filters button,
            .filters .export {
                width: 100%;
            }

        }

    </style>

</head>

<body>

<main>

    <!-- PAGE HEADER -->

    <header>

        <h1>COVID-19 Data Analytics Dashboard</h1>

        <div class="sub">
            Historical data visualisation using PHP and Chart.js
        </div>

    </header>

    <!-- DATE FILTER FORM -->

    <form class="filters" method="get">

        <div class="field">

            <label for="start">Start date</label>

            <input
                id="start"
                type="date"
                name="start"
                min="<?= h($minDate) ?>"
                max="<?= h($maxDate) ?>"
                value="<?= h($start) ?>"
            >

        </div>

        <div class="field">

            <label for="end">End date</label>

            <input
                id="end"
                type="date"
                name="end"
                min="<?= h($minDate) ?>"
                max="<?= h($maxDate) ?>"
                value="<?= h($end) ?>"
            >

        </div>

        <button type="submit">
            Apply filter
        </button>

        <a
            class="export"
            href="?start=<?= urlencode($start) ?>&end=<?= urlencode($end) ?>&export=csv"
        >
            Download CSV
        </a>

    </form>

    <!-- SUMMARY STATISTICS -->

    <section class="metrics">

        <div class="metric">

            <span class="label">Confirmed cases</span>

            <strong>
                <?= countFormat($totalConfirmed) ?>
            </strong>

            <small>
                As at <?= h($latest['date']) ?>
            </small>

        </div>

        <div class="metric">

            <span class="label">Deaths</span>

            <strong>
                <?= countFormat($totalDeaths) ?>
            </strong>

            <small>
                Cumulative total
            </small>

        </div>

        <div class="metric">

            <span class="label">Recovered</span>

            <strong>
                <?= countFormat($totalRecovered) ?>
            </strong>

            <small>
                Recovery rate:
                <?= number_format($recoveryRate, 2) ?>%
            </small>

        </div>

        <div class="metric">

            <span class="label">Active cases</span>

            <strong>
                <?= countFormat($totalActive) ?>
            </strong>

            <small>
                Case fatality rate:
                <?= number_format($fatalityRate, 2) ?>%
            </small>

        </div>

    </section>

    <!-- CUMULATIVE STATISTICS CHART -->

    <section class="panel">

        <h2>Cumulative COVID-19 Statistics</h2>

        <div class="chart">

            <canvas id="trend"></canvas>

        </div>

    </section>

    <!-- DAILY STATISTICS CHARTS -->

    <section class="grid">

        <div class="panel">

            <h2>Daily New Confirmed Cases</h2>

            <div class="chart">

                <canvas id="dailyCases"></canvas>

            </div>

        </div>

        <div class="panel">

            <h2>Daily Reported Deaths</h2>

            <div class="chart">

                <canvas id="dailyDeaths"></canvas>

            </div>

        </div>

    </section>

    <!-- DAILY DATA TABLE -->

    <section class="panel">

        <h2>Daily Records</h2>

        <div class="table-wrap">

            <table>

                <thead>

                    <tr>
                        <th>Date</th>
                        <th>Confirmed</th>
                        <th>Deaths</th>
                        <th>Recovered</th>
                        <th>Active</th>
                        <th>New cases</th>
                        <th>New deaths</th>
                    </tr>

                </thead>

                <tbody>

                    <?php foreach (array_reverse($filtered) as $row): ?>

                        <tr>

                            <td><?= h($row['date']) ?></td>

                            <td><?= countFormat($row['confirmed']) ?></td>

                            <td><?= countFormat($row['deaths']) ?></td>

                            <td><?= countFormat($row['recovered']) ?></td>

                            <td><?= countFormat($row['active']) ?></td>

                            <td><?= countFormat($row['dailyCases']) ?></td>

                            <td><?= countFormat($row['dailyDeaths']) ?></td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </section>

    <!-- FOOTER -->

    <p class="note">

        Dataset period:

        <?= h($minDate) ?> to <?= h($maxDate) ?>.

        Displaying <?= count($filtered) ?> records.

    </p>

</main>

<!-- CHART.JS CONFIGURATION -->

<script>

//RECEIVE DATA
const covidData = <?= json_encode(
    $chartData,
    JSON_HEX_TAG |
    JSON_HEX_APOS |
    JSON_HEX_AMP |
    JSON_HEX_QUOT
) ?>;

//COMMON CHART CONFIGURATION
const chartOptions = {

    responsive: true,

    maintainAspectRatio: false,

    interaction: {
        mode: 'index',
        intersect: false
    },

    plugins: {
        legend: {
            position: 'bottom'
        }
    },

    scales: {
        y: {
            beginAtZero: true
        }
    }

};

//CUMULATIVE COVID-19 LINE CHART
new Chart(document.getElementById('trend'), {

    type: 'line',

    data: {

        labels: covidData.dates,

        datasets: [

            {
                label: 'Confirmed',
                data: covidData.confirmed,
                borderColor: '#3157c8',
                tension: 0.2
            },

            {
                label: 'Recovered',
                data: covidData.recovered,
                borderColor: '#15966b',
                tension: 0.2
            },

            {
                label: 'Deaths',
                data: covidData.deaths,
                borderColor: '#d04444',
                tension: 0.2
            },

            {
                label: 'Active',
                data: covidData.active,
                borderColor: '#e09b27',
                tension: 0.2
            }

        ]

    },

    options: chartOptions

});

//DAILY CONFIRMED CASES BAR CHART
new Chart(document.getElementById('dailyCases'), {

    type: 'bar',

    data: {

        labels: covidData.dates,

        datasets: [

            {
                label: 'New cases',
                data: covidData.dailyCases,
                backgroundColor: '#5475d1'
            }

        ]

    },

    options: chartOptions

});

//DAILY DEATHS BAR CHART
new Chart(document.getElementById('dailyDeaths'), {

    type: 'bar',

    data: {

        labels: covidData.dates,

        datasets: [

            {
                label: 'New deaths',
                data: covidData.dailyDeaths,
                backgroundColor: '#d66a6a'
            }

        ]

    },

    options: chartOptions

});

</script>

</body>

</html>
