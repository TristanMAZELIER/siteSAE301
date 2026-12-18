<?php

declare(strict_types=1);

namespace App\Model;

class Lien
{
    private ?int $id;
    private int $idDepart;
    private int $idArrivee;
    private float $yaw;
    private float $pitch;

    public function __construct(?int $id, int $idDepart, int $idArrivee, float $yaw, float $pitch)
    {
        $this->id = $id;
        $this->idDepart = $idDepart;
        $this->idArrivee = $idArrivee;
        $this->yaw = self::normaliserYaw($yaw);
        $this->pitch = $pitch;
    }

    /**
     * @return array<string, mixed>
     */
    public function versNoeud(): array
    {
        return [
            'id'       => $this->id,
            'nodeId'   => (string) $this->idArrivee,
            'cible'    => $this->idArrivee,
            'position' => ['yaw' => round($this->yaw, 4), 'pitch' => round($this->pitch, 4)],
        ];
    }

    /** @return array<string, string> */
    public function valider(): array
    {
        $erreurs = [];
        if ($this->idDepart === $this->idArrivee) {
            $erreurs['id_arrivee'] = 'Un lien doit relier deux lieux différents.';
        }
        if ($this->pitch < -M_PI_2 || $this->pitch > M_PI_2) {
            $erreurs['pitch'] = 'Le pitch doit être compris entre -π/2 et π/2 radians.';
        }

        return $erreurs;
    }

    /** Ramène un angle dans l'intervalle ]-π, π]. */
    public static function normaliserYaw(float $yaw): float
    {
        $deuxPi = 2 * M_PI;
        $yaw = fmod($yaw, $deuxPi);
        if ($yaw <= -M_PI) {
            $yaw += $deuxPi;
        } elseif ($yaw > M_PI) {
            $yaw -= $deuxPi;
        }

        return $yaw;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id'         => $this->id,
            'id_depart'  => $this->idDepart,
            'id_arrivee' => $this->idArrivee,
            'yaw'        => round($this->yaw, 4),
            'pitch'      => round($this->pitch, 4),
        ];
    }

    /** @param array<string, mixed> $ligne */
    public static function depuisLigne(array $ligne): self
    {
        return new self((int) $ligne['id'], (int) $ligne['id_depart'], (int) $ligne['id_arrivee'], (float) $ligne['yaw'], (float) $ligne['pitch']);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): void
    {
        $this->id = $id;
    }

    public function getIdDepart(): int
    {
        return $this->idDepart;
    }

    public function setIdDepart(int $idDepart): void
    {
        $this->idDepart = $idDepart;
    }

    public function getIdArrivee(): int
    {
        return $this->idArrivee;
    }

    public function setIdArrivee(int $idArrivee): void
    {
        $this->idArrivee = $idArrivee;
    }

    public function getYaw(): float
    {
        return $this->yaw;
    }

    public function setYaw(float $yaw): void
    {
        $this->yaw = self::normaliserYaw($yaw);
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
