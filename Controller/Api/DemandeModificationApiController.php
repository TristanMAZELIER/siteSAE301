<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Core\Request;
use App\Core\Response;
use App\Model\DemandeModification;
use App\Service\ContributionService;


final class DemandeModificationApiController extends ApiController
{
    protected function traiter(Request $requete): Response
    {
        $service = new ContributionService();
        if ($requete->methode() === 'GET') {
            if ($requete->texte('action') === 'miennes') {
                return self::ok($service->miennes());
            }

            return self::ok(['champs' => DemandeModification::CHAMPS, 'restantes' => $service->restantes()]);
        }
        if ($requete->methode() !== 'POST') {
            throw self::methodeNonAutorisee();
        }
        $this->exigerCsrf($requete);
        $donnees = $requete->corps();
        if ($service->estPiege($donnees)) {
            return self::ok(['message' => ContributionService::messageMerci('demande'), 'restantes' => $service->restantes()], 201);
        }
        $demande = $service->creerDemande($donnees);

        return self::ok([
            'message'   => ContributionService::messageMerci('demande'),
            'demande'   => $demande->toArray(true),
            'restantes' => $service->restantes(),
        ], 201);
    }
}
