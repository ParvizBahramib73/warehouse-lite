<?php
declare(strict_types=1);

// No Composer download is needed on the shared host. Namespace matches composer.json.
spl_autoload_register(static function (string $class): void {
    $prefix = 'Anbar\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    if (!preg_match('/^[A-Za-z][A-Za-z0-9_\\\\]*$/D', $relative)) {
        return;
    }
    $file = __DIR__.'/src/'.str_replace('\\', '/', $relative).'.php';
    if (is_file($file)) {
        require $file;
    }
});
