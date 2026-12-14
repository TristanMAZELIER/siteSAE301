<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\Salle;

final class SalleRepository extends Repository
{
    private const COLONNES = 'id, nom, description, panorama, video, type, etage, departement, accessible_pmr, video_description, plan_x, plan_y';

    public function trouver(int $id): ?Salle
    {
        $ligne = $this->executer('SELECT ' . self::COLONNES . ' FROM salle WHERE id = :id', ['id' => $id])->fetch();

        return $ligne ? Salle::depuisLigne($ligne) : null;
    }

    /**
     * @param array{etage?: int|null, departement?: string|null, type?: string|null, recherche?: string|null, pmr?: bool} $filtres
     * @return Salle[]
     */
    public function tous(array $filtres = []): array
    {
        $conditions = [];
        $parametres = [];
        if (isset($filtres['etage']) && $filtres['etage'] !== null) {
            $conditions[] = 'etage = :etage';
            $parametres['etage'] = (int) $filtres['etage'];
        }
        if (!empty($filtres['departement'])) {
            $conditions[] = 'departement = :departement';
            $parametres['departement'] = (string) $filtres['departement'];
        }
        if (!empty($filtres['type'])) {
            $conditions[] = 'type = :type';
            $parametres['type'] = (string) $filtres['type'];
        }
        if (!empty($filtres['recherche'])) {
            $motif = '%' . addcslashes((string) $filtres['recherche'], '%_\\') . '%';
            $conditions[] = '(nom LIKE :recherche_nom OR description LIKE :recherche_desc)';
            $parametres['recherche_nom'] = $motif;
            $parametres['recherche_desc'] = $motif;
        }
        if (!empty($filtres['pmr'])) {
            $conditions[] = 'accessible_pmr = 1';
        }
        $sql = 'SELECT ' . self::COLONNES . ' FROM salle'
            . ($conditions ? ' WHERE ' . implode(' AND ', $conditions) : '')
            . ' ORDER BY etage, type DESC, nom';

        return array_map([Salle::class, 'depuisLigne'], $this->executer($sql, $parametres)->fetchAll());
    }

    /**
     * @param list<int> $ids
     * @return array<int, Salle>
     */
    public function parIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        [$in, $parametres] = $this->clauseIn($ids);
        $salles = [];
        foreach ($this->executer('SELECT ' . self::COLONNES . ' FROM salle WHERE id IN ' . $in, $parametres)->fetchAll() as $ligne) {
            $salle = Salle::depuisLigne($ligne);
            $salles[(int) $salle->getId()] = $salle;
        }

        return $salles;
    }

    public function enregistrer(Salle $salle): Salle
    {
        $donnees = [
            'nom'               => $salle->getNom(),
            'description'       => $salle->getDescription(),
            'panorama'          => $salle->getPanorama(),
            'video'             => $salle->getVideo(),
            'type'              => $salle->getType()->value,
            'etage'             => $salle->getEtage(),
            'departement'       => $salle->getDepartement()->value,
            'accessible_pmr'    => $salle->isAccessiblePmr(),
            'video_description' => $salle->getVideoDescription(),
            'plan_x'            => $salle->getPlanX() === null ? null : (string) $salle->getPlanX(),
            'plan_y'            => $salle->getPlanY() === null ? null : (string) $salle->getPlanY(),
        ];
        if ($salle->getId() === null) {
            $this->executer(
                'INSERT INTO salle (nom, description, panorama, video, type, etage, departement, accessible_pmr, video_description, plan_x, plan_y)
                 VALUES (:nom, :description, :panorama, :video, :type, :etage, :departement, :accessible_pmr, :video_description, :plan_x, :plan_y)',
                $donnees,
            );
            $salle->setId((int) $this->pdo->lastInsertId());
        } else {
            $this->executer(
                'UPDATE salle SET nom = :nom, description = :description, panorama = :panorama, video = :video, type = :type,
                        etage = :etage, departement = :departement, accessible_pmr = :accessible_pmr,
                        video_description = :video_description, plan_x = :plan_x, plan_y = :plan_y
                 WHERE id = :id',
                $donnees + ['id' => $salle->getId()],
            );
        }

        return $salle;
    }

    public function supprimer(int $id): void
    {
        $formations = $this->formationsUtilisant($id);
        if ($formations !== []) {
            throw new \DomainException(sprintf(
                'Ce lieu appartient au(x) parcours : %s. Retirez-le d’abord de ces parcours (RG06).',
                implode(', ', $formations),
            ));
        }
        $this->executer('DELETE FROM salle WHERE id = :id', ['id' => $id]);
    }

    /** @return list<string> */
    public function formationsUtilisant(int $id): array
    {
        return array_column(
            $this->executer(
                'SELECT f.nom FROM etape e JOIN formation f ON f.id = e.id_formation WHERE e.id_salle = :id ORDER BY f.nom',
                ['id' => $id],
            )->fetchAll(),
            'nom',
        );
    }

    public function mettreAJourPosition(int $id, ?float $x, ?float $y): void
    {
        $this->executer(
            'UPDATE salle SET plan_x = :x, plan_y = :y WHERE id = :id',
            ['x' => $x === null ? null : (string) round($x, 2), 'y' => $y === null ? null : (string) round($y, 2), 'id' => $id],
        );
    }

    public function compter(): int
    {
        return (int) $this->executer('SELECT COUNT(*) FROM salle')->fetchColumn();
    }

    /**
     * @return array<int, array{liens: int, points: int, parcours: int, en_attente: int}>
     */
    public function compteurs(): array
    {
        $resultat = [];
        foreach ($this->executer(
            "SELECT s.id,
                    (SELECT COUNT(*) FROM lien l WHERE l.id_depart = s.id) AS liens,
                    (SELECT COUNT(*) FROM point_info p WHERE p.id_salle = s.id) AS points,
                    (SELECT COUNT(*) FROM etape e WHERE e.id_salle = s.id) AS parcours,
                    (SELECT COUNT(*) FROM commentaire c WHERE c.id_salle = s.id AND c.etat = 'en_attente') AS en_attente
             FROM salle s",
        )->fetchAll() as $ligne) {
            $resultat[(int) $ligne['id']] = [
                'liens'      => (int) $ligne['liens'],
                'points'     => (int) $ligne['points'],
                'parcours'   => (int) $ligne['parcours'],
                'en_attente' => (int) $ligne['en_attente'],
            ];
        }

        return $resultat;
    }

    /** @return array<int, int> */
    public function compterParNiveau(): array
    {
        $resultat = [];
        foreach ($this->executer('SELECT etage, COUNT(*) AS nb FROM salle GROUP BY etage ORDER BY etage')->fetchAll() as $ligne) {
            $resultat[(int) $ligne['etage']] = (int) $ligne['nb'];
        }

        return $resultat;
    }
}
