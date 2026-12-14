<?php

declare(strict_types=1);

namespace App\Controller\Api\Admin;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Model\Administrateur;
use App\Repository\SalleRepository;


final class PlanAdminApiController extends AdminApiController
{
    protected function executer(Request $requete, Administrateur $admin): Response
    {
        if ($requete->methode() !== 'POST') {
            throw self::methodeNonAutorisee();
        }
        $salles = new SalleRepository();
        $salle = $salles->trouver((int) $requete->entier('id_salle', 0)) ?? throw HttpException::introuvable('Lieu introuvable.');
        if ($requete->booleen('retirer')) {
            $salles->mettreAJourPosition((int) $salle->getId(), null, null);

            return self::ok(['message' => 'Repère retiré du plan.']);
        }
        $x = $requete->param('plan_x');
        $y = $requete->param('plan_y');
        if (!is_numeric($x) || !is_numeric($y) || $x < 0 || $x > 100 || $y < 0 || $y > 100) {
            throw HttpException::validation(['position' => 'Position hors du plan.']);
        }
        $salles->mettreAJourPosition((int) $salle->getId(), (float) $x, (float) $y);

        return self::ok(['message' => sprintf('Position de « %s » enregistrée.', $salle->getNom()), 'plan_x' => round((float) $x, 2), 'plan_y' => round((float) $y, 2)]);
    }
}
