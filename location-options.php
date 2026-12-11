<?php
declare(strict_types=1);

require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Property.php';

header('Content-Type: application/json');

$id = (int)($_GET['id'] ?? 0);

$rows = match ($_GET['type'] ?? '') {
    'lgas'  => $id > 0 ? Property::lgasByState($id) : [],
    'areas' => $id > 0 ? Property::areasByLga($id) : [],
    default => [],
};

echo json_encode($rows);