<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Model\Enum\DureeVisite;
use App\Repository\FormationRepository;
use App\Repository\SalleRepository;
use App\Service\LieuService;
use App\Service\VisiteService;


final class SalleApiController extends ApiController
{
    protected function traiter(Request $requete): Response
    {
        if ($requete->methode() !== 'GET') {
            throw self::methodeNonAutorisee();
        }
        $id = $requete->entier('id');

        return $id === null ? $this->liste($requete) : $this->detail($id, $requete);
    }

    private function liste(Request $requete): Response
    {
        $lieux = (new LieuService())->lieuxDuPlan($requete->booleen('pmr'));
        $etage = $requete->entier('etage');
        if ($etage !== null) {
            $lieux = array_values(array_filter($lieux, static fn (array $l): bool => $l['etage'] === $etage));
        }

        return self::ok(['salles' => $lieux, 'niveaux' => self::niveaux()]);
    }

    private function detail(int $id, Request $requete): Response
    {
        $salles = new SalleRepository();
        $salle = $salles->trouver($id);
        if ($salle === null) {
            throw HttpException::introuvable('Ce lieu n’existe pas.');
        }

        $visite = (new VisiteService())->courante();
        $idFormation = $visite !== null ? $visite->getIdFormation() : $requete->entier('formation');
        $pmr = $visite?->isPmr() ?? $requete->booleen('pmr');
        $duree = $visite?->getDuree() ?? (DureeVisite::tryFrom($requete->texte('duree')) ?? DureeVisite::LIBRE);

        if ($pmr && !$salle->isAccessiblePmr()) {
            throw new HttpException(403, 'Ce lieu n’est pas accessible en fauteuil roulant : il est masqué dans le parcours adapté.');
        }
        $formation = $idFormation !== null ? (new FormationRepository())->trouver($idFormation) : null;

        return self::ok((new LieuService($salles))->detail($salle, $formation, $duree, $pmr));
    }

    /** @return list<array<string, mixed>> */
    public static function niveaux(): array
    {
        return LieuService::niveaux();
    }
}
