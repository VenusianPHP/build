<?php

/*
 * Packed into every phar by venusian build, which runs it once with the built binary before
 * packaging, with HOME in a temporary directory: it bootstraps the app from bootstrap/app.php and
 * runs nothing, so no window opens and no service starts whatever the app's entry is. With the
 * database the build seeded, it opens the default connection; a server database is not on the
 * build machine. It prints what it found. An extension the app needs and the binary lacks fails
 * here instead of on a user's first launch.
 */

$root = __DIR__;
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make('Voyager\Contracts\Sketches\Kernel')->bootstrap();

$database = $app->make('config')->get('database.default');
if ((new Phar(Phar::running(false)))->getMetadata()['seeded'] ?? false) {
    $app->make('db')->connection()->getPdo();
}

echo json_encode(['booted' => true, 'database' => $database, 'extensions' => array_map('strtolower', get_loaded_extensions())]), "\n";
