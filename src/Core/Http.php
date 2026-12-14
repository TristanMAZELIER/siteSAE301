<?php

declare(strict_types=1);

namespace App\Core;


final class Http
{
    private static ?string $base = null;

    public static function basePath(): string
    {
        if (self::$base !== null) {
            return self::$base;
        }
        $configure = Config::get('app.base_url');
        if (is_string($configure)) {
            return self::$base = rtrim($configure, '/');
        }

        $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
        $fichier = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) ?: '';
        $public = realpath(APP_ROOT . '/public') ?: '';
        $base = '';
        if ($script !== '' && $fichier !== '' && $public !== '' && str_starts_with($fichier, $public)) {
            $relatif = str_replace(DIRECTORY_SEPARATOR, '/', substr($fichier, strlen($public)));
            if (str_ends_with($script, $relatif)) {
                $base = substr($script, 0, -strlen($relatif));
            }
        }

        return self::$base = rtrim($base, '/');
    }

    public static function url(string $chemin = ''): string
    {
        return self::basePath() . '/' . ltrim($chemin, '/');
    }

    public static function urlAbsolue(string $chemin = ''): string
    {
        $hote = preg_replace('/[^a-z0-9.:\[\]-]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));

        return (self::estHttps() ? 'https://' : 'http://') . ($hote !== '' ? $hote : 'localhost') . self::url($chemin);
    }

    public static function estHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    }

    public static function securityHeaders(): void
    {
        if (headers_sent()) {
            return;
        }
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: blob:; media-src 'self' blob:; connect-src 'self'; font-src 'self'; object-src 'none'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), accelerometer=(self), gyroscope=(self), magnetometer=(self)');
        header('Cross-Origin-Opener-Policy: same-origin');
        header_remove('X-Powered-By');
    }
}
