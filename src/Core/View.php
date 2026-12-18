<?php

declare(strict_types=1);

namespace App\Core;

final class View
{
    private const DOSSIER = APP_ROOT . '/templates/';

    /** @param array<string, mixed> $donnees */
    public static function render(string $gabarit, array $donnees = [], ?string $mise_en_page = 'layout/public'): string
    {
        $contenu = self::inclure($gabarit, $donnees);
        if ($mise_en_page === null) {
            return $contenu;
        }

        return self::inclure($mise_en_page, $donnees + ['contenu' => $contenu]);
    }

    /** @param array<string, mixed> $donnees */
    public static function partial(string $gabarit, array $donnees = []): string
    {
        return self::inclure('partials/' . $gabarit, $donnees);
    }

    /** @param array<string, mixed> $__donnees */
    private static function inclure(string $__gabarit, array $__donnees): string
    {
        $__fichier = self::DOSSIER . $__gabarit . '.php';
        if (!is_file($__fichier)) {
            throw new \RuntimeException('Gabarit introuvable : ' . $__gabarit);
        }
        extract($__donnees, EXTR_SKIP);
        ob_start();
        try {
            require $__fichier;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }

        return (string) ob_get_clean();
    }
}
