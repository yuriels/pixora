<?php
declare(strict_types=1);

define('PIXORA_START', microtime(true));
define('ROOT_PATH', dirname(__DIR__));
define('APP_PATH', __DIR__);
define('CONFIG_PATH', ROOT_PATH . '/config');
define('DATA_PATH', ROOT_PATH . '/data');
define('PUBLIC_PATH', ROOT_PATH . '/public');
define('VIEW_PATH', APP_PATH . '/views');
define('PIXORA_VERSION', '1.6.0');

require APP_PATH . '/helpers.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'Pixora\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = APP_PATH . '/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

$timezone = 'Asia/Shanghai';
if (is_file(CONFIG_PATH . '/config.php')) {
    $loaded = require CONFIG_PATH . '/config.php';
    if (is_array($loaded) && !empty($loaded['timezone']) && is_string($loaded['timezone'])) {
        $timezone = $loaded['timezone'];
    }
}
date_default_timezone_set($timezone);
