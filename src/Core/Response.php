<?php

declare(strict_types=1);

namespace App\Core;


final class Response
{
    /** @param array<string, string> $entetes */
    public function __construct(
        private readonly string $corps = '',
        private readonly int $statut = 200,
        private readonly array $entetes = [],
    ) {
    }

    public static function json(mixed $donnees, int $statut = 200): self
    {
        $json = json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);

        return new self($json, $statut, [
            'Content-Type'  => 'application/json; charset=utf-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** @param array<string, string> $erreurs */
    public static function erreur(string $message, int $statut, array $erreurs = []): self
    {
        return self::json(['ok' => false, 'message' => $message, 'erreurs' => (object) $erreurs], $statut);
    }

    public static function html(string $html, int $statut = 200): self
    {
        return new self($html, $statut, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public static function redirection(string $url, int $statut = 303): self
    {
        return new self('', $statut, ['Location' => $url]);
    }

    public function getStatut(): int
    {
        return $this->statut;
    }

    public function getCorps(): string
    {
        return $this->corps;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->statut);
            foreach ($this->entetes as $nom => $valeur) {
                header($nom . ': ' . $valeur);
            }
        }
        echo $this->corps;
    }
}
