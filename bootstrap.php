<?php

declare(strict_types=1);

use App\Core\Autoloader;
use App\Core\Config;
use App\Core\Http;

define('APP_ROOT', dirname(__DIR__));

require APP_ROOT . '/siteSAE301/Core/Autoloader.php';
Autoloader::register('App', APP_ROOT . '/siteSAE301');
require APP_ROOT . '/siteSAE301/helpers.php';

Config::load(APP_ROOT . '/config/config.php');

date_default_timezone_set((string) Config::get('app.timezone', 'Europe/Paris'));
mb_internal_encoding('UTF-8');
error_reporting(E_ALL);
ini_set('display_errors', Config::get('app.debug') ? '1' : '0');
ini_set('log_errors', '1');

if (PHP_SAPI !== 'cli') {
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        session_name((string) Config::get('app.session_name', 'visite_iut'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => Http::basePath() === '' ? '/' : Http::basePath() . '/',
            'secure'   => Http::estHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
    Http::securityHeaders();
}
