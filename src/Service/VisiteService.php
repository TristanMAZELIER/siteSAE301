<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\HttpException;
use App\Model\Enum\DureeVisite;
use App\Model\Visite;
use App\Repository\FormationRepository;
use App\Repository\SalleRepository;
use App\Repository\VisiteRepository;


final class VisiteService
{
    private const CLE_SESSION = 'visite';

    private VisiteRepository $visites;
    private FormationRepository $formations;
    private SalleRepository $salles;

    public function __construct(?VisiteRepository $visites = null, ?FormationRepository $formations = null, ?SalleRepository $salles = null)
    {
        $this->visites = $visites ?? new VisiteRepository();
        $this->formations = $formations ?? new FormationRepository();
        $this->salles = $salles ?? new SalleRepository();
    }

    public function creer(?int $idFormation, DureeVisite $duree, bool $pmr): Visite
    {
        if ($idFormation !== null) {
            $formation = $this->formations->trouver($idFormation);
            if ($formation === null) {
                throw HttpException::validation(['formation' => 'Formation inconnue.']);
            }
            if ($formation->getEtapes() === []) {
                throw HttpException::validation(['formation' => 'Le parcours de cette formation n’est pas encore publié.']);
            }
        } else {
            $duree = DureeVisite::LIBRE;
        }
        $visite = new Visite(Visite::genererIdentifiant(), $duree, $pmr, $idFormation);
        $this->visites->creer($visite);
        $_SESSION[self::CLE_SESSION] = $visite->getId();

        return $visite;
    }

    public function courante(): ?Visite
    {
        $id = $_SESSION[self::CLE_SESSION] ?? null;

        return is_string($id) ? $this->visites->trouver($id) : null;
    }

    /** @throws HttpException */
    public function exigerCourante(): Visite
    {
        $visite = $this->courante();
        if ($visite === null) {
            throw new HttpException(409, 'Aucune visite en cours : recommence depuis l’accueil.');
        }

        return $visite;
    }

    public function enregistrerEtape(int $idSalle, int $duree): void
    {
        $visite = $this->exigerCourante();
        if ($this->salles->trouver($idSalle) === null) {
            throw HttpException::validation(['id_salle' => 'Lieu inconnu.']);
        }
        $this->visites->enregistrerEtape($visite->getId(), $idSalle, $duree);
    }

    /**
     * @return array<string, mixed> récapitulatif
     */
    public function terminer(): array
    {
        $visite = $this->exigerCourante();
        try {
            $visite->terminer();
        } catch (\DomainException $e) {
            throw new HttpException(409, $e->getMessage());
        }
        $this->visites->terminer($visite->getId());

        return $this->recapitulatif($visite);
    }

    public function donnerAvis(bool $aide): void
    {
        $visite = $this->exigerCourante();
        if (!$this->visites->enregistrerAvis($visite->getId(), $aide)) {
            throw new HttpException(409, 'Tu as déjà donné ton avis pour cette visite. Merci !');
        }
    }

    /** @return array<string, mixed> */
    public function recapitulatif(Visite $visite): array
    {
        $etapes = $this->visites->etapesVues($visite->getId());
        $formation = $visite->getIdFormation() !== null ? $this->formations->trouver($visite->getIdFormation(), false) : null;

        return [
            'formation'   => $formation?->getNom(),
            'nb_lieux'    => count($etapes),
            'temps_total' => array_sum(array_map(static fn (array $e): int => (int) $e['duree_affichage'], $etapes)),
            'lieux'       => array_map(static fn (array $e): array => [
                'id'          => (int) $e['id_salle'],
                'nom'         => (string) $e['nom'],
                'departement' => (string) $e['departement'],
                'etage'       => (int) $e['etage'],
                'duree'       => (int) $e['duree_affichage'],
            ], $etapes),
            'visite'      => $visite->toArray(),
        ];
    }
}
