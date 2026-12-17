<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Config;
use App\Core\HttpException;
use App\Model\Commentaire;
use App\Model\DemandeModification;
use App\Model\Enum\TypeContribution;
use App\Repository\CommentaireRepository;
use App\Repository\DemandeModificationRepository;
use App\Repository\SalleRepository;


final class ContributionService
{
    public const CHAMP_PIEGE = 'site_web';
    private const CLE_SESSION = 'contributions';

    private CommentaireRepository $commentaires;
    private DemandeModificationRepository $demandes;
    private SalleRepository $salles;

    public function __construct(
        ?CommentaireRepository $commentaires = null,
        ?DemandeModificationRepository $demandes = null,
        ?SalleRepository $salles = null,
    ) {
        $this->commentaires = $commentaires ?? new CommentaireRepository();
        $this->demandes = $demandes ?? new DemandeModificationRepository();
        $this->salles = $salles ?? new SalleRepository();
    }

    public function quota(): int
    {
        return (int) Config::get('visite.quota_contributions', 3);
    }

    public function restantes(): int
    {
        return max(0, $this->quota() - count($this->envoyees()));
    }


    public static function messageMerci(string $type, bool $publiee = false): string
    {
        if ($publiee) {
            return $type === 'question'
                ? 'Merci ! Ta question est publiée : l’équipe y répondra dès que possible. Elle peut encore la retirer si elle ne respecte pas la charte.'
                : 'Merci ! Ton avis est publié. L’équipe peut encore le retirer s’il ne respecte pas la charte.';
        }
        $suivi = sprintf(
            ' Délai de modération : moins de %d heures. Tu peux suivre son état dans « Mes contributions ».',
            (int) Config::get('visite.delai_moderation_heures', 48),
        );

        return match ($type) {
            'question'    => 'Merci ! Ta question a bien été envoyée : elle sera publiée avec la réponse de l’équipe.' . $suivi,
            'signalement' => 'Merci ! Ton signalement a bien été transmis à l’équipe, qui va vérifier.' . $suivi,
            'demande'     => 'Merci ! Ta proposition a bien été envoyée : l’équipe va l’étudier.' . $suivi,
            default       => 'Merci ! Ton avis a bien été envoyé : il sera visible après validation par l’équipe.' . $suivi,
        };
    }


    public function publicationAutomatique(string $type, string $contenu, string $pseudo = ''): bool
    {
        $typeContribution = TypeContribution::tryFrom($type);
        if (!Config::get('visite.publication_automatique', false) || $typeContribution === null || !$typeContribution->estPubliable()) {
            return false;
        }
        $controle = new ControleContenu();

        return $controle->termeInterdit($contenu) === null && $controle->termeInterdit($pseudo) === null;
    }

    /**
     * @param array<string, mixed> $donnees
     */
    public function messagePiege(array $donnees): string
    {
        $type = (string) ($donnees['type'] ?? '');

        return self::messageMerci($type, $this->publicationAutomatique($type, (string) ($donnees['contenu'] ?? ''), (string) ($donnees['nom_auteur'] ?? '')));
    }

    /** @param array<string, mixed> $donnees */
    public function estPiege(array $donnees): bool
    {
        return trim((string) ($donnees[self::CHAMP_PIEGE] ?? '')) !== '';
    }

    /**
     * @param array<string, mixed> $donnees
     * @throws HttpException
     */
    public function creerCommentaire(array $donnees): Commentaire
    {
        $this->exigerQuota();
        $idSalle = (int) ($donnees['id_salle'] ?? 0);
        $this->exigerSalle($idSalle);
        $type = TypeContribution::tryFrom((string) ($donnees['type'] ?? '')) ?? null;
        $commentaire = new Commentaire(
            null,
            $idSalle,
            (string) ($donnees['nom_auteur'] ?? ''),
            (string) ($donnees['statut_auteur'] ?? ''),
            (string) ($donnees['contenu'] ?? ''),
            null,
            $type ?? TypeContribution::COMMENTAIRE,
        );
        $erreurs = $commentaire->valider();
        if ($type === null) {
            $erreurs['type'] = 'Choisis le type de contribution.';
        }
        if (!$this->consentementDonne($donnees)) {
            $erreurs['consentement'] = 'Merci d’accepter la charte de modération.';
        }
        if ($erreurs !== []) {
            throw HttpException::validation($erreurs);
        }
        if ($this->publicationAutomatique($commentaire->getType()->value, $commentaire->getContenu(), $commentaire->getNomAuteur())) {
            $commentaire->publierAutomatiquement();
        }
        $this->commentaires->enregistrer($commentaire);
        $this->memoriser('commentaire', (int) $commentaire->getId());

        return $commentaire;
    }

    /**
     * @param array<string, mixed> $donnees
     * @throws HttpException
     */
    public function creerDemande(array $donnees): DemandeModification
    {
        $this->exigerQuota();
        $idSalle = (int) ($donnees['id_salle'] ?? 0);
        $this->exigerSalle($idSalle);
        $champ = (string) ($donnees['champ'] ?? '');
        $valeur = (string) ($donnees['valeur_proposee'] ?? '');
        if ($champ === 'point_info') {
            $valeur = is_numeric($donnees['yaw'] ?? null) && is_numeric($donnees['pitch'] ?? null)
                ? DemandeModification::encoderPoint(
                    (string) ($donnees['titre'] ?? ''),
                    (string) ($donnees['contenu'] ?? ''),
                    (float) $donnees['yaw'],
                    (float) $donnees['pitch'],
                )
                : '';
        }
        $demande = new DemandeModification(
            null,
            $idSalle,
            (string) ($donnees['nom'] ?? ''),
            null,
            (string) ($donnees['statut_auteur'] ?? ''),
            $champ,
            $valeur,
        );
        $erreurs = $demande->valider();
        if (!$this->consentementDonne($donnees)) {
            $erreurs['consentement'] = 'Merci d’accepter la charte de modération.';
        }
        if ($erreurs !== []) {
            throw HttpException::validation($erreurs);
        }
        $this->demandes->enregistrer($demande);
        $this->memoriser('demande', (int) $demande->getId());

        return $demande;
    }

    /** @return array{commentaires: list<array<string, mixed>>, demandes: list<array<string, mixed>>, restantes: int} */
    public function miennes(): array
    {
        $ids = ['commentaire' => [], 'demande' => []];
        foreach ($this->envoyees() as $envoi) {
            $ids[$envoi['type']][] = (int) $envoi['id'];
        }
        $commentaires = array_map(static function (Commentaire $c): array {
            $donnees = $c->toArray(false);
            unset($donnees['id_admin']);

            return $donnees;
        }, $this->commentaires->parIds($ids['commentaire']));
        $demandes = array_map(
            static fn (DemandeModification $d): array => $d->toArray(true),
            $this->demandes->parIds($ids['demande']),
        );

        return ['commentaires' => $commentaires, 'demandes' => $demandes, 'restantes' => $this->restantes()];
    }

    /** @return list<array{type: string, id: int}> */
    private function envoyees(): array
    {
        $envois = $_SESSION[self::CLE_SESSION] ?? [];

        return is_array($envois) ? array_values($envois) : [];
    }

    private function memoriser(string $type, int $id): void
    {
        $envois = $this->envoyees();
        $envois[] = ['type' => $type, 'id' => $id];
        $_SESSION[self::CLE_SESSION] = $envois;
    }

    private function exigerQuota(): void
    {
        if ($this->restantes() <= 0) {
            throw new HttpException(429, sprintf('Tu as atteint la limite de %d contributions pour cette visite. Merci pour ta participation !', $this->quota()));
        }
    }

    private function exigerSalle(int $idSalle): void
    {
        if ($idSalle <= 0 || $this->salles->trouver($idSalle) === null) {
            throw HttpException::validation(['id_salle' => 'Le lieu concerné est introuvable.']);
        }
    }

    /** @param array<string, mixed> $donnees */
    private function consentementDonne(array $donnees): bool
    {
        return in_array($donnees['consentement'] ?? null, [true, 1, '1', 'on', 'true', 'oui'], true);
    }
}
