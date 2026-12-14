<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Core\Response;
use App\Model\Enum\Role;
use App\Model\Formation;
use App\Repository\CommentaireRepository;
use App\Repository\DemandeModificationRepository;
use App\Repository\FormationRepository;
use App\Repository\SalleRepository;
use App\Repository\StatistiqueRepository;
use App\Service\MediaService;


final class TableauDeBordController extends AdminController
{
    protected function roles(string $action): array
    {
        return [Role::ADMIN, Role::MODERATEUR];
    }

    public function index(): Response
    {
        $commentaires = new CommentaireRepository();
        $demandes = new DemandeModificationRepository();
        $stats = new StatistiqueRepository();
        $estAdmin = $this->admin !== null && $this->admin->estAdmin();

        $aTraiter = [
            'contributions' => $commentaires->compterEnAttente(),
            'signalements'  => $commentaires->compterSignalementsEnAttente(),
            'demandes'      => $demandes->compterEnAttente(),
            'brouillons'    => [],
            'sans_photo'    => 0,
            'photos_a_deposer' => 0,
        ];
        if ($estAdmin) {
            $aTraiter['brouillons'] = array_values(array_filter(
                (new FormationRepository())->toutes(),
                static fn (Formation $f): bool => $f->getBrouillon() !== null,
            ));
            $medias = new MediaService();
            foreach ((new SalleRepository())->tous() as $salle) {
                if ($salle->getPanorama() === '') {
                    $aTraiter['sans_photo']++;
                } elseif (!$medias->panorama($salle)['disponible']) {
                    $aTraiter['photos_a_deposer']++;
                }
            }
        }

        return $this->rendre('admin/tableau-de-bord', [
            'page'           => 'tableau-de-bord',
            'titre'          => self::titre('Tableau de bord'),
            'a_traiter'      => $aTraiter,
            'est_admin'      => $estAdmin,
            'indicateurs'    => $stats->indicateurs(30),
            'par_jour'       => $stats->parJour(14),
            'plus_anciennes' => $commentaires->file(['etat' => 'en_attente'], 4),
            'historique'     => $commentaires->historique(6),
            'styles'         => ['admin.css'],
            'scripts'        => ['admin/admin.js'],
        ]);
    }
}
