<?php
declare(strict_types=1);

use App\Core\Config;

// PSR-4 autoloader bez Composera: App\Core\Router -> src/Core/Router.php
spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = __DIR__ . '/' . $relative . '.php';
    if (is_file($file)) {
        require $file;
    }
});

$configFile = __DIR__ . '/../config/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => ['code' => 'NOT_CONFIGURED', 'message' => 'Aplikacija nije konfigurirana. Kopirajte config.example.php u config.php.']]);
    exit;
}

Config::load(require $configFile);
date_default_timezone_set((string) Config::get('app.timezone', 'Europe/Zagreb'));

// Pogreške se zapisuju u log, nikad se ne ispisuju korisniku
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/../storage/logs/php-error.log');
error_reporting(E_ALL);
