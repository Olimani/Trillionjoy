<?php
/*
 * Trillion Joy order backend: shared start-up for the web endpoint and the command-line scripts.
 * Lives OUTSIDE public_html (~/trillionjoy_app/). Contains no secrets.
 */
declare(strict_types=1);

define('TJ_APP', true);
define('TJ_APP_DIR', __DIR__);
define('TJ_MIN_PHP_VERSION_ID', 80500); // PHP 8.5

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'TJ\\')) {
        $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, 3)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

if (is_file(__DIR__ . '/vendor/autoload.php')) {
    require __DIR__ . '/vendor/autoload.php';
}

/** Where the private config lives: ~/trillionjoy_private/config.php (next to ~/trillionjoy_app). */
function tj_default_config_path(): string
{
    $env = getenv('TJ_CONFIG_FILE');
    if (is_string($env) && $env !== '' && PHP_SAPI === 'cli') {
        return $env; // command-line tests only; never read from the web
    }
    // ~/trillionjoy_app (preferred) or, if FTP can only reach public_html, ~/public_html/_app.
    // Either way the private folder sits in the account's home folder, outside public_html.
    $home = basename(__DIR__) === '_app' ? dirname(__DIR__, 2) : dirname(__DIR__);
    return $home . '/trillionjoy_private/config.php';
}
