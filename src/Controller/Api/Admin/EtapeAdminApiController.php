<?php

declare(strict_types=1);

namespace App\Controller\Api\Admin;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Model\Administrateur;
use App\Repository\FormationRepository;
use App\Service\PublicationService;


final class EtapeAdminApiController extends AdminApiController
{
    protected function executer(Request $requete, Administrateur $admin): Response
    {
        $formation = (new FormationRepository())->trouver((int) $requete->entier('formation', 0))
            ?? throw HttpException::introuvable('Formation introuvable.');
        $service = new PublicationService();

        switch ($requete->methode()) {
            case 'GET':
                return self::ok($service->etat($formation));
            case 'PUT':
                $etapes = $requete->input('etapes', []);
                if (!is_array($etapes)) {
                    throw HttpException::validation(['etapes' => 'Liste d’étapes invalide.']);
                }

                return self::ok($service->enregistrerBrouillon($formation, array_values($etapes), $admin));
            case 'POST':
                if ($requete->texte('action') !== 'publier') {
                    throw new HttpException(400, 'Action inconnue.');
                }
                $resultat = $service->publier($formation);
                if (!$resultat['ok']) {
                    return Response::json([
                        'ok'           => false,
                        'message'      => 'Publication impossible : corrigez les points bloquants.',
                        'verification' => $resultat['verification'],
                    ], 422);
                }

                return self::ok([
                    'message' => sprintf('Le parcours « %s » est en ligne (%d étapes).', $formation->getNom(), $resultat['nb_etapes']),
                ] + $service->etat((new FormationRepository())->trouver((int) $formation->getId()) ?? $formation));
            case 'DELETE':
                $service->abandonnerBrouillon($formation);

                return self::ok(['message' => 'Brouillon abandonné : le parcours publié est rétabli.'] + $service->etat($formation));
            default:
                throw self::methodeNonAutorisee();
        }
    }
}
