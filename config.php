<?php
/**
 * config.php
 * Store secrets as environment variables in production — never commit real keys.
 */

define('FLW_SECRET_KEY', getenv('FLW_SECRET_KEY') ?: 'FLWSECK_TEST');
define('APP_URL', getenv('APP_URL') ?: 'https://starnetweb.com/xchange');