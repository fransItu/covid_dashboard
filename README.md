# COVID-19 Data Analytics Dashboard — PHP

## Run with XAMPP
1. Extract/copy this folder into `C:\xampp\htdocs\`.
2. Start Apache in the XAMPP Control Panel.
3. Open `http://localhost/covid_php_dashboard/`.

Or use PHP's development server from this folder:
`php -S localhost:8000`, then visit `http://localhost:8000`.

## Files
- `index.php`: loads, cleans, sorts and filters the JSON data; calculates rates; displays the table; and supplies chart data to Chart.js.
- `covid.json`: original supplied dataset.
- `README.md`: this explanation.

## How the code works
1. `file_get_contents()` reads the JSON file. `json_decode(..., true)` converts it to PHP associative arrays.
2. `numberValue()` removes spaces and commas from numeric strings such as `1 139`, then converts them to numbers. It also accommodates the source key `Daily  deaths` (two spaces).
3. `DateTimeImmutable` validates and parses dates. Invalid date records are skipped, and `usort()` sorts the records chronologically.
4. The `start` and `end` URL parameters filter the records to the selected date range.
5. The last record in the selected range supplies the summary totals. Recovery rate is `(recovered / confirmed) * 100`; case fatality rate is `(deaths / confirmed) * 100`. A zero-confirmed-case check prevents division by zero.
6. `json_encode()` safely passes the processed arrays from PHP to JavaScript.
7. Chart.js draws a line chart for cumulative confirmed, recovered, deaths and active cases, plus bar charts for daily new cases and daily deaths.
8. The HTML table displays the filtered records. The CSV export uses PHP's built-in `fputcsv()` function.

## External libraries and requirements
- PHP 8.0 or newer, with the JSON extension enabled (normally enabled by default).
- Chart.js is the only external library. It is loaded from jsDelivr CDN in the browser and renders interactive, responsive charts.
- No Composer packages, database, or Excel are required. Internet access is needed in the browser to load Chart.js from the CDN.
- `DateTimeImmutable`, `json_decode`, `json_encode`, `usort`, and `fputcsv` are built into PHP.

## Data note
The supplied JSON does not explicitly identify a country, so the dashboard does not assign one. The rates are descriptive ratios based on cumulative counts, not individual risk estimates.
