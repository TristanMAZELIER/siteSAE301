<?php

declare(strict_types=1);

namespace App\Core;

final class Config
{
    /** @var array<string, mixed> */
    private static array $valeurs = [];

    public static function load(string $fichier): void
    {
        $valeurs = require $fichier;
        if (!is_array($valeurs)) {
            throw new \RuntimeException('Le fichier de configuration doit retourner un tableau.');
        }
        self::$valeurs = $valeurs;
    }

    /** @param array<string, mixed> $valeurs */
    public static function set(array $valeurs): void
    {
        self::$valeurs = array_replace_recursive(self::$valeurs, $valeurs);
    }

    public static function get(string $cle, mixed $defaut = null): mixed
    {
        $valeur = self::$valeurs;
        foreach (explode('.', $cle) as $segment) {
            if (!is_array($valeur) || !array_key_exists($segment, $valeur)) {
                return $defaut;
            }
            $valeur = $valeur[$segment];
        }

        return $valeur;
    }
}
