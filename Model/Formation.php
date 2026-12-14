<?php
declare(strict_types=1);

namespace App\Model;
class Formation{
    private int $id;
    private string $code;

    private string $nom;
    /** @var EtapeParcours[] */
    private array $etapes = [];

    private ?string $brouillon = null;

    /** @param EtapeParcours[] $etapes */
    public function __construct(?int $id, string $code, string $nom, array $etapes = [])
    {
        $this->id = $id;
        $this->code = strtoupper(trim($code));
        $this->nom = trim($nom);
        foreach ($etapes as $etape) {
            $this->ajouterEtape($etape);
        }
    }

    public function ajouterEtape(EtapeParcours $e): void
    {
        foreach ($this->etapes as $existante) {
            if ($existante->getIdSalle() === $e->getIdSalle()) {
                throw new \DomainException('Ce lieu fait déjà partie du parcours (RG02 : pas de doublon).');
            }
        }
        $this->etapes[] = $e;
        usort($this->etapes, static fn (EtapeParcours $a, EtapeParcours $b): int => $a->getOrdre() <=> $b->getOrdre());
    }

    public function retirerEtape(int $idSalle): void
    {
        $this->etapes = array_values(array_filter(
            $this->etapes,
            static fn (EtapeParcours $e): bool => $e->getIdSalle() !== $idSalle,
        ));
    }

    /** Vrai si la salle est une étape du parcours de la formation. */
    public function contient(Salle $s): bool
    {
        foreach ($this->etapes as $etape) {
            if ($etape->getIdSalle() === $s->getId()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Filtre les salles visibles pour cette formation : les zones de passage
     * (couloirs, halls, espaces communs) restent toujours visibles, les salles
     * ne le sont que si elles appartiennent au parcours.
     * Appel conforme à l'UML : sallesVisibles($salle) ; plusieurs salles acceptées.
     *
     * @return Salle[]
     */
    public function sallesVisibles(Salle ...$s): array
    {
        return array_values(array_filter(
            $s,
            fn (Salle $salle): bool => $salle->estPassage() || $this->contient($salle),
        ));
    }

    public function etapeDe(int $idSalle): ?EtapeParcours
    {
        foreach ($this->etapes as $etape) {
            if ($etape->getIdSalle() === $idSalle) {
                return $etape;
            }
        }

        return null;
    }

    /** Durée estimée du parcours complet, en secondes. */
    public function dureeTotale(): int
    {
        return array_sum(array_map(static fn (EtapeParcours $e): int => $e->getDuree(), $this->etapes));
    }

    /** @return array<string, string> */
    public function valider(): array
    {
        $erreurs = [];
        if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{1,19}$/', $this->code)) {
            $erreurs['code'] = 'Le code doit contenir 2 à 20 caractères (lettres majuscules, chiffres, tirets).';
        }
        $longueur = mb_strlen($this->nom);
        if ($longueur < 3 || $longueur > 150) {
            $erreurs['nom'] = 'Le nom doit contenir entre 3 et 150 caractères.';
        }

        return $erreurs;
    }

    /** @return array<string, mixed> */
    public function toArray(bool $avecEtapes = true): array
    {
        $donnees = [
            'id'           => $this->id,
            'code'         => $this->code,
            'nom'          => $this->nom,
            'nb_etapes'    => count($this->etapes),
            'duree_totale' => $this->dureeTotale(),
            'a_brouillon'  => $this->brouillon !== null,
        ];
        if ($avecEtapes) {
            $donnees['etapes'] = array_map(static fn (EtapeParcours $e): array => $e->toArray(), $this->etapes);
        }

        return $donnees;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): void
    {
        $this->id = $id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): void
    {
        $this->code = strtoupper(trim($code));
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function setNom(string $nom): void
    {
        $this->nom = trim($nom);
    }

    /** @return EtapeParcours[] */
    public function getEtapes(): array
    {
        return $this->etapes;
    }

    /** @param EtapeParcours[] $etapes */
    public function setEtapes(array $etapes): void
    {
        $this->etapes = [];
        foreach ($etapes as $etape) {
            $this->ajouterEtape($etape);
        }
    }

    public function getBrouillon(): ?string
    {
        return $this->brouillon;
    }

    public function setBrouillon(?string $brouillon): void
    {
        $this->brouillon = $brouillon;
    }
}

?>