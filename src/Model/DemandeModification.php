<?php

declare(strict_types=1);

namespace App\Model;

use App\Model\Enum\EtatDemande;


class DemandeModification
{
    public const CHAMPS = [
        'nom'               => 'Nom du lieu',
        'description'       => 'Description du lieu',
        'point_info'        => 'Nouveau point d’information sur la photo 360°',
        'video_description' => 'Description de la vidéo',
    ];

    private ?int $id;
    private int $idSalle;
    private string $nom;
    private ?string $email = null;
    private string $statutAuteur;
    private string $champ;
    private string $valeurProposee;
    private ?string $valeurRetenue = null;
    private EtatDemande $etat = EtatDemande::EN_ATTENTE;
    private ?int $idAdmin = null;
    private \DateTime $creeLe;
    private ?\DateTime $traiteeLe = null;
    private ?string $motif = null;
    private ?string $nomSalle = null;

    public function __construct(
        ?int $id,
        int $idSalle,
        string $nom,
        ?string $email,
        string $statutAuteur,
        string $champ,
        string $valeurProposee,
        ?\DateTime $creeLe = null,
    ) {
        $this->id = $id;
        $this->idSalle = $idSalle;
        $this->nom = Commentaire::normaliserPseudo($nom);
        unset($email);
        $this->email = null;
        $this->statutAuteur = trim($statutAuteur);
        $this->champ = trim($champ);
        $this->valeurProposee = Commentaire::normaliserTexte($valeurProposee);
        $this->creeLe = $creeLe ?? new \DateTime();
    }

    /** @return array<string, string> erreurs par champ */
    public function valider(): array
    {
        $erreurs = [];
        if (!array_key_exists($this->champ, self::CHAMPS)) {
            $erreurs['champ'] = 'Choisis l’élément que tu souhaites corriger.';

            return $erreurs;
        }
        if (mb_strlen($this->nom) > Commentaire::PSEUDO_MAX) {
            $erreurs['nom'] = 'Le pseudo ne doit pas dépasser 30 caractères.';
        }
        if (!in_array($this->statutAuteur, Commentaire::STATUTS_AUTEUR, true)) {
            $erreurs['statut_auteur'] = 'Choisis ton profil dans la liste.';
        }
        $erreurValeur = self::controlerValeur($this->champ, $this->valeurProposee);
        if ($erreurValeur !== null) {
            $erreurs['valeur_proposee'] = $erreurValeur;
        }

        return $erreurs;
    }

    public function accepter(Administrateur $a, string $valeur): void
    {
        $this->exigerEnAttente();
        $valeur = Commentaire::normaliserTexte($valeur);
        $erreur = self::controlerValeur($this->champ, $valeur);
        if ($erreur !== null) {
            throw new \DomainException($erreur);
        }
        $this->valeurRetenue = $valeur;
        $this->etat = EtatDemande::ACCEPTEE;
        $this->idAdmin = $a->getId();
        $this->traiteeLe = new \DateTime();
    }

    public function refuser(Administrateur $a): void
    {
        $this->exigerEnAttente();
        if ($this->motif === null || mb_strlen(trim($this->motif)) < 3) {
            throw new \DomainException('Le motif de refus est obligatoire.');
        }
        $this->etat = EtatDemande::REFUSEE;
        $this->idAdmin = $a->getId();
        $this->traiteeLe = new \DateTime();
    }

    
    public function annulerTraitement(int $delaiSecondes): void
    {
        if ($this->etat === EtatDemande::EN_ATTENTE || $this->traiteeLe === null) {
            throw new \DomainException('Aucune décision à annuler.');
        }
        if ((new \DateTime())->getTimestamp() - $this->traiteeLe->getTimestamp() > $delaiSecondes) {
            throw new \DomainException('Le délai d’annulation est dépassé.');
        }
        $this->etat = EtatDemande::EN_ATTENTE;
        $this->valeurRetenue = null;
        $this->motif = null;
        $this->idAdmin = null;
        $this->traiteeLe = null;
    }

    /**
     * @return array{titre: string, contenu: string, yaw: float, pitch: float}|null
     */
    public function pointInfo(bool $retenu = false): ?array
    {
        if ($this->champ !== 'point_info') {
            return null;
        }

        return self::decoderPoint($retenu && $this->valeurRetenue !== null ? $this->valeurRetenue : $this->valeurProposee);
    }

    public static function controlerValeur(string $champ, string $valeur): ?string
    {
        $longueur = mb_strlen($valeur);

        return match ($champ) {
            'nom'               => $longueur >= 2 && $longueur <= 120 ? null : 'Le nom doit contenir entre 2 et 120 caractères.',
            'description'       => $longueur >= 10 && $longueur <= 2000 ? null : 'La description doit contenir entre 10 et 2000 caractères.',
            'video_description' => $longueur >= 10 && $longueur <= 500 ? null : 'La description doit contenir entre 10 et 500 caractères.',
            'point_info'        => self::decoderPoint($valeur) === null
                ? 'Place le repère sur la photo 360° et renseigne un titre (2 à 120 caractères) et un texte (5 à 500 caractères).'
                : null,
            default             => 'Champ inconnu.',
        };
    }

    /** @return array{titre: string, contenu: string, yaw: float, pitch: float}|null */
    public static function decoderPoint(string $json): ?array
    {
        $donnees = json_decode($json, true);
        if (!is_array($donnees) || !isset($donnees['titre'], $donnees['contenu'], $donnees['yaw'], $donnees['pitch'])) {
            return null;
        }
        if (!is_numeric($donnees['yaw']) || !is_numeric($donnees['pitch'])) {
            return null;
        }
        $titre = trim((string) $donnees['titre']);
        $contenu = trim((string) $donnees['contenu']);
        $yaw = (float) $donnees['yaw'];
        $pitch = (float) $donnees['pitch'];
        if (mb_strlen($titre) < 2 || mb_strlen($titre) > 120 || mb_strlen($contenu) < 5 || mb_strlen($contenu) > 500) {
            return null;
        }
        if (abs($yaw) > 2 * M_PI || abs($pitch) > M_PI_2) {
            return null;
        }

        return ['titre' => $titre, 'contenu' => $contenu, 'yaw' => $yaw, 'pitch' => $pitch];
    }

    public static function encoderPoint(string $titre, string $contenu, float $yaw, float $pitch): string
    {
        return json_encode(
            ['titre' => trim($titre), 'contenu' => trim($contenu), 'yaw' => round($yaw, 4), 'pitch' => round($pitch, 4)],
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(bool $vuePublique = true): array
    {
        $donnees = [
            'id'              => $this->id,
            'id_salle'        => $this->idSalle,
            'nom_salle'       => $this->nomSalle,
            'champ'           => $this->champ,
            'champ_libelle'   => self::CHAMPS[$this->champ] ?? $this->champ,
            'valeur_proposee' => $this->valeurProposee,
            'point_propose'   => $this->pointInfo(),
            'etat'            => $this->etat->value,
            'etat_libelle'    => $this->etat->libelle(),
            'cree_le'         => $this->creeLe->format(\DateTimeInterface::ATOM),
            'traitee_le'      => $this->traiteeLe?->format(\DateTimeInterface::ATOM),
            'motif'           => $this->etat === EtatDemande::REFUSEE ? $this->motif : null,
        ];
        if (!$vuePublique) {
            $donnees += [
                'nom'            => $this->nom,
                'statut_auteur'  => $this->statutAuteur,
                'valeur_retenue' => $this->valeurRetenue,
                'id_admin'       => $this->idAdmin,
                'motif'          => $this->motif,
            ];
        }

        return $donnees;
    }

    /** @param array<string, mixed> $ligne */
    public static function depuisLigne(array $ligne): self
    {
        $d = new self(
            (int) $ligne['id'],
            (int) $ligne['id_salle'],
            (string) $ligne['nom'],
            null,
            (string) $ligne['statut_auteur'],
            (string) $ligne['champ'],
            (string) $ligne['valeur_proposee'],
            new \DateTime((string) $ligne['cree_le']),
        );
        $d->valeurRetenue = $ligne['valeur_retenue'] ?? null;
        $d->etat = EtatDemande::from((string) $ligne['etat']);
        $d->idAdmin = isset($ligne['id_admin']) ? (int) $ligne['id_admin'] : null;
        $d->traiteeLe = !empty($ligne['traitee_le']) ? new \DateTime((string) $ligne['traitee_le']) : null;
        $d->motif = $ligne['motif'] ?? null;
        $d->nomSalle = isset($ligne['nom_salle']) ? (string) $ligne['nom_salle'] : null;

        return $d;
    }

    private function exigerEnAttente(): void
    {
        if ($this->etat !== EtatDemande::EN_ATTENTE) {
            throw new \DomainException('Cette demande a déjà été traitée.');
        }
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

    public function getNom(): string
    {
        return $this->nom;
    }

    public function setNom(string $nom): void
    {
        $this->nom = Commentaire::normaliserPseudo($nom);
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): void
    {
        $this->email = null;
    }

    public function getStatutAuteur(): string
    {
        return $this->statutAuteur;
    }

    public function setStatutAuteur(string $statutAuteur): void
    {
        $this->statutAuteur = trim($statutAuteur);
    }

    public function getChamp(): string
    {
        return $this->champ;
    }

    public function setChamp(string $champ): void
    {
        $this->champ = trim($champ);
    }

    public function getValeurProposee(): string
    {
        return $this->valeurProposee;
    }

    public function setValeurProposee(string $valeurProposee): void
    {
        $this->valeurProposee = Commentaire::normaliserTexte($valeurProposee);
    }

    public function getValeurRetenue(): ?string
    {
        return $this->valeurRetenue;
    }

    public function setValeurRetenue(?string $valeurRetenue): void
    {
        $this->valeurRetenue = $valeurRetenue;
    }

    public function getEtat(): EtatDemande
    {
        return $this->etat;
    }

    public function setEtat(EtatDemande $etat): void
    {
        $this->etat = $etat;
    }

    public function getIdAdmin(): ?int
    {
        return $this->idAdmin;
    }

    public function setIdAdmin(?int $idAdmin): void
    {
        $this->idAdmin = $idAdmin;
    }

    public function getCreeLe(): \DateTime
    {
        return $this->creeLe;
    }

    public function setCreeLe(\DateTime $creeLe): void
    {
        $this->creeLe = $creeLe;
    }

    public function getTraiteeLe(): ?\DateTime
    {
        return $this->traiteeLe;
    }

    public function setTraiteeLe(?\DateTime $traiteeLe): void
    {
        $this->traiteeLe = $traiteeLe;
    }

    public function getMotif(): ?string
    {
        return $this->motif;
    }

    public function setMotif(?string $motif): void
    {
        $this->motif = $motif === null ? null : mb_substr(trim($motif), 0, 600);
    }

    public function getNomSalle(): ?string
    {
        return $this->nomSalle;
    }
}
