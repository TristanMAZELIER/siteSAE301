<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Model\Enum\DureeVisite;
use App\Repository\FormationRepository;
use App\Service\ParcoursService;


final class ParcoursApiController extends ApiController
{
    protected function traiter(Request $requete): Response
    {
        if ($requete->methode() !== 'GET') {
            throw self::methodeNonAutorisee();
        }
        $formations = new FormationRepository();
        $idFormation = $requete->entier('formation');
        if ($idFormation === null) {
            return self::ok(['formations' => (new ParcoursService())->catalogue($formations->toutes())]);
        }
        $formation = $formations->trouver($idFormation);
        if ($formation === null) {
            throw HttpException::introuvable('Formation inconnue.');
        }
        $duree = DureeVisite::tryFrom($requete->texte('duree', 'libre'));
        if ($duree === null) {
            throw HttpException::validation(['duree' => 'Durée inconnue.']);
        }

        return self::ok(['parcours' => (new ParcoursService())->generer($formation, $duree, $requete->booleen('pmr'))]);
    }
}
