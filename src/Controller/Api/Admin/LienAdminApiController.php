<?php

declare(strict_types=1);

namespace App\Controller\Api\Admin;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Model\Administrateur;
use App\Model\Lien;
use App\Repository\LienRepository;
use App\Repository\SalleRepository;


final class LienAdminApiController extends AdminApiController
{
    protected function executer(Request $requete, Administrateur $admin): Response
    {
        $liens = new LienRepository();

        return match ($requete->methode()) {
            'GET'    => self::ok(['liens' => array_map(static fn (Lien $l): array => $l->toArray(), $liens->parDepart((int) $requete->entier('salle', 0)))]),
            'POST'   => $this->creer($requete, $liens),
            'PUT'    => $this->modifier($requete, $liens),
            'DELETE' => $this->supprimer($requete, $liens),
            default  => throw self::methodeNonAutorisee(),
        };
    }

    private function creer(Request $requete, LienRepository $liens): Response
    {
        $depart = (int) $requete->entier('id_depart', 0);
        $arrivee = (int) $requete->entier('id_arrivee', 0);
        $this->exigerSalles($depart, $arrivee);
        [$yaw, $pitch] = self::angles($requete, 'yaw', 'pitch');

        return $liens->transaction(function () use ($liens, $requete, $depart, $arrivee, $yaw, $pitch): Response {
            $lien = $liens->enregistrer(new Lien(null, $depart, $arrivee, $yaw, $pitch));
            $retour = null;
            if ($requete->booleen('retour') && !$liens->existe($arrivee, $depart)) {
                $yawRetour = is_numeric($requete->param('yaw_retour')) ? (float) $requete->param('yaw_retour') : $yaw + M_PI;
                $pitchRetour = is_numeric($requete->param('pitch_retour')) ? (float) $requete->param('pitch_retour') : $pitch;
                $retour = $liens->enregistrer(new Lien(null, $arrivee, $depart, $yawRetour, $pitchRetour));
            }

            return self::ok(['lien' => $lien->toArray(), 'retour' => $retour?->toArray()], 201);
        });
    }

    private function modifier(Request $requete, LienRepository $liens): Response
    {
        $lien = $liens->trouver((int) $requete->entier('id', 0)) ?? throw HttpException::introuvable('Lien introuvable.');
        [$yaw, $pitch] = self::angles($requete, 'yaw', 'pitch');
        $lien->setYaw($yaw);
        $lien->setPitch($pitch);
        if ($requete->entier('id_arrivee') !== null) {
            $this->exigerSalles($lien->getIdDepart(), (int) $requete->entier('id_arrivee'));
            $lien->setIdArrivee((int) $requete->entier('id_arrivee'));
        }

        return self::ok(['lien' => $liens->enregistrer($lien)->toArray()]);
    }

    private function supprimer(Request $requete, LienRepository $liens): Response
    {
        $lien = $liens->trouver((int) $requete->entier('id', 0)) ?? throw HttpException::introuvable('Lien introuvable.');
        $liens->supprimer((int) $lien->getId());
        if ($requete->booleen('retour')) {
            foreach ($liens->parDepart($lien->getIdArrivee()) as $inverse) {
                if ($inverse->getIdArrivee() === $lien->getIdDepart()) {
                    $liens->supprimer((int) $inverse->getId());
                }
            }
        }

        return self::ok(['message' => 'Lien supprimé.']);
    }

    /** @return array{0: float, 1: float} */
    private static function angles(Request $requete, string $cleYaw, string $clePitch): array
    {
        $yaw = $requete->param($cleYaw);
        $pitch = $requete->param($clePitch);
        if (!is_numeric($yaw) || !is_numeric($pitch)) {
            throw HttpException::validation(['position' => 'Cliquez sur le panorama pour placer la flèche (yaw et pitch en radians).']);
        }

        return [(float) $yaw, max(-M_PI_2, min(M_PI_2, (float) $pitch))];
    }

    private function exigerSalles(int ...$ids): void
    {
        $trouvees = (new SalleRepository())->parIds(array_values(array_unique($ids)));
        foreach ($ids as $id) {
            if (!isset($trouvees[$id])) {
                throw HttpException::validation(['id_arrivee' => 'Lieu introuvable.']);
            }
        }
    }
}
