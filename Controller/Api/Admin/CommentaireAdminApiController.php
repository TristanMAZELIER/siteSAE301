<?php

declare(strict_types=1);

namespace App\Controller\Api\Admin;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Model\Administrateur;
use App\Model\Commentaire;
use App\Model\Enum\Role;
use App\Repository\CommentaireRepository;
use App\Service\ModerationService;


final class CommentaireAdminApiController extends AdminApiController
{
    protected function roles(): array
    {
        return [Role::ADMIN, Role::MODERATEUR];
    }

    protected function executer(Request $requete, Administrateur $admin): Response
    {
        $service = new ModerationService();
        if ($requete->methode() === 'GET') {
            $repository = new CommentaireRepository();
            $file = $repository->file([
                'etat' => in_array($requete->texte('etat'), ['en_attente', 'validee', 'refusee', 'traitee'], true) ? $requete->texte('etat') : 'en_attente',
                'type' => in_array($requete->texte('type'), ['commentaire', 'question', 'signalement'], true) ? $requete->texte('type') : null,
            ]);

            return self::ok([
                'contributions' => array_map(static fn (Commentaire $c): array => $c->toArray(false) + ['controles' => $service->controles($c)], $file),
                'compteurs'     => $repository->compterParEtat(),
                'motifs'        => ModerationService::MOTIFS,
            ]);
        }
        if ($requete->methode() === 'DELETE') {
            $service->supprimer((int) $requete->entier('id', 0));

            return self::ok(['message' => 'Contribution supprimée.']);
        }
        if ($requete->methode() !== 'POST') {
            throw self::methodeNonAutorisee();
        }
        $id = (int) $requete->entier('id', 0);
        [$commentaire, $message] = match ($requete->texte('action')) {
            'valider'  => [$service->approuver($id, $admin, $requete->param('contenu') !== null ? $requete->texte('contenu') : null), 'Contribution validée et publiée le ' . format_date(new \DateTimeImmutable()) . '.'],
            'refuser'  => [$service->refuser($id, $admin, $requete->texte('motif'), $requete->texte('message')), 'Contribution refusée : l’auteur verra le motif.'],
            'traiter'  => [$service->traiter($id, $admin), 'Signalement marqué comme traité.'],
            'repondre' => [$service->repondre($id, $admin, $requete->texte('reponse')), 'Réponse publiée sous la question.'],
            'annuler'  => [$service->annuler($id), 'Décision annulée : la contribution est de nouveau en attente.'],
            default    => throw new HttpException(400, 'Action inconnue.'),
        };

        return self::ok(['message' => $message, 'contribution' => $commentaire->toArray(false), 'en_attente' => (new CommentaireRepository())->compterEnAttente()]);
    }
}
