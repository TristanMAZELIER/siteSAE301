<?php

declare(strict_types=1);

namespace App\Controller\Api\Admin;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Model\Administrateur;
use App\Model\Formation;
use App\Repository\FormationRepository;


final class FormationAdminApiController extends AdminApiController
{
    protected function executer(Request $requete, Administrateur $admin): Response
    {
        $formations = new FormationRepository();
        $id = $requete->entier('id');

        return match ($requete->methode()) {
            'GET'    => self::ok(['formations' => array_map(static fn (Formation $f): array => $f->toArray(false), $formations->toutes())]),
            'POST'   => self::ok(['formation' => self::enregistrer(new Formation(null, '', ''), $requete->corps(), $formations)->toArray(false)], 201),
            'PUT'    => self::ok(['formation' => self::enregistrer($this->charger($formations, (int) $id), $requete->corps(), $formations)->toArray(false)]),
            'DELETE' => $this->supprimer($formations, (int) $id),
            default  => throw self::methodeNonAutorisee(),
        };
    }

    /** @param array<string, mixed> $donnees */
    public static function enregistrer(Formation $formation, array $donnees, FormationRepository $formations): Formation
    {
        if (array_key_exists('code', $donnees)) {
            $formation->setCode((string) $donnees['code']);
        }
        if (array_key_exists('nom', $donnees)) {
            $formation->setNom((string) $donnees['nom']);
        }
        $erreurs = $formation->valider();
        if ($erreurs !== []) {
            throw HttpException::validation($erreurs);
        }

        return $formations->enregistrer($formation);
    }

    private function supprimer(FormationRepository $formations, int $id): Response
    {
        $formation = $this->charger($formations, $id);
        $formations->supprimer($id);

        return self::ok(['message' => sprintf('La formation « %s » et son parcours ont été supprimés.', $formation->getNom())]);
    }

    private function charger(FormationRepository $formations, int $id): Formation
    {
        return $formations->trouver($id) ?? throw HttpException::introuvable('Formation introuvable.');
    }
}
