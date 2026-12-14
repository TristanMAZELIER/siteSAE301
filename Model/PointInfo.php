<?php

declare(strict_types=1);

namespace App\Model;

class PointInfo
{
    private ?int $id;
    private int $idSalle;
    private string $titre;
    private string $contenu;
    private float $yaw;
    private float $pitch;

    public function __construct(?int $id, int $idSalle, string $titre, string $contenu, float $yaw, float $pitch)
    {
        $this->id = $id;
        $this->idSalle = $idSalle;
        $this->titre = trim($titre);
        $this->contenu = trim($contenu);
        $this->yaw = Lien::normaliserYaw($yaw);
        $this->pitch = $pitch;
    }

    /**
     * @return array<string, mixed>
     */
    public function versMarqueur(): array
    {
        return [
            'id'       => 'info-' . $this->id,
            'idPoint'  => $this->id,
            'position' => ['yaw' => round($this->yaw, 4), 'pitch' => round($this->pitch, 4)],
            'tooltip'  => $this->titre,
            'titre'    => $this->titre,
            'contenu'  => $this->contenu,
        ];
    }

    /** @return array<string, string> */
    public function valider(): array
    {
        $erreurs = [];
        $longueur = mb_strlen($this->titre);
        if ($longueur < 2 || $longueur > 120) {
            $erreurs['titre'] = 'Le titre doit contenir entre 2 et 120 caractères.';
        }
        $longueur = mb_strlen($this->contenu);
        if ($longueur < 5 || $longueur > 2000) {
            $erreurs['contenu'] = 'Le contenu doit contenir entre 5 et 2000 caractères.';
        }
        if ($this->pitch < -M_PI_2 || $this->pitch > M_PI_2) {
            $erreurs['pitch'] = 'Le pitch doit être compris entre -π/2 et π/2 radians.';
        }

        return $erreurs;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id'       => $this->id,
            'id_salle' => $this->idSalle,
            'titre'    => $this->titre,
            'contenu'  => $this->contenu,
            'yaw'      => round($this->yaw, 4),
            'pitch'    => round($this->pitch, 4),
        ];
    }

    /** @param array<string, mixed> $ligne */
    public static function depuisLigne(array $ligne): self
    {
        return new self((int) $ligne['id'], (int) $ligne['id_salle'], (string) $ligne['titre'], (string) $ligne['contenu'], (float) $ligne['yaw'], (float) $ligne['pitch']);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): void
    {
        $this->id = $id;
    }

    public function getIdSalle(): int
    {
        return $this->idSalle;
    }

    public function setIdSalle(int $idSalle): void
    {
        $this->idSalle = $idSalle;
    }

    public function getTitre(): string
    {
        return $this->titre;
    }

    public function setTitre(string $titre): void
    {
        $this->titre = trim($titre);
    }

    public function getContenu(): string
    {
        return $this->contenu;
    }

    public function setContenu(string $contenu): void
    {
        $this->contenu = trim($contenu);
    }

    public function getYaw(): float
    {
        return $this->yaw;
    }

    public function setYaw(float $yaw): void
    {
        $this->yaw = Lien::normaliserYaw($yaw);
    }

    public function getPitch(): float
    {
        return $this->pitch;
    }

    public function setPitch(float $pitch): void
    {
        $this->pitch = $pitch;
    }
}
