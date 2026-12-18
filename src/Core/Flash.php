<?php

declare(strict_types=1);

namespace App\Core;

final class Flash
{
    private const CLE = '_flash';

    public static function ajouter(string $type, string $message): void
    {
        $_SESSION[self::CLE][] = ['type' => $type, 'message' => $message];
    }

    /** @return list<array{type: string, message: string}> */
    public static function lire(): array
    {
        $messages = $_SESSION[self::CLE] ?? [];
        unset($_SESSION[self::CLE]);

        return is_array($messages) ? $messages : [];
    }

    /**
     * @param array<string, mixed>  $valeurs
     * @param array<string, string> $erreurs
     */
    public static function memoriserFormulaire(string $nom, array $valeurs, array $erreurs): void
    {
        $_SESSION[self::CLE . '_formulaires'][$nom] = ['valeurs' => $valeurs, 'erreurs' => $erreurs];
    }

    /** @return array{valeurs: array<string, mixed>, erreurs: array<string, string>} */
    public static function formulaire(string $nom): array
    {
        $etat = $_SESSION[self::CLE . '_formulaires'][$nom] ?? null;
        unset($_SESSION[self::CLE . '_formulaires'][$nom]);

        return is_array($etat) ? $etat + ['valeurs' => [], 'erreurs' => []] : ['valeurs' => [], 'erreurs' => []];
    }
}
