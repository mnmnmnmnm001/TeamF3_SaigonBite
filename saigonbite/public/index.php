<?php
/** Entry point of SaigonBite: http://localhost/saigonbite/public/  (XAMPP) */
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use SaigonBite\Database;
use SaigonBite\Web\App;

$config = require dirname(__DIR__) . '/config.php';
date_default_timezone_set($config['timezone']);
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);

try {
    (new App($config, Database::fromConfig($config)))->handle();
} catch (PDOException $e) {
    http_response_code(500);
    echo '<h1>Database not available</h1><p>Start MySQL in the XAMPP Control Panel and import database/SaigonBiteF3.sql with phpMyAdmin '
        . '(see README.md).</p>';
    error_log('SaigonBite DB error: ' . $e->getMessage());
}
