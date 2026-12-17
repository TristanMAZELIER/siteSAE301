<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Core\Request;
use App\Core\Response;
use App\Model\Commentaire;
use App\Repository\CommentaireRepository;
use App\Service\ContributionService;


final class CommentaireApiController extends ApiController
{
    private const PAR_PAGE = 20;

    protected function traiter(Request $requete): Response
    {
        $service = new ContributionService();
        if ($requete->methode() === 'GET') {
            if ($requete->texte('action') === 'miennes') {
                return self::ok($service->miennes());
            }
            $repository = new CommentaireRepository();
            $page = max(1, (int) $requete->entier('page', 1));
            $type = in_array($requete->texte('type'), ['commentaire', 'question'], true) ? $requete->texte('type') : null;
            $resultat = $repository->publies(['type' => $type, 'id_salle' => $requete->entier('salle')], self::PAR_PAGE, ($page - 1) * self::PAR_PAGE);

            return self::ok([
                'contributions' => array_map(static fn (Commentaire $c): array => $c->toArray(true), $resultat['elements']),
                'total'         => $resultat['total'],
                'page'          => $page,
                'pages'         => (int) max(1, ceil($resultat['total'] / self::PAR_PAGE)),
                'restantes'     => $service->restantes(),
            ]);
        }
        if ($requete->methode() !== 'POST') {
            throw self::methodeNonAutorisee();
        }
        $this->exigerCsrf($requete);
        $donnees = $requete->corps();
        if ($service->estPiege($donnees)) {
            return self::ok(['message' => $service->messagePiege($donnees), 'publiee' => null, 'restantes' => $service->restantes()], 201);
        }
        $commentaire = $service->creerCommentaire($donnees);

        return self::ok([
            'message'      => ContributionService::messageMerci($commentaire->getType()->value, $commentaire->estPublic()),
            'contribution' => $commentaire->toArray(false),
            'publiee'      => $commentaire->estPublic() ? $commentaire->toArray(true) : null,
            'restantes'    => $service->restantes(),
        ], 201);
    }
}
