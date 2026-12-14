<?php

declare(strict_types=1);

namespace App\Core;

final class Autoloader
{
    /** @var array<string, string> */
    private static array $prefixes = [];

    public static function register(string $prefixe, string $dossier): void
    {
        self::$prefixes[trim($prefixe, '\\') . '\\'] = rtrim($dossier, '/\\') . DIRECTORY_SEPARATOR;

        if (count(self::$prefixes) === 1) {
            spl_autoload_register([self::class, 'charger']);
        }
    }

    public static function charger(string $classe): void
    {
        foreach (self::$prefixes as $prefixe => $dossier) {
            if (!str_starts_with($classe, $prefixe)) {
                continue;
            }
            $relatif = substr($classe, strlen($prefixe));
            $fichier = $dossier . str_replace('\\', DIRECTORY_SEPARATOR, $relatif) . '.php';
            if (is_file($fichier)) {
                require $fichier;
            }

            return;
        }
    }
}
