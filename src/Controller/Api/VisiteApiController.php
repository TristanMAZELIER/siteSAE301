<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Model\Enum\DureeVisite;
use App\Repository\FormationRepository;
use App\Service\ParcoursService;
use App\Service\VisiteService;


final class VisiteApiController extends ApiController
{
    protected function traiter(Request $requete): Response
    {
        $service = new VisiteService();
        if ($requete->methode() === 'GET') {
            $visite = $service->courante();
            if ($visite === null) {
                return self::ok(['visite' => null]);
            }

            return self::ok(['visite' => $visite->toArray(), 'parcours' => $this->parcours($visite->getIdFormation(), $visite->getDuree(), $visite->isPmr())]);
        }
        if ($requete->methode() !== 'POST') {
            throw self::methodeNonAutorisee();
        }
        $this->exigerCsrf($requete);

        return match ($requete->texte('action')) {
            'creer'    => $this->creer($requete, $service),
            'etape'    => $this->etape($requete, $service),
            'terminer' => self::ok(['recapitulatif' => $service->terminer()]),
            'avis'     => $this->avis($requete, $service),
            default    => throw new HttpException(400, 'Action inconnue.'),
        };
    }

    private function creer(Request $requete, VisiteService $service): Response
    {
        $idFormation = $requete->entier('formation');
        $duree = DureeVisite::tryFrom($requete->texte('duree', 'libre'));
        if ($duree === null) {
            throw HttpException::validation(['duree' => 'Durée inconnue.']);
        }
        $visite = $service->creer($idFormation, $duree, $requete->booleen('pmr'));
        $parcours = $this->parcours($visite->getIdFormation(), $visite->getDuree(), $visite->isPmr());
        $depart = $requete->entier('depart');
        $premiere = $parcours['etapes'][0]['id_salle'] ?? $depart;

        return self::ok([
            'visite'      => $visite->toArray(),
            'parcours'    => $parcours,
            'redirection' => url('visite.php' . ($premiere ? '?salle=' . (int) $premiere : '')),
        ], 201);
    }


    private function etape(Request $requete, VisiteService $service): Response
    {
        $idSalle = $requete->entier('id_salle');
        if ($idSalle === null) {
            throw HttpException::validation(['id_salle' => 'Lieu manquant.']);
        }
        $idPrecedente = $requete->entier('id_precedente');
        if ($idPrecedente !== null && $idPrecedente !== $idSalle) {
            $service->enregistrerEtape($idPrecedente, max(0, (int) $requete->entier('duree_precedente', 0)));
        }
        $service->enregistrerEtape($idSalle, max(0, (int) $requete->entier('duree', 0)));

        return self::ok();
    }

    private function avis(Request $requete, VisiteService $service): Response
    {
        $aide = $requete->param('aide');
        if (!in_array($aide, ['0', '1', 0, 1, true, false], true)) {
            throw HttpException::validation(['aide' => 'Réponse attendue : oui ou non.']);
        }
        $service->donnerAvis(in_array($aide, ['1', 1, true], true));

        return self::ok(['message' => 'Merci pour ton avis !']);
    }

    /** @return array<string, mixed> */
    private function parcours(?int $idFormation, DureeVisite $duree, bool $pmr): array
    {
        $formation = $idFormation !== null ? (new FormationRepository())->trouver($idFormation) : null;

        return (new ParcoursService())->generer($formation, $duree, $pmr);
    }
}
