<?php

declare(strict_types=1);

namespace App\Model;

use App\Model\Enum\DureeVisite;


class Visite
{
    private string $id;
    private \DateTime $creeLe;
    private DureeVisite $duree;
    private bool $pmr;
    private ?int $idFormation;
    private ?int $idDerniereSalle = null;
    private ?\DateTime $termineeLe = null;
    private ?bool $aide = null;

    public function __construct(
        string $id,
        DureeVisite $duree = DureeVisite::LIBRE,
        bool $pmr = false,
        ?int $idFormation = null,
        ?\DateTime $creeLe = null,
    ) {
        if (!preg_match('/^[a-f0-9]{32}$/', $id)) {
            throw new \InvalidArgumentException('Identifiant de visite invalide.');
        }
        $this->id = $id;
        $this->duree = $duree;
        $this->pmr = $pmr;
        $this->idFormation = $idFormation;
        $this->creeLe = $creeLe ?? new \DateTime();
    }

    public static function genererIdentifiant(): string
    {
        return bin2hex(random_bytes(16));
    }

    public function estGuidee(): bool
    {
        return $this->idFormation !== null;
    }

    public function estTerminee(): bool
    {
        return $this->termineeLe !== null;
    }

    public function terminer(): void
    {
        if (!$this->estGuidee()) {
            throw new \DomainException('Seule une visite guidée peut être terminée.');
        }
        $this->termineeLe ??= new \DateTime();
    }

    public function donnerAvis(bool $aide): void
    {
        if ($this->aide !== null) {
            throw new \DomainException('Tu as déjà donné ton avis pour cette visite. Merci !');
        }
        $this->aide = $aide;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'duree'          => $this->duree->value,
            'duree_libelle'  => $this->duree->libelle(),
            'pmr'            => $this->pmr,
            'id_formation'   => $this->idFormation,
            'guidee'         => $this->estGuidee(),
            'terminee'       => $this->estTerminee(),
            'avis_donne'     => $this->aide !== null,
            'cree_le'        => $this->creeLe->format(\DateTimeInterface::ATOM),
        ];
    }

    /** @param array<string, mixed> $ligne */
    public static function depuisLigne(array $ligne): self
    {
        $v = new self(
            (string) $ligne['id'],
            DureeVisite::tryFrom((string) $ligne['duree']) ?? DureeVisite::LIBRE,
            (bool) $ligne['pmr'],
            isset($ligne['id_formation']) ? (int) $ligne['id_formation'] : null,
            new \DateTime((string) $ligne['cree_le']),
        );
        $v->idDerniereSalle = isset($ligne['id_derniere_salle']) ? (int) $ligne['id_derniere_salle'] : null;
        $v->termineeLe = !empty($ligne['terminee_le']) ? new \DateTime((string) $ligne['terminee_le']) : null;
        $v->aide = isset($ligne['aide']) ? (bool) $ligne['aide'] : null;

        return $v;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getCreeLe(): \DateTime
    {
        return $this->creeLe;
    }

    public function getDuree(): DureeVisite
    {
        return $this->duree;
    }

    public function setDuree(DureeVisite $duree): void
    {
        $this->duree = $duree;
    }

    public function isPmr(): bool
    {
        return $this->pmr;
    }

    public function setPmr(bool $pmr): void
    {
        $this->pmr = $pmr;
    }

    public function getIdFormation(): ?int
    {
        return $this->idFormation;
    }

    public function setIdFormation(?int $idFormation): void
    {
        $this->idFormation = $idFormation;
    }

    public function getIdDerniereSalle(): ?int
    {
        return $this->idDerniereSalle;
    }

    public function setIdDerniereSalle(?int $idDerniereSalle): void
    {
        $this->idDerniereSalle = $idDerniereSalle;
    }

    public function getTermineeLe(): ?\DateTime
    {
        return $this->termineeLe;
    }

    public function setTermineeLe(?\DateTime $termineeLe): void
    {
        $this->termineeLe = $termineeLe;
    }

    public function getAide(): ?bool
    {
        return $this->aide;
    }

    public function setAide(?bool $aide): void
    {
        $this->aide = $aide;
    }
}
