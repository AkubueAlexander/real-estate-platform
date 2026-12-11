<?php

declare(strict_types=1);

/**
 * Nigeria Geographic Database Seeder
 *
 * Seeds:
 *   - 37 state/FCT records
 *   - 774 LGAs
 *   - Area/Ward records supplied by the referenced Nigerian geographic dataset
 *
 * IMPORTANT:
 * 1. Edit the database credentials below.
 * 2. The server must have PDO MySQL and cURL enabled.
 * 3. The seeder downloads the authoritative-source JSON at runtime, removes
 *    latitude/longitude, and stores only State -> LGA -> Area/Ward.
 *
 * Source dataset:
 * https://github.com/temikeezy/nigeria-geojson-data
 */

ini_set('display_errors', '1');
error_reporting(E_ALL);
set_time_limit(0);
ini_set('memory_limit', '512M');
ini_set('max_execution_time', '0');

/* =========================
 * DATABASE CONFIGURATION
 * ========================= */
$dbHost = 'localhost';
$dbName = 'xchange';
$dbUser = 'root';
$dbPass = '';
$dbCharset = 'utf8mb4';

/* =========================
 * DATA SOURCE
 * ========================= */
$dataUrl = 'https://raw.githubusercontent.com/temikeezy/nigeria-geojson-data/main/data/lgas-with-wards.json';

/* =========================
 * SEEDER SETTINGS
 * ========================= */
$batchSize = 500;

/* =========================
 * HELPERS
 * ========================= */
function progress(string $message): void
{
    echo $message . PHP_EOL;
    if (function_exists('ob_flush')) {
        @ob_flush();
    }
    flush();
}

function slugify(string $value): string
{
    $value = trim($value);

    // Normalize common typographic punctuation.
    $value = str_replace(
        ["’", "‘", "“", "”", "&", "/", "\\", "_"],
        ["'", "'", '"', '"', " and ", "-", "-", "-"],
        $value
    );

    // Transliterate where possible.
    if (function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if ($converted !== false) {
            $value = $converted;
        }
    }

    $value = strtolower($value);
    $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
    $value = trim($value, '-');

    return $value !== '' ? $value : 'unknown';
}

function fetchJson(string $url): array
{
    $ch = curl_init($url);

    if ($ch === false) {
        throw new RuntimeException('Unable to initialize cURL.');
    }

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => 20,
        CURLOPT_TIMEOUT        => 120,
        CURLOPT_HTTPHEADER     => [
            'Accept: application/json',
            'User-Agent: Nigeria-Geography-PHP-Seeder/1.0'
        ],
        // Disable SSL verification for localhost/HTTP
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
    ]);

    $body = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($body === false || $curlError !== '') {
        throw new RuntimeException('Could not download geographic dataset: ' . $curlError);
    }

    if ($httpCode < 200 || $httpCode >= 300) {
        throw new RuntimeException('Geographic dataset returned HTTP ' . $httpCode . '.');
    }

    $data = json_decode($body, true);

    if (!is_array($data)) {
        throw new RuntimeException('Downloaded geographic dataset is not valid JSON.');
    }

    return $data;
}

/**
 * Normalize state names (e.g. FCT / Abuja).
 */
function normalizeStateName(string $name): string
{
    $key = strtolower(trim(preg_replace('/\s+/', ' ', $name) ?? $name));

    $aliases = [
        'fct' => 'Federal Capital Territory',
        'federal capital territory (fct)' => 'Federal Capital Territory',
        'federal capital territory' => 'Federal Capital Territory',
        'abuja' => 'Federal Capital Territory',
    ];

    return $aliases[$key] ?? trim($name);
}

/**
 * Insert rows in batches using prepared multi-row statements.
 */
function batchInsert(
    PDO $pdo,
    string $table,
    array $columns,
    array $rows,
    int $batchSize = 500
): int {
    if ($rows === []) {
        return 0;
    }

    $total = 0;
    $columnSql = '`' . implode('`,`', $columns) . '`';

    foreach (array_chunk($rows, $batchSize) as $batch) {
        $rowPlaceholders = [];
        $params = [];

        foreach ($batch as $row) {
            $placeholders = [];

            foreach ($row as $value) {
                $placeholders[] = '?';
                $params[] = $value;
            }

            $rowPlaceholders[] = '(' . implode(',', $placeholders) . ')';
        }

        $sql = "INSERT INTO `{$table}` ({$columnSql}) VALUES "
            . implode(',', $rowPlaceholders);

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $total += count($batch);
    }

    return $total;
}

/* =========================
 * MAIN EXECUTION
 * ========================= */
try {
    progress('Downloading Nigeria geographic dataset...');

    $geo = fetchJson($dataUrl);

    if (count($geo) !== 37) {
        throw new RuntimeException(
            'Validation failed: expected 37 states/FCT, received ' . count($geo) . '.'
        );
    }

    $stateNames = [];
    $lgaCount = 0;
    $areaCount = 0;

    foreach ($geo as $rawStateName => $lgas) {
        if (!is_array($lgas)) {
            throw new RuntimeException(
                "Invalid LGA structure for state: {$rawStateName}"
            );
        }

        $stateName = normalizeStateName((string)$rawStateName);
        $stateNames[] = $stateName;
        $lgaCount += count($lgas);

        foreach ($lgas as $lgaName => $areas) {
            if (!is_array($areas)) {
                throw new RuntimeException(
                    "Invalid area structure for LGA: {$lgaName}"
                );
            }

            $areaCount += count($areas);
        }
    }

    if ($lgaCount !== 774) {
        throw new RuntimeException(
            'Validation failed: expected exactly 774 LGAs, received ' . $lgaCount . '.'
        );
    }

    if (!in_array('Federal Capital Territory', $stateNames, true)) {
        throw new RuntimeException(
            'Validation failed: Federal Capital Territory was not found in the source dataset.'
        );
    }

    progress("Validated " . count($geo) . " states/FCT and {$lgaCount} LGAs.");
    progress("Area/Ward records available from source: {$areaCount}");

    /* =========================
     * CONNECT TO MYSQL
     * ========================= */
    $dsn = "mysql:host={$dbHost};dbname={$dbName};charset={$dbCharset}";

    $pdo = new PDO($dsn, $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    // Disable foreign key checks prior to schema alterations
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

    progress('Dropping existing tables...');
    $pdo->exec('DROP TABLE IF EXISTS `areas`');
    $pdo->exec('DROP TABLE IF EXISTS `lgas`');
    $pdo->exec('DROP TABLE IF EXISTS `states`');

    progress('Creating states table...');
    $pdo->exec("
        CREATE TABLE `states` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `name` VARCHAR(100) NOT NULL,
            `slug` VARCHAR(100) NOT NULL UNIQUE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    progress('Creating lgas table...');
    $pdo->exec("
        CREATE TABLE `lgas` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `state_id` INT UNSIGNED NOT NULL,
            `name` VARCHAR(100) NOT NULL,
            `slug` VARCHAR(100) NOT NULL,
            INDEX `idx_lgas_state_id` (`state_id`),
            CONSTRAINT `fk_lgas_state`
                FOREIGN KEY (`state_id`)
                REFERENCES `states` (`id`)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    progress('Creating areas table...');
    $pdo->exec("
        CREATE TABLE `areas` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `lga_id` INT UNSIGNED NOT NULL,
            `name` VARCHAR(120) NOT NULL,
            `slug` VARCHAR(120) NOT NULL,
            INDEX `idx_areas_lga_id` (`lga_id`),
            CONSTRAINT `fk_areas_lga`
                FOREIGN KEY (`lga_id`)
                REFERENCES `lgas` (`id`)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Begin transaction AFTER DDL statements execute
    $pdo->beginTransaction();

    progress('Inserting states...');

    $stateRows = [];
    $stateSlugs = [];

    foreach ($geo as $rawStateName => $lgas) {
        $stateName = normalizeStateName((string)$rawStateName);
        $stateSlug = slugify($stateName);

        if (isset($stateSlugs[$stateSlug])) {
            throw new RuntimeException(
                "Duplicate state slug generated: {$stateSlug}"
            );
        }

        $stateSlugs[$stateSlug] = true;

        $stateRows[] = [
            $stateName,
            $stateSlug
        ];
    }

    batchInsert($pdo, 'states', ['name', 'slug'], $stateRows, $batchSize);

    // Map state names to IDs
    $stateIdMap = [];
    $stmt = $pdo->query('SELECT `id`, `name` FROM `states`');
    while ($row = $stmt->fetch()) {
        $stateIdMap[$row['name']] = (int)$row['id'];
    }

    if (count($stateIdMap) !== 37) {
        throw new RuntimeException(
            'Post-insert validation failed: states table does not contain 37 records.'
        );
    }

    progress('Inserting LGAs...');

    $lgaRows = [];

    foreach ($geo as $rawStateName => $lgas) {
        $stateName = normalizeStateName((string)$rawStateName);

        if (!isset($stateIdMap[$stateName])) {
            throw new RuntimeException(
                "State ID not found after insert: {$stateName}"
            );
        }

        $stateId = $stateIdMap[$stateName];

        foreach ($lgas as $lgaName => $areas) {
            $lgaRows[] = [
                $stateId,
                trim((string)$lgaName),
                slugify((string)$lgaName)
            ];
        }
    }

    batchInsert($pdo, 'lgas', ['state_id', 'name', 'slug'], $lgaRows, $batchSize);

    // Map state + LGA to IDs
    $lgaIdMap = [];
    $stmt = $pdo->query("
        SELECT
            l.`id`,
            l.`name` AS lga_name,
            s.`name` AS state_name
        FROM `lgas` l
        INNER JOIN `states` s ON s.`id` = l.`state_id`
    ");

    while ($row = $stmt->fetch()) {
        $key = $row['state_name'] . "\0" . $row['lga_name'];
        $lgaIdMap[$key] = (int)$row['id'];
    }

    if (count($lgaIdMap) !== 774) {
        throw new RuntimeException(
            'Post-insert validation failed: LGAs table does not contain 774 records.'
        );
    }

    progress('Inserting areas/wards in batches...');

    $areaRows = [];
    $insertedAreas = 0;

    foreach ($geo as $rawStateName => $lgas) {
        $stateName = normalizeStateName((string)$rawStateName);

        foreach ($lgas as $lgaName => $areas) {
            $cleanLgaName = trim((string)$lgaName);
            $key = $stateName . "\0" . $cleanLgaName;

            if (!isset($lgaIdMap[$key])) {
                throw new RuntimeException(
                    "LGA ID not found after insert: {$stateName} -> {$cleanLgaName}"
                );
            }

            $lgaId = $lgaIdMap[$key];

            foreach ($areas as $area) {
                // Support both string array items and object/array items with a 'name' key
                $areaName = '';
                if (is_string($area)) {
                    $areaName = trim($area);
                } elseif (is_array($area) && isset($area['name'])) {
                    $areaName = trim((string)$area['name']);
                }

                if ($areaName === '') {
                    continue;
                }

                $areaRows[] = [
                    $lgaId,
                    $areaName,
                    slugify($areaName)
                ];

                if (count($areaRows) >= $batchSize) {
                    $insertedAreas += batchInsert(
                        $pdo,
                        'areas',
                        ['lga_id', 'name', 'slug'],
                        $areaRows,
                        $batchSize
                    );

                    $areaRows = [];
                    progress("   Areas inserted: {$insertedAreas}");
                }
            }
        }
    }

    if ($areaRows !== []) {
        $insertedAreas += batchInsert(
            $pdo,
            'areas',
            ['lga_id', 'name', 'slug'],
            $areaRows,
            $batchSize
        );
    }

    // Final database validation
    $actualStates = (int)$pdo->query('SELECT COUNT(*) FROM `states`')->fetchColumn();
    $actualLgas   = (int)$pdo->query('SELECT COUNT(*) FROM `lgas`')->fetchColumn();
    $actualAreas  = (int)$pdo->query('SELECT COUNT(*) FROM `areas`')->fetchColumn();

    if ($actualStates !== 37) {
        throw new RuntimeException("Final validation failed: states = {$actualStates}; expected 37.");
    }

    if ($actualLgas !== 774) {
        throw new RuntimeException("Final validation failed: LGAs = {$actualLgas}; expected 774.");
    }

    if ($actualAreas !== $insertedAreas) {
        throw new RuntimeException("Final validation failed: inserted area count mismatch.");
    }

    $pdo->commit();

    echo "\n========================================\n";
    echo "NIGERIA GEOGRAPHIC DATABASE SEEDED\n";
    echo "========================================\n";
    echo "States/FCT : {$actualStates}\n";
    echo "LGAs       : {$actualLgas}\n";
    echo "Areas/Wards: {$actualAreas}\n";
    echo "========================================\n";
    echo "Transaction committed successfully.\n";
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(500);

    echo "\nSEEDER FAILED\n";
    echo "==============\n";
    echo $e->getMessage() . "\n";

    exit(1);
} finally {
    if (isset($pdo)) {
        try {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        } catch (Throwable $ignored) {
            // Suppress error if connection was dropped
        }
    }
}
