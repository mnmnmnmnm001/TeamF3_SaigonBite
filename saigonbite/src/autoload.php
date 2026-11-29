<?php
/** Loads SaigonBite\Folder\Class from src/Folder/Class.php (no Composer needed in XAMPP). */
spl_autoload_register(function (string $class): void {
    $prefix = 'SaigonBite\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
