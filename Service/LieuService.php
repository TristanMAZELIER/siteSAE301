<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Config;
use App\Model\Commentaire;
use App\Model\Enum\DureeVisite;
use App\Model\Formation;
use App\Model\Lien;
use App\Model\PointInfo;
use App\Model\Salle;
use App\Repository\CommentaireRepository;
use App\Repository\LienRepository;
use App\Repository\PointInfoRepository;
use App\Repository\SalleRepository;
use App\Repository\VisiteRepository;


final class LieuService
{
    private SalleRepository $salles;
    private ParcoursService $parcours;

    public function __construct(?SalleRepository $salles = null)
    {
        $this->salles = $salles ?? new SalleRepository();
        $this->parcours = new ParcoursService($this->salles);
    }

    /**
     * @param array<string, mixed>|null $parcours parcours déjà généré (évite de le recalculer)
     * @return array<string, mixed>
     */
    public function detail(Salle $salle, ?Formation $formation, DureeVisite $duree, bool $pmr, ?array $parcours = null): array
    {
        $id = (int) $salle->getId();
        if ($formation !== null && $parcours === null) {
            $parcours = $this->parcours->generer($formation, $duree, $pmr);
        }
        $idsParcours = $parcours !== null
            ? array_map(static fn (array $e): int => (int) $e['id_salle'], $parcours['etapes'])
            : null;

        $liens = (new LienRepository())->parDepart($id);
        $cibles = $this->salles->parIds(array_map(static fn (Lien $l): int => $l->getIdArrivee(), $liens));
        $liensVisibles = $this->parcours->liensVisibles($salle, $liens, $cibles, $formation, $pmr, $idsParcours);

        $etape = null;
        if ($parcours !== null) {
            foreach ($parcours['etapes'] as $index => $e) {
                if ((int) $e['id_salle'] === $id) {
                    $etape = $e + ['index' => $index, 'total' => count($parcours['etapes'])];
                    break;
                }
            }
        }

        $medias = new MediaService();

        return [
            'salle'         => $salle->toArray() + ['niveau' => nom_niveau($salle->getEtage())],
            'panorama'      => $medias->panorama($salle),
            'video'         => $medias->video($salle),
            'liens'         => $liensVisibles,
            'points'        => array_map(static fn (PointInfo $p): array => $p->versMarqueur(), (new PointInfoRepository())->parSalle($id)),
            'etape'         => $etape,
            'contributions' => array_map(static fn (Commentaire $c): array => $c->toArray(true), (new CommentaireRepository())->publiesParSalle($id)),
        ];
    }

    /**
     * @param array<string, mixed> $parcours
     * @return list<int>
     */
    public function etapesVuesDuParcours(string $idVisite, array $parcours): array
    {
        $vues = array_map(static fn (array $e): int => (int) $e['id_salle'], (new VisiteRepository())->etapesVues($idVisite));
        $resultat = [];
        foreach ($parcours['etapes'] as $etape) {
            if (in_array((int) $etape['id_salle'], $vues, true)) {
                $resultat[] = (int) $etape['id_salle'];
            }
        }

        return $resultat;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function lieuxDuPlan(bool $pmr): array
    {
        $resultat = [];
        foreach ($this->salles->tous(['pmr' => $pmr]) as $s) {
            $resultat[] = [
                'id'             => $s->getId(),
                'nom'            => $s->getNom(),
                'type'           => $s->getType()->value,
                'departement'    => $s->getDepartement()->value,
                'etage'          => $s->getEtage(),
                'accessible_pmr' => $s->isAccessiblePmr(),
                'plan_x'         => $s->getPlanX(),
                'plan_y'         => $s->getPlanY(),
            ];
        }

        return $resultat;
    }

    /**
     * @return list<array{etage: int, nom: string, court: string, plan: string, largeur: int, hauteur: int}>
     */
    public static function niveaux(): array
    {
        $niveaux = [];
        foreach ((array) Config::get('niveaux', []) as $etage => $niveau) {
            $niveaux[] = [
                'etage'   => (int) $etage,
                'nom'     => (string) $niveau['nom'],
                'court'   => (string) $niveau['court'],
                'plan'    => asset((string) $niveau['plan']),
                'largeur' => (int) $niveau['largeur'],
                'hauteur' => (int) $niveau['hauteur'],
            ];
        }

        return $niveaux;
    }
}
