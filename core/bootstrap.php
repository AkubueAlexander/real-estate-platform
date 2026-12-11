<?php
declare(strict_types=1);

error_reporting(E_ALL);

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Session.php';
require_once __DIR__ . '/Security.php';
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/Validator.php';
require_once __DIR__ . '/Upload.php';
require_once __DIR__ . '/Mailer.php';
require_once __DIR__ . '/Helpers.php';

$cfg = app_config();
date_default_timezone_set('Africa/Lagos');
// date_default_timezone_set($cfg['timezone']);

ini_set('display_errors', $cfg['debug'] ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/../storage_errors.log');

if (!$cfg['debug']) {
    set_exception_handler(function (Throwable $e) {
        error_log($e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        http_response_code(500);
        echo 'Something went wrong. Please try again.';
    });
}

Session::start();

// CSRF check for all state-changing requests (POST/PUT/DELETE) unless it's an API bearer-token request.
// if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_SERVER['HTTP_X_API_KEY'])) {
//     $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
//     if (!Security::verifyCsrf($token)) {
//         http_response_code(419);
//         die('Your session has expired. Please refresh the page and try again.');
//     }
// }
