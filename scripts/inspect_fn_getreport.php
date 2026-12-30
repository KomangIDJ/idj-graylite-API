<?php
$envFile = __DIR__ . '/../.env';
$lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
$env = [];
foreach ($lines as $line) {
    if (str_starts_with(trim($line), '#')) continue;
    $parts = explode('=', $line, 2);
    if (count($parts) === 2) {
        $env[trim($parts[0])] = trim($parts[1]);
    }
}

$dsn = "sqlsrv:Server=" . $env["DB_HOST"] . ";Database=" . $env["DB_NAME"];
$pdo = new PDO($dsn, $env["DB_USER"], $env["DB_PASSWORD"]);

$stmt = $pdo->query("SELECT TOP 1 * FROM sales.[fn_getreport] ('2026-01-01', '2026-01-31')");
$columns = [];
for ($i = 0; $i < $stmt->columnCount(); $i++) {
    $meta = $stmt->getColumnMeta($i);
    $columns[] = $meta["name"];
}

echo "Columns:\n";
print_r($columns);
