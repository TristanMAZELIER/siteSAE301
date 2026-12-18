<?php

declare(strict_types=1);

namespace App\Model;

use App\Model\Enum\EtatContribution;
use App\Model\Enum\TypeContribution;


class Commentaire
{
    public const PSEUDO_DEFAUT = 'Anonyme';
    public const LONGUEUR_MIN = 5;
    public const LONGUEUR_MAX = 500;
    public const PSEUDO_MAX = 30;
    public const STATUTS_AUTEUR = [
        'Futur·e étudiant·e',
        'Étudiant·e',
        'Parent ou proche',
        'Personnel de l’IUT',
        'Autre',
    ];

    private ?int $id;
    private int $idSalle;
    private string $nomAuteur;
    private string $statutAuteur;
    private string $contenu;
    private \DateTime $creeLe;
    private TypeContribution $type;
    private EtatContribution $etat = EtatContribution::EN_ATTENTE;
    private ?string $motif = null;
    private ?string $reponse = null;
    private ?\DateTime $reponduLe = null;
    private ?\DateTime $modereLe = null;
    private ?int $idAdmin = null;
    private ?string $nomSalle = null;

    public function __construct(
        ?int $id,
        int $idSalle,
        string $nomAuteur,
        string $statutAuteur,
        string $contenu,
        ?\DateTime $creeLe = null,
        TypeContribution $type = TypeContribution::COMMENTAIRE,
    ) {
        $this->id = $id;
        $this->idSalle = $idSalle;
        $this->nomAuteur = self::normaliserPseudo($nomAuteur);
        $this->statutAuteur = trim($statutAuteur);
        $this->contenu = self::normaliserTexte($contenu);
        $this->creeLe = $creeLe ?? new \DateTime();
        $this->type = $type;
    }

    /**
     * @return array<string, string>
     */
    public function valider(): array
    {
        $erreurs = [];
        $longueur = mb_strlen($this->contenu);
        if ($longueur < self::LONGUEUR_MIN || $longueur > self::LONGUEUR_MAX) {
            $erreurs['contenu'] = sprintf('Le message doit contenir entre %d et %d caractères (actuellement %d).', self::LONGUEUR_MIN, self::LONGUEUR_MAX, $longueur);
        }
        if (mb_strlen($this->nomAuteur) > self::PSEUDO_MAX) {
            $erreurs['nom_auteur'] = 'Le pseudo ne doit pas dépasser 30 caractères.';
        }
        if (!in_array($this->statutAuteur, self::STATUTS_AUTEUR, true)) {
            $erreurs['statut_auteur'] = 'Choisis ton profil dans la liste.';
        }
        if ($this->idSalle <= 0) {
            $erreurs['id_salle'] = 'Le lieu concerné est inconnu.';
        }

        return $erreurs;
    }

    public function estPublic(): bool
    {
        return $this->etat === EtatContribution::VALIDEE && $this->type->estPubliable();
    }

    public function approuver(Administrateur $a): void
    {
        $this->exigerEnAttente();
        if ($this->type === TypeContribution::SIGNALEMENT) {
            throw new \DomainException('Un signalement n’est jamais publié : marquez-le comme traité (RG13).');
        }
        $this->etat = EtatContribution::VALIDEE;
        $this->tracer($a);
    }

    public function publierAutomatiquement(): void
    {
        $this->exigerEnAttente();
        if (!$this->type->estPubliable()) {
            throw new \DomainException('Un signalement n’est jamais publié.');
        }
        $this->etat = EtatContribution::VALIDEE;
        $this->modereLe = new \DateTime();
        $this->idAdmin = null;
    }

    public function estPublieeAutomatiquement(): bool
    {
        return $this->etat === EtatContribution::VALIDEE && $this->idAdmin === null && $this->modereLe !== null;
    }

    public function refuser(Administrateur $a, string $motif): void
    {
        $this->exigerEnAttente();
        $motif = trim($motif);
        if (mb_strlen($motif) < 3) {
            throw new \DomainException('Le motif de refus est obligatoire.');
        }
        $this->motif = mb_substr($motif, 0, 600);
        $this->etat = EtatContribution::REFUSEE;
        $this->tracer($a);
    }

    public function marquerTraite(Administrateur $a): void
    {
        $this->exigerEnAttente();
        if ($this->type !== TypeContribution::SIGNALEMENT) {
            throw new \DomainException('Seul un signalement peut être marqué comme traité.');
        }
        $this->etat = EtatContribution::TRAITEE;
        $this->tracer($a);
    }

    public function repondre(Administrateur $a, string $reponse): void
    {
        if ($this->type !== TypeContribution::QUESTION) {
            throw new \DomainException('Seules les questions peuvent recevoir une réponse.');
        }
        if ($this->etat !== EtatContribution::VALIDEE) {
            throw new \DomainException('La question doit être validée avant de recevoir une réponse.');
        }
        $reponse = self::normaliserTexte($reponse);
        if (mb_strlen($reponse) < 2 || mb_strlen($reponse) > 2000) {
            throw new \DomainException('La réponse doit contenir entre 2 et 2000 caractères.');
        }
        $this->reponse = $reponse;
        $this->reponduLe = new \DateTime();
        $this->idAdmin = $a->getId();
    }

    public function corrigerContenu(string $contenu): void
    {
        $this->exigerEnAttente();
        $this->contenu = self::normaliserTexte($contenu);
    }

    public function annulerModeration(int $delaiSecondes): void
    {
        if ($this->etat === EtatContribution::EN_ATTENTE || $this->modereLe === null) {
            throw new \DomainException('Aucune décision à annuler.');
        }
        if ((new \DateTime())->getTimestamp() - $this->modereLe->getTimestamp() > $delaiSecondes) {
            throw new \DomainException('Le délai d’annulation est dépassé.');
        }
        $this->etat = EtatContribution::EN_ATTENTE;
        $this->motif = null;
        $this->modereLe = null;
        $this->idAdmin = null;
    }

    /** @return array<string, mixed> */
    public function toArray(bool $vuePublique = true): array
    {
        $donnees = [
            'id'            => $this->id,
            'id_salle'      => $this->idSalle,
            'nom_salle'     => $this->nomSalle,
            'nom_auteur'    => $this->nomAuteur,
            'statut_auteur' => $this->statutAuteur,
            'contenu'       => $this->contenu,
            'cree_le'       => $this->creeLe->format(\DateTimeInterface::ATOM),
            'type'          => $this->type->value,
            'type_libelle'  => $this->type->libelle(),
            'reponse'       => $this->reponse,
            'repondu_le'    => $this->reponduLe?->format(\DateTimeInterface::ATOM),
        ];
        if (!$vuePublique) {
            $donnees += [
                'etat'         => $this->etat->value,
                'etat_libelle' => $this->etat->libelle(),
                'motif'        => $this->motif,
                'modere_le'    => $this->modereLe?->format(\DateTimeInterface::ATOM),
                'id_admin'     => $this->idAdmin,
            ];
        }

        return $donnees;
    }

    /** @param array<string, mixed> $ligne */
    public static function depuisLigne(array $ligne): self
    {
        $c = new self(
            (int) $ligne['id'],
            (int) $ligne['id_salle'],
            (string) $ligne['nom_auteur'],
            (string) $ligne['statut_auteur'],
            (string) $ligne['contenu'],
            new \DateTime((string) $ligne['cree_le']),
            TypeContribution::from((string) $ligne['type']),
        );
        $c->etat = EtatContribution::from((string) $ligne['etat']);
        $c->motif = $ligne['motif'] ?? null;
        $c->reponse = $ligne['reponse'] ?? null;
        $c->reponduLe = !empty($ligne['repondu_le']) ? new \DateTime((string) $ligne['repondu_le']) : null;
        $c->modereLe = !empty($ligne['modere_le']) ? new \DateTime((string) $ligne['modere_le']) : null;
        $c->idAdmin = isset($ligne['id_admin']) ? (int) $ligne['id_admin'] : null;
        $c->nomSalle = isset($ligne['nom_salle']) ? (string) $ligne['nom_salle'] : null;

        return $c;
    }

    public static function normaliserPseudo(string $pseudo): string
    {
        $pseudo = trim((string) preg_replace('/[\p{C}<>]+/u', '', $pseudo));

        return $pseudo === '' ? self::PSEUDO_DEFAUT : $pseudo;
    }

    public static function normaliserTexte(string $texte): string
    {
        $texte = str_replace(["\r\n", "\r"], "\n", $texte);
        $texte = (string) preg_replace('/[^\P{C}\n]+/u', '', $texte);

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $texte));
    }

    private function exigerEnAttente(): void
    {
        if ($this->etat !== EtatContribution::EN_ATTENTE) {
            throw new \DomainException('Cette contribution a déjà été traitée.');
        }
    }

    private function tracer(Administrateur $a): void
    {
        $this->modereLe = new \DateTime();
        $this->idAdmin = $a->getId();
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

    public function getNomAuteur(): string
    {
        return $this->nomAuteur;
    }

    public function setNomAuteur(string $nomAuteur): void
    {
        $this->nomAuteur = self::normaliserPseudo($nomAuteur);
    }

    public function getStatutAuteur(): string
    {
        return $this->statutAuteur;
    }

    public function setStatutAuteur(string $statutAuteur): void
    {
        $this->statutAuteur = trim($statutAuteur);
    }

    public function getContenu(): string
    {
        return $this->contenu;
    }

    public function setContenu(string $contenu): void
    {
        $this->contenu = self::normaliserTexte($contenu);
    }

    public function getCreeLe(): \DateTime
    {
        return $this->creeLe;
    }

    public function setCreeLe(\DateTime $creeLe): void
    {
        $this->creeLe = $creeLe;
    }

    public function getType(): TypeContribution
    {
        return $this->type;
    }

    public function setType(TypeContribution $type): void
    {
        $this->type = $type;
    }

    public function getEtat(): EtatContribution
    {
        return $this->etat;
    }

    public function setEtat(EtatContribution $etat): void
    {
        $this->etat = $etat;
    }

    public function getMotif(): ?string
    {
        return $this->motif;
    }

    public function setMotif(?string $motif): void
    {
        $this->motif = $motif;
    }

    public function getReponse(): ?string
    {
        return $this->reponse;
    }

    public function setReponse(?string $reponse): void
    {
        $this->reponse = $reponse;
    }

    public function getReponduLe(): ?\DateTime
    {
        return $this->reponduLe;
    }

    public function setReponduLe(?\DateTime $reponduLe): void
    {
        $this->reponduLe = $reponduLe;
    }

    public function getModereLe(): ?\DateTime
    {
        return $this->modereLe;
    }

    public function setModereLe(?\DateTime $modereLe): void
    {
        $this->modereLe = $modereLe;
    }

    public function getIdAdmin(): ?int
    {
        return $this->idAdmin;
    }

    public function setIdAdmin(?int $idAdmin): void
    {
        $this->idAdmin = $idAdmin;
    }

    public function getNomSalle(): ?string
    {
        return $this->nomSalle;
    }
}
