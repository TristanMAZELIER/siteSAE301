<?php

declare(strict_types=1);

namespace App\Core;


final class Request
{
    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $corps
     * @param array<string, mixed> $fichiers
     * @param array<string, string> $entetes
     */
    public function __construct(
        private readonly string $methode,
        private readonly array $query,
        private readonly array $corps,
        private readonly array $fichiers = [],
        private readonly array $entetes = [],
    ) {
    }

    public static function fromGlobals(): self
    {
        $methode = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $type = strtolower($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '');
        $corps = $_POST;

        if (str_contains($type, 'application/json')) {
            $brut = file_get_contents('php://input') ?: '';
            $json = $brut === '' ? [] : json_decode($brut, true);
            if (!is_array($json)) {
                throw new HttpException(400, 'Corps JSON invalide.');
            }
            $corps = $json;
        } elseif (in_array($methode, ['PUT', 'PATCH', 'DELETE'], true) && $corps === []) {
            parse_str(file_get_contents('php://input') ?: '', $corps);
        }

        if ($methode === 'POST' && isset($corps['_method'])) {
            $surcharge = strtoupper((string) $corps['_method']);
            if (in_array($surcharge, ['PUT', 'PATCH', 'DELETE'], true)) {
                $methode = $surcharge;
            }
        }

        $entetes = [];
        foreach ($_SERVER as $cle => $valeur) {
            if (str_starts_with($cle, 'HTTP_')) {
                $entetes[strtolower(str_replace('_', '-', substr($cle, 5)))] = (string) $valeur;
            }
        }

        return new self($methode, $_GET, $corps, $_FILES, $entetes);
    }

    public function methode(): string
    {
        return $this->methode;
    }

    public function estPost(): bool
    {
        return $this->methode === 'POST';
    }

    public function query(string $cle, mixed $defaut = null): mixed
    {
        return $this->query[$cle] ?? $defaut;
    }

    public function input(string $cle, mixed $defaut = null): mixed
    {
        return $this->corps[$cle] ?? $defaut;
    }

    /** Paramètre lu dans le corps puis dans l'URL. */
    public function param(string $cle, mixed $defaut = null): mixed
    {
        return $this->corps[$cle] ?? $this->query[$cle] ?? $defaut;
    }

    public function entier(string $cle, ?int $defaut = null): ?int
    {
        $valeur = $this->param($cle);
        if ($valeur === null || $valeur === '') {
            return $defaut;
        }
        $filtre = filter_var($valeur, FILTER_VALIDATE_INT);

        return $filtre === false ? $defaut : (int) $filtre;
    }

    public function texte(string $cle, string $defaut = ''): string
    {
        $valeur = $this->param($cle, $defaut);

        return is_scalar($valeur) ? trim((string) $valeur) : $defaut;
    }

    public function booleen(string $cle): bool
    {
        $valeur = $this->param($cle, false);

        return in_array($valeur, [true, 1, '1', 'true', 'on', 'oui'], true);
    }

    /** @return array<string, mixed> */
    public function corps(): array
    {
        return $this->corps;
    }

    /** @return array<string, mixed>|null */
    public function fichier(string $cle): ?array
    {
        $fichier = $this->fichiers[$cle] ?? null;
        if (!is_array($fichier) || ($fichier['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        return $fichier;
    }

    public function entete(string $nom): ?string
    {
        return $this->entetes[strtolower($nom)] ?? null;
    }

    public function jetonCsrf(): ?string
    {
        $jeton = $this->entete('x-csrf-token') ?? $this->input('_csrf');

        return is_string($jeton) ? $jeton : null;
    }
}
