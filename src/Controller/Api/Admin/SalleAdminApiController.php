<?php

declare(strict_types=1);

namespace App\Controller\Api\Admin;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Model\Administrateur;
use App\Model\Enum\Departement;
use App\Model\Enum\TypeSalle;
use App\Model\Lien;
use App\Model\PointInfo;
use App\Model\Salle;
use App\Repository\LienRepository;
use App\Repository\PointInfoRepository;
use App\Repository\SalleRepository;
use App\Service\MediaService;


final class SalleAdminApiController extends AdminApiController
{
    protected function executer(Request $requete, Administrateur $admin): Response
    {
        $salles = new SalleRepository();
        $id = $requete->entier('id');

        return match ($requete->methode()) {
            'GET'    => $id !== null ? self::ok(self::detail($this->charger($salles, $id), $salles)) : self::ok(['salles' => array_map(
                static fn (Salle $s): array => $s->toArray(),
                $salles->tous([
                    'etage'       => $requete->entier('etage'),
                    'departement' => $requete->texte('departement') ?: null,
                    'type'        => $requete->texte('type') ?: null,
                    'recherche'   => $requete->texte('recherche') ?: null,
                ]),
            )]),
            'POST'   => self::ok(['salle' => self::enregistrer(new Salle(null, '', ''), $requete->corps(), $salles)->toArray()], 201),
            'PUT'    => self::ok(['salle' => self::enregistrer($this->charger($salles, (int) $id), $requete->corps(), $salles)->toArray()]),
            'DELETE' => $this->supprimer($salles, (int) $id),
            default  => throw self::methodeNonAutorisee(),
        };
    }

    /**
     * @param array<string, mixed> $donnees
     */
    public static function enregistrer(Salle $salle, array $donnees, SalleRepository $salles): Salle
    {
        $erreurs = [];
        foreach (['nom', 'description', 'video_description'] as $champ) {
            if (array_key_exists($champ, $donnees)) {
                $salle->modifier($champ, is_scalar($donnees[$champ]) ? (string) $donnees[$champ] : '');
            }
        }
        if (array_key_exists('type', $donnees)) {
            $type = TypeSalle::tryFrom((string) $donnees['type']);
            $type === null ? $erreurs['type'] = 'Type inconnu.' : $salle->setType($type);
        }
        if (array_key_exists('departement', $donnees)) {
            $departement = Departement::tryFrom((string) $donnees['departement']);
            $departement === null ? $erreurs['departement'] = 'Département inconnu.' : $salle->setDepartement($departement);
        }
        if (array_key_exists('etage', $donnees)) {
            $salle->setEtage((int) $donnees['etage']);
        }
        if (array_key_exists('panorama', $donnees)) {
            $salle->setPanorama((string) $donnees['panorama']);
        }
        if (array_key_exists('accessible_pmr', $donnees)) {
            $salle->setAccessiblePmr(in_array($donnees['accessible_pmr'], [true, 1, '1', 'on', 'true'], true));
        }
        foreach (['plan_x', 'plan_y'] as $champ) {
            if (array_key_exists($champ, $donnees)) {
                $salle->modifier($champ, $donnees[$champ] === '' ? null : $donnees[$champ]);
            }
        }
        $erreurs += $salle->valider();
        if ($erreurs !== []) {
            throw HttpException::validation($erreurs);
        }

        return $salles->enregistrer($salle);
    }

    /** @return array<string, mixed> */
    public static function detail(Salle $salle, SalleRepository $salles): array
    {
        $liens = (new LienRepository())->parDepart((int) $salle->getId());
        $cibles = $salles->parIds(array_map(static fn (Lien $l): int => $l->getIdArrivee(), $liens));
        $medias = new MediaService();

        return [
            'salle'      => $salle->toArray(),
            'panorama'   => $medias->panorama($salle),
            'video'      => $medias->video($salle),
            'liens'      => array_map(static fn (Lien $l): array => $l->toArray() + [
                'nom_arrivee'   => isset($cibles[$l->getIdArrivee()]) ? $cibles[$l->getIdArrivee()]->getNom() : '?',
                'etage_arrivee' => isset($cibles[$l->getIdArrivee()]) ? $cibles[$l->getIdArrivee()]->getEtage() : null,
            ], $liens),
            'points'     => array_map(static fn (PointInfo $p): array => $p->toArray(), (new PointInfoRepository())->parSalle((int) $salle->getId())),
            'formations' => $salles->formationsUtilisant((int) $salle->getId()),
        ];
    }

    private function supprimer(SalleRepository $salles, int $id): Response
    {
        $salle = $this->charger($salles, $id);
        $salles->supprimer($id);
        (new MediaService())->supprimerMedias($salle);

        return self::ok(['message' => sprintf('« %s » a été supprimé, avec ses liens, points d’information et contributions.', $salle->getNom())]);
    }

    private function charger(SalleRepository $salles, int $id): Salle
    {
        $salle = $salles->trouver($id);
        if ($salle === null) {
            throw HttpException::introuvable('Lieu introuvable.');
        }

        return $salle;
    }
}
