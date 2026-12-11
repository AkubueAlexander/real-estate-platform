<?php
require_once __DIR__ . '/core/bootstrap.php';

Auth::requireRole(['agent']);
$user = Auth::user();
$userId = (int)$user['id'];

$propertyId = (int)($_GET['id'] ?? 0);
if ($propertyId <= 0) {
    http_response_code(400);
    exit('Invalid property id');
}

$pdo = Database::connection();

// Ownership check — critical, don't let agents zip other agents' listings
$stmt = $pdo->prepare("SELECT id, title FROM properties WHERE id = ? AND owner_user_id = ? AND deleted_at IS NULL");
$stmt->execute([$propertyId, $userId]);
$property = $stmt->fetch();
if (!$property) {
    http_response_code(404);
    exit('Property not found');
}

$stmt = $pdo->prepare("SELECT file_path FROM property_media WHERE property_id = ? AND media_type = 'image' ORDER BY sort_order ASC");
$stmt->execute([$propertyId]);
$paths = $stmt->fetchAll(PDO::FETCH_COLUMN);

if (empty($paths)) {
    http_response_code(404);
    exit('No images found for this property');
}

$tmpZip = tempnam(sys_get_temp_dir(), 'xzip_') . '.zip';
$zip = new ZipArchive();
if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    http_response_code(500);
    exit('Could not create zip file');
}

$added = 0;
$usedNames = [];
foreach ($paths as $relativePath) {
    $fullPath = __DIR__ . '/' . ltrim($relativePath, '/'); // adjust if file_path isn't relative to project root
    if (!is_file($fullPath)) continue;

    $name = basename($fullPath);
    if (isset($usedNames[$name])) {
        $name = pathinfo($name, PATHINFO_FILENAME) . '-' . ($usedNames[$name]++) . '.' . pathinfo($name, PATHINFO_EXTENSION);
    } else {
        $usedNames[$name] = 1;
    }

    $zip->addFile($fullPath, $name);
    $added++;
}
$zip->close();

if ($added === 0) {
    @unlink($tmpZip);
    http_response_code(404);
    exit('No image files found on disk for this property');
}

$slug = preg_replace('/[^a-z0-9]+/i', '-', $property['title']);
$zipName = trim($slug, '-') . '-images.zip';

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $zipName . '"');
header('Content-Length: ' . filesize($tmpZip));
header('Cache-Control: no-cache, must-revalidate');
readfile($tmpZip);
@unlink($tmpZip);
exit;