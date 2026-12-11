<?php
// test-schedule-conversion.php — place in C:\wamp64\www\xchange\, delete after testing
require_once __DIR__ . '/core/bootstrap.php';

// Simulate what a user picks in the datetime-local input — e.g. 2 minutes from now, Lagos time.
$fakeUserInput = date('Y-m-d\TH:i', strtotime('+2 minutes'));
echo "User picked (local, Africa/Lagos): $fakeUserInput" . PHP_EOL;

// This mirrors the exact conversion logic in property-form.php
$localTz = new DateTimeZone(date_default_timezone_get());
$scheduled = DateTime::createFromFormat('Y-m-d\TH:i', $fakeUserInput, $localTz);
$scheduled->setTimezone(new DateTimeZone('UTC'));
$scheduledAtUtc = $scheduled->format('Y-m-d H:i:s');

echo "Stored in DB as (UTC): $scheduledAtUtc" . PHP_EOL;
echo "MySQL's current UTC_TIMESTAMP() should read close to: " . gmdate('Y-m-d H:i:s') . PHP_EOL;

