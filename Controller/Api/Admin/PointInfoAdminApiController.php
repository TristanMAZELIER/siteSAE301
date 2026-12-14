<?php

declare(strict_types=1);

namespace App\Controller\Api\Admin;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Model\Administrateur;
use App\Model\PointInfo;
use App\Repository\PointInfoRepository;
use App\Repository\SalleRepository;


final class PointInfoAdminApiController extends AdminApiController
{
    protected function executer(Request $requete, Administrateur $admin): Response
    {
        $points = new PointInfoRepository();

        return match ($requete->methode()) {
            'GET'    => self::ok(['points' => array_map(static fn (PointInfo $p): array => $p->toArray(), $points->parSalle((int) $requete->entier('salle', 0)))]),
            'POST'   => $this->enregistrer($requete, $points, null),
            'PUT'    => $this->enregistrer($requete, $points, $points->trouver((int) $requete->entier('id', 0)) ?? throw HttpException::introuvable('Point introuvable.')),
            'DELETE' => $this->supprimer($requete, $points),
            default  => throw self::methodeNonAutorisee(),
        };
    }

    private function enregistrer(Request $requete, PointInfoRepository $points, ?PointInfo $point): Response
    {
        $idSalle = $point?->getIdSalle() ?? (int) $requete->entier('id_salle', 0);
        if ((new SalleRepository())->trouver($idSalle) === null) {
            throw HttpException::validation(['id_salle' => 'Lieu introuvable.']);
        }
        $yaw = $requete->param('yaw', $point?->getYaw());
        $pitch = $requete->param('pitch', $point?->getPitch());
        if (!is_numeric($yaw) || !is_numeric($pitch)) {
            throw HttpException::validation(['position' => 'Cliquez sur le panorama pour placer le point.']);
        }
        $nouveau = new PointInfo(
            $point?->getId(),
            $idSalle,
            $requete->texte('titre', $point?->getTitre() ?? ''),
            $requete->texte('contenu', $point?->getContenu() ?? ''),
            (float) $yaw,
            (float) $pitch,
        );
        $erreurs = $nouveau->valider();
        if ($erreurs !== []) {
            throw HttpException::validation($erreurs);
        }
        $points->enregistrer($nouveau);

        return self::ok(['point' => $nouveau->toArray()], $point === null ? 201 : 200);
    }

    private function supprimer(Request $requete, PointInfoRepository $points): Response
    {
        $point = $points->trouver((int) $requete->entier('id', 0)) ?? throw HttpException::introuvable('Point introuvable.');
        $points->supprimer((int) $point->getId());

        return self::ok(['message' => 'Point d’information supprimé.']);
    }
}
