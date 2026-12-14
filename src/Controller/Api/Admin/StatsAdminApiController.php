<?php

declare(strict_types=1);

namespace App\Controller\Api\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Model\Administrateur;
use App\Model\Enum\Role;
use App\Repository\StatistiqueRepository;


final class StatsAdminApiController extends AdminApiController
{
    public const PERIODES = [7, 30, 90, 365];

    protected function roles(): array
    {
        return [Role::ADMIN, Role::MODERATEUR];
    }

    protected function executer(Request $requete, Administrateur $admin): Response
    {
        if ($requete->methode() !== 'GET') {
            throw self::methodeNonAutorisee();
        }
        $periode = in_array($requete->entier('periode'), self::PERIODES, true) ? (int) $requete->entier('periode') : 30;
        $stats = new StatistiqueRepository();
        $idFormation = $requete->entier('formation');

        return self::ok([
            'periode'       => $periode,
            'indicateurs'   => $stats->indicateurs($periode),
            'par_jour'      => $stats->parJour(min($periode, 90)),
            'par_formation' => $stats->parFormation($periode),
            'par_duree'     => $stats->parDuree($periode),
            'par_etape'     => $idFormation !== null ? $stats->parEtape($idFormation, $periode) : [],
            'lieux'         => $stats->lieuxPopulaires($periode),
            'contributions' => $stats->contributions(),
            'sessions'      => $stats->dernieresVisites(),
        ]);
    }
}
