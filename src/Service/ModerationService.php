<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Config;
use App\Core\HttpException;
use App\Model\Administrateur;
use App\Model\Commentaire;
use App\Model\Enum\TypeContribution;
use App\Repository\CommentaireRepository;

final class ModerationService
{
    public const MOTIFS = [
        'Hors sujet',
        'Propos inappropriés',
        'Information inexacte',
        'Doublon d’une contribution existante',
        'Données personnelles',
        'Autre',
    ];

    private CommentaireRepository $commentaires;
    private ControleContenu $controle;

    public function __construct(?CommentaireRepository $commentaires = null, ?ControleContenu $controle = null)
    {
        $this->commentaires = $commentaires ?? new CommentaireRepository();
        $this->controle = $controle ?? new ControleContenu();
    }

    public function approuver(int $id, Administrateur $admin, ?string $contenuCorrige = null): Commentaire
    {
        $commentaire = $this->charger($id);
        $this->appliquer(function () use ($commentaire, $admin, $contenuCorrige): void {
            if ($contenuCorrige !== null && trim($contenuCorrige) !== '' && trim($contenuCorrige) !== $commentaire->getContenu()) {
                $commentaire->corrigerContenu($contenuCorrige);
                $erreurs = $commentaire->valider();
                if (isset($erreurs['contenu'])) {
                    throw HttpException::validation(['contenu' => $erreurs['contenu']]);
                }
            }
            $commentaire->approuver($admin);
        });

        return $this->commentaires->enregistrer($commentaire);
    }

    public function refuser(int $id, Administrateur $admin, string $motif, string $message = ''): Commentaire
    {
        $motif = trim($motif);
        if (!in_array($motif, self::MOTIFS, true)) {
            throw HttpException::validation(['motif' => 'Choisissez un motif de refus.']);
        }
        $message = trim(Commentaire::normaliserTexte($message));
        $commentaire = $this->charger($id);
        $this->appliquer(static fn () => $commentaire->refuser($admin, $message === '' ? $motif : $motif . ' — ' . mb_substr($message, 0, 400)));

        return $this->commentaires->enregistrer($commentaire);
    }

    public function traiter(int $id, Administrateur $admin): Commentaire
    {
        $commentaire = $this->charger($id);
        $this->appliquer(static fn () => $commentaire->marquerTraite($admin));

        return $this->commentaires->enregistrer($commentaire);
    }

    public function repondre(int $id, Administrateur $admin, string $reponse): Commentaire
    {
        $commentaire = $this->charger($id);
        $this->appliquer(static fn () => $commentaire->repondre($admin, $reponse));

        return $this->commentaires->enregistrer($commentaire);
    }

    public function annuler(int $id): Commentaire
    {
        $commentaire = $this->charger($id);
        $delai = (int) Config::get('visite.delai_annulation', 15);
        $this->appliquer(static fn () => $commentaire->annulerModeration($delai));

        return $this->commentaires->enregistrer($commentaire);
    }

    public function supprimer(int $id): void
    {
        $this->charger($id);
        $this->commentaires->supprimer($id);
    }

    /** @return list<array{libelle: string, statut: string, detail: string}> */
    public function controles(Commentaire $commentaire): array
    {
        $controles = $this->controle->texte($commentaire->getContenu());
        if ($commentaire->getType() === TypeContribution::SIGNALEMENT) {
            $controles[] = [
                'libelle' => 'Signalement',
                'statut'  => 'a_verifier',
                'detail'  => 'Vérifiez le problème signalé sur la vue 360° du lieu, puis marquez-le comme traité.',
            ];
        }

        return $controles;
    }

    private function charger(int $id): Commentaire
    {
        $commentaire = $this->commentaires->trouver($id);
        if ($commentaire === null) {
            throw HttpException::introuvable('Contribution introuvable.');
        }

        return $commentaire;
    }

    private function appliquer(callable $action): void
    {
        try {
            $action();
        } catch (\DomainException $e) {
            throw new HttpException(409, $e->getMessage());
        }
    }
}
