<?php

declare(strict_types=1);

namespace App\Model;

use App\Model\Enum\PrioriteEtape;

class EtapeParcours
{
    private int $idFormation;
    private int $idSalle;
    private int $ordre;
    private string $texteGuide;
    private PrioriteEtape $priorite;
    private int $duree;

    public function __construct(
        int $idFormation,
        int $idSalle,
        int $ordre,
        string $texteGuide,
        PrioriteEtape $priorite = PrioriteEtape::ESSENTIELLE,
        int $duree = 60,
    ) {
        $this->idFormation = $idFormation;
        $this->idSalle = $idSalle;
        $this->ordre = $ordre;
        $this->texteGuide = trim($texteGuide);
        $this->priorite = $priorite;
        $this->duree = $duree;
    }

    public function estFacultative(): bool
    {
        return $this->priorite === PrioriteEtape::FACULTATIVE;
    }

    /** @return array<string, string> */
    public function valider(): array
    {
        $erreurs = [];
        if ($this->ordre < 1) {
            $erreurs['ordre'] = 'L’ordre doit être supérieur ou égal à 1.';
        }
        if (mb_strlen($this->texteGuide) < 5) {
            $erreurs['texte_guide'] = 'Le texte guide de l’étape est obligatoire.';
        }
        if ($this->duree < 10 || $this->duree > 1800) {
            $erreurs['duree'] = 'La durée estimée doit être comprise entre 10 secondes et 30 minutes.';
        }

        return $erreurs;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id_formation' => $this->idFormation,
            'id_salle'     => $this->idSalle,
            'ordre'        => $this->ordre,
            'texte_guide'  => $this->texteGuide,
            'priorite'     => $this->priorite->value,
            'duree'        => $this->duree,
        ];
    }

    /** @param array<string, mixed> $ligne */
    public static function depuisLigne(array $ligne): self
    {
        return new self(
            (int) $ligne['id_formation'],
            (int) $ligne['id_salle'],
            (int) $ligne['ordre'],
            (string) $ligne['texte_guide'],
            PrioriteEtape::tryFrom((string) ($ligne['priorite'] ?? '')) ?? PrioriteEtape::ESSENTIELLE,
            (int) ($ligne['duree'] ?? 60),
        );
    }

    public function getIdFormation(): int
    {
        return $this->idFormation;
    }

    public function setIdFormation(int $idFormation): void
    {
        $this->idFormation = $idFormation;
    }

    public function getIdSalle(): int
    {
        return $this->idSalle;
    }

    public function setIdSalle(int $idSalle): void
    {
        $this->idSalle = $idSalle;
    }

    public function getOrdre(): int
    {
        return $this->ordre;
    }

    public function setOrdre(int $ordre): void
    {
        $this->ordre = $ordre;
    }

    public function getTexteGuide(): string
    {
        return $this->texteGuide;
    }

    public function setTexteGuide(string $texteGuide): void
    {
        $this->texteGuide = trim($texteGuide);
    }

    public function getPriorite(): PrioriteEtape
    {
        return $this->priorite;
    }

    public function setPriorite(PrioriteEtape $priorite): void
    {
        $this->priorite = $priorite;
    }

    public function getDuree(): int
    {
        return $this->duree;
    }

    public function setDuree(int $duree): void
    {
        $this->duree = $duree;
    }
}


?>