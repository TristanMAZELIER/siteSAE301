<?php

declare(strict_types=1);

namespace App\Service;

use App\Model\EtapeParcours;
use App\Model\Enum\Departement;
use App\Model\Enum\DureeVisite;
use App\Model\Formation;
use App\Model\Lien;
use App\Model\Salle;
use App\Repository\SalleRepository;

final class ParcoursService
{
    private SalleRepository $salles;

    public function __construct(?SalleRepository $salles = null)
    {
        $this->salles = $salles ?? new SalleRepository();
    }

    /**
     * @return array{
     *   guidee: bool,
     *   formation: array<string, mixed>|null,
     *   duree: string,
     *   pmr: bool,
     *   etapes: list<array<string, mixed>>,
     *   ignorees: list<array<string, mixed>>,
     *   duree_totale: int,
     *   duree_complete: int,
     *   budget: int|null
     * }
     */
    public function generer(?Formation $formation, DureeVisite $duree, bool $pmr): array
    {
        $resultat = [
            'guidee'         => $formation !== null,
            'formation'      => $formation === null ? null : ['id' => $formation->getId(), 'code' => $formation->getCode(), 'nom' => $formation->getNom()],
            'duree'          => $duree->value,
            'pmr'            => $pmr,
            'etapes'         => [],
            'ignorees'       => [],
            'duree_totale'   => 0,
            'duree_complete' => $formation?->dureeTotale() ?? 0,
            'budget'         => $duree->budget(),
        ];
        if ($formation === null) {
            return $resultat;
        }

        $etapes = $formation->getEtapes();
        $salles = $this->salles->parIds(array_map(static fn (EtapeParcours $e): int => $e->getIdSalle(), $etapes));
        $selection = self::selectionner($etapes, $salles, $duree->budget(), $pmr);

        $ordre = 1;
        foreach ($selection['retenues'] as $etape) {
            $resultat['etapes'][] = self::decrire($etape, $salles[$etape->getIdSalle()], $ordre++);
        }
        foreach ($selection['ignorees'] as [$etape, $raison]) {
            if (!isset($salles[$etape->getIdSalle()])) {
                continue;
            }
            $resultat['ignorees'][] = self::decrire($etape, $salles[$etape->getIdSalle()], null) + ['raison' => $raison];
        }
        $resultat['duree_totale'] = array_sum(array_map(static fn (EtapeParcours $e): int => $e->getDuree(), $selection['retenues']));

        return $resultat;
    }

    /**
     * @param Formation[] $formations
     * @return list<array<string, mixed>>
     */
    public function catalogue(array $formations): array
    {
        $salles = [];
        $departements = [];
        foreach ($this->salles->tous() as $salle) {
            $salles[(int) $salle->getId()] = $salle;
            $departements[(int) $salle->getId()] = $salle->getDepartement();
        }
        $resultat = [];
        foreach ($formations as $formation) {
            if ($formation->getEtapes() === []) {
                continue;
            }
            $compte = [];
            foreach ($formation->getEtapes() as $etape) {
                $dep = $departements[$etape->getIdSalle()] ?? Departement::COMMUN;
                if ($dep !== Departement::COMMUN) {
                    $compte[$dep->value] = ($compte[$dep->value] ?? 0) + 1;
                }
            }
            arsort($compte);
            $dominant = array_key_first($compte);
            if ($dominant === null || $compte[$dominant] * 2 < array_sum($compte)) {
                $dominant = Departement::COMMUN->value;
            }
            $express = [];
            foreach ([DureeVisite::EXPRESS_10, DureeVisite::EXPRESS_5] as $duree) {
                $selection = self::selectionner($formation->getEtapes(), $salles, $duree->budget(), false);
                $express[$duree->value] = count($selection['retenues']);
            }
            $resultat[] = $formation->toArray(false) + ['departement' => (string) $dominant, 'etapes_express' => $express];
        }

        return $resultat;
    }

    /**
     * @param EtapeParcours[] $etapes
     * @param array<int, Salle> $salles
     * @return array{retenues: list<EtapeParcours>, ignorees: list<array{0: EtapeParcours, 1: string}>}
     */
    public static function selectionner(array $etapes, array $salles, ?int $budget, bool $pmr): array
    {
        $candidates = [];
        $ignorees = [];
        foreach ($etapes as $etape) {
            $salle = $salles[$etape->getIdSalle()] ?? null;
            if ($salle === null) {
                continue;
            }
            if ($pmr && !$salle->isAccessiblePmr()) {
                $ignorees[] = [$etape, 'pmr'];
                continue;
            }
            $candidates[] = $etape;
        }

        if ($budget === null || $candidates === []) {
            return ['retenues' => $candidates, 'ignorees' => $ignorees];
        }

        $gardees = [];
        $total = 0;
        $gardees[spl_object_id($candidates[0])] = true;
        $total += $candidates[0]->getDuree();
        foreach ([false, true] as $facultatives) {
            foreach ($candidates as $etape) {
                if (isset($gardees[spl_object_id($etape)]) || $etape->estFacultative() !== $facultatives) {
                    continue;
                }
                if ($total + $etape->getDuree() <= $budget) {
                    $gardees[spl_object_id($etape)] = true;
                    $total += $etape->getDuree();
                }
            }
        }

        $retenues = [];
        foreach ($candidates as $etape) {
            if (isset($gardees[spl_object_id($etape)])) {
                $retenues[] = $etape;
            } else {
                $ignorees[] = [$etape, 'duree'];
            }
        }

        return ['retenues' => $retenues, 'ignorees' => $ignorees];
    }

    /**
     * @param Lien[] $liens
     * @param array<int, Salle> $salles
     * @param list<int>|null $idsParcours
     * @return list<array<string, mixed>>
     */
    public function liensVisibles(Salle $depart, array $liens, array $salles, ?Formation $formation, bool $pmr, ?array $idsParcours = null): array
    {
        $parcours = null;
        if ($formation !== null) {
            $parcours = new Formation($formation->getId(), $formation->getCode(), $formation->getNom());
            foreach ($formation->getEtapes() as $etape) {
                if ($idsParcours === null || in_array($etape->getIdSalle(), $idsParcours, true)) {
                    $parcours->ajouterEtape($etape);
                }
            }
        }

        $visibles = [];
        foreach ($liens as $lien) {
            $cible = $salles[$lien->getIdArrivee()] ?? null;
            if ($cible === null) {
                continue;
            }
            if ($pmr && !$cible->isAccessiblePmr()) {
                continue;
            }
            if ($pmr && $cible->getEtage() !== $depart->getEtage()) {
                continue;
            }
            if ($parcours !== null && $parcours->sallesVisibles($cible) === []) {
                continue;
            }
            $visibles[] = $lien->versNoeud() + [
                'nom'              => $cible->getNom(),
                'type'             => $cible->getType()->value,
                'departement'      => $cible->getDepartement()->value,
                'etage'            => $cible->getEtage(),
                'changement_etage' => $cible->getEtage() - $depart->getEtage(),
                'dans_parcours'    => $parcours?->contient($cible) ?? false,
            ];
        }

        return $visibles;
    }

    /**
     * @param array<string, mixed>|null $parcours
     * @param list<int> $vues
     * @return array<string, mixed>
     */
    public static function navigation(?array $parcours, int $idSalle, array $vues): array
    {
        $etapes = $parcours !== null && !empty($parcours['guidee']) ? array_values($parcours['etapes']) : [];
        $index = null;
        foreach ($etapes as $i => $etape) {
            if ((int) $etape['id_salle'] === $idSalle) {
                $index = $i;
                break;
            }
        }
        $vuesUniques = array_values(array_unique(array_merge($vues, $index !== null ? [$idSalle] : [])));
        $resultat = [
            'index'      => $index,
            'total'      => count($etapes),
            'vues'       => count($vuesUniques),
            'precedente' => null,
            'suivante'   => null,
            'passer'     => null,
            'reprendre'  => null,
            'derniere'   => false,
        ];
        if ($etapes === []) {
            return $resultat;
        }
        if ($index !== null) {
            $resultat['precedente'] = $etapes[$index - 1] ?? null;
            $resultat['suivante'] = $etapes[$index + 1] ?? null;
            $resultat['passer'] = $etapes[$index + 2] ?? null;
            $resultat['derniere'] = $index === count($etapes) - 1;

            return $resultat;
        }
        foreach ($etapes as $etape) {
            if (!in_array((int) $etape['id_salle'], $vuesUniques, true)) {
                $resultat['reprendre'] = $etape;
                break;
            }
        }
        $resultat['derniere'] = $resultat['reprendre'] === null;

        return $resultat;
    }

    /** @return array<string, mixed> */
    private static function decrire(EtapeParcours $etape, Salle $salle, ?int $ordre): array
    {
        return [
            'ordre'          => $ordre,
            'ordre_parcours' => $etape->getOrdre(),
            'id_salle'       => $salle->getId(),
            'nom'            => $salle->getNom(),
            'type'           => $salle->getType()->value,
            'departement'    => $salle->getDepartement()->value,
            'etage'          => $salle->getEtage(),
            'accessible_pmr' => $salle->isAccessiblePmr(),
            'texte_guide'    => $etape->getTexteGuide(),
            'priorite'       => $etape->getPriorite()->value,
            'duree'          => $etape->getDuree(),
        ];
    }
}
