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
    // 2002 = server not running, 1045 = wrong login, 1049 = database not imported
    if (in_array((int) ($e->errorInfo[1] ?? 0), [2002, 1045, 1049], true)) {
        echo '<h1>Database not available</h1><p>Start MySQL in the XAMPP Control Panel and import database/SaigonBiteF3.sql with phpMyAdmin '
            . '(see README.md).</p>';
    } else {
        echo '<h1>Something went wrong</h1><p>The request could not be completed. <a href="index.php">Back to the start page</a>.</p>';
    }
    error_log('SaigonBite DB error: ' . $e->getMessage());
}
