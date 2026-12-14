<?php

declare(strict_types=1);

namespace App\Core;

final class HttpException extends \RuntimeException
{
    /** @param array<string, string> $erreurs */
    public function __construct(
        private readonly int $statut,
        string $message,
        private readonly array $erreurs = [],
    ) {
        parent::__construct($message, $statut);
    }

    public function getStatut(): int
    {
        return $this->statut;
    }

    /** @return array<string, string> */
    public function getErreurs(): array
    {
        return $this->erreurs;
    }

    /** @param array<string, string> $erreurs */
    public static function validation(array $erreurs, string $message = 'Certains champs sont incorrects.'): self
    {
        return new self(422, $message, $erreurs);
    }

    public static function introuvable(string $message = 'Ressource introuvable.'): self
    {
        return new self(404, $message);
    }

    public static function interdit(string $message = 'Action non autorisée.'): self
    {
        return new self(403, $message);
    }
}
