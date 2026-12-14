<?php

declare(strict_types=1);

namespace App\Controller\Api\Admin;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Model\Administrateur;
use App\Model\DemandeModification;
use App\Model\Enum\Role;
use App\Repository\DemandeModificationRepository;
use App\Service\DemandeService;
use App\Service\ModerationService;


final class DemandeAdminApiController extends AdminApiController
{
    protected function roles(): array
    {
        return [Role::ADMIN, Role::MODERATEUR];
    }

    protected function executer(Request $requete, Administrateur $admin): Response
    {
        $service = new DemandeService();
        $repository = new DemandeModificationRepository();
        if ($requete->methode() === 'GET') {
            $etat = in_array($requete->texte('etat'), ['en_attente', 'acceptee', 'refusee'], true) ? $requete->texte('etat') : 'en_attente';

            return self::ok([
                'demandes'  => array_map(static fn (DemandeModification $d): array => $d->toArray(false) + [
                    'valeur_actuelle' => $service->valeurActuelle($d),
                    'controles'       => $service->controles($d),
                ], $repository->parEtat($etat)),
                'compteurs' => $repository->compterParEtat(),
                'motifs'    => ModerationService::MOTIFS,
            ]);
        }
        if ($requete->methode() !== 'POST') {
            throw self::methodeNonAutorisee();
        }
        $id = (int) $requete->entier('id', 0);
        $valeur = $requete->param('valeur_retenue', '');
        $valeur = is_array($valeur) ? (string) json_encode($valeur, JSON_UNESCAPED_UNICODE) : (string) $valeur;
        $demande = match ($requete->texte('action')) {
            'accepter' => $service->accepter($id, $admin, $valeur),
            'refuser'  => $service->refuser($id, $admin, $requete->texte('motif'), $requete->texte('message')),
            'annuler'  => $service->annuler($id),
            default    => throw new HttpException(400, 'Action inconnue.'),
        };

        return self::ok([
            'message' => match ($demande->getEtat()->value) {
                'acceptee' => 'Demande acceptée : la modification est en ligne depuis le ' . format_date(new \DateTimeImmutable()) . '.',
                'refusee'  => 'Demande refusée : l’auteur verra le motif.',
                default    => 'Décision annulée : la demande est de nouveau en attente.',
            },
            'demande'    => $demande->toArray(false),
            'en_attente' => $repository->compterParEtat()['en_attente'] ?? 0,
        ]);
    }
}
