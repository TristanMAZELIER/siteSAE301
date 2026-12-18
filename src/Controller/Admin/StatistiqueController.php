<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\Api\Admin\StatsAdminApiController;
use App\Core\Response;
use App\Model\Enum\Role;
use App\Model\Formation;
use App\Repository\FormationRepository;
use App\Repository\StatistiqueRepository;


final class StatistiqueController extends AdminController
{
    public const LIBELLES_PERIODES = [7 => '7 derniers jours', 30 => '30 derniers jours', 90 => '3 derniers mois', 365 => '12 derniers mois'];
    public const LIBELLES_DUREES = ['libre' => 'Visite libre', 'express_10' => 'Express 10 minutes', 'express_5' => 'Express 5 minutes'];

    protected function roles(string $action): array
    {
        return [Role::ADMIN, Role::MODERATEUR];
    }

    public function index(): Response
    {
        $periode = in_array($this->requete->entier('periode'), StatsAdminApiController::PERIODES, true) ? (int) $this->requete->entier('periode') : 30;
        $formations = array_values(array_filter(
            (new FormationRepository())->toutes(),
            static fn (Formation $f): bool => $f->getEtapes() !== [],
        ));
        $idFormation = $this->requete->entier('formation');
        $choisie = null;
        foreach ($formations as $formation) {
            if ($idFormation === null || $formation->getId() === $idFormation) {
                $choisie = $formation;
                break;
            }
        }
        $stats = new StatistiqueRepository();

        return $this->rendre('admin/statistiques', [
            'page'          => 'statistiques',
            'titre'         => self::titre('Statistiques'),
            'fil'           => [['libelle' => 'Statistiques']],
            'periode'       => $periode,
            'periodes'      => self::LIBELLES_PERIODES,
            'durees'        => self::LIBELLES_DUREES,
            'formations'    => $formations,
            'formation'     => $choisie,
            'indicateurs'   => $stats->indicateurs($periode),
            'par_jour'      => $stats->parJour(min($periode, 90)),
            'par_formation' => $stats->parFormation($periode),
            'par_duree'     => $stats->parDuree($periode),
            'par_etape'     => $choisie !== null ? $stats->parEtape((int) $choisie->getId(), $periode) : [],
            'lieux'         => $stats->lieuxPopulaires($periode),
            'contributions' => $stats->contributions(),
            'sessions'      => $stats->dernieresVisites(25),
            'styles'        => ['admin.css'],
            'scripts'       => ['admin/admin.js'],
        ]);
    }
}
