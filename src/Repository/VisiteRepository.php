<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\Visite;


final class VisiteRepository extends Repository
{
    public const DUREE_MAX_AFFICHAGE = 1800;

    public function creer(Visite $visite): void
    {
        $this->transaction(function () use ($visite): void {
            $this->executer(
                'INSERT INTO visite (id, cree_le, duree, pmr) VALUES (:id, :cree_le, :duree, :pmr)',
                [
                    'id'      => $visite->getId(),
                    'cree_le' => self::dateSql($visite->getCreeLe()),
                    'duree'   => $visite->getDuree()->value,
                    'pmr'     => $visite->isPmr(),
                ],
            );
            if ($visite->getIdFormation() !== null) {
                $this->executer(
                    'INSERT INTO choix_parcours (id_visite, id_formation) VALUES (:visite, :formation)',
                    ['visite' => $visite->getId(), 'formation' => $visite->getIdFormation()],
                );
            }
        });
    }

    public function trouver(string $id): ?Visite
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $id)) {
            return null;
        }
        $ligne = $this->executer(
            'SELECT v.id, v.cree_le, v.duree, v.pmr, v.id_derniere_salle, v.terminee_le, v.aide,
                    (SELECT MIN(cp.id_formation) FROM choix_parcours cp WHERE cp.id_visite = v.id) AS id_formation
             FROM visite v WHERE v.id = :id',
            ['id' => $id],
        )->fetch();

        return $ligne ? Visite::depuisLigne($ligne) : null;
    }

    public function enregistrerEtape(string $idVisite, int $idSalle, int $duree): void
    {
        $duree = max(0, min(self::DUREE_MAX_AFFICHAGE, $duree));
        $this->transaction(function () use ($idVisite, $idSalle, $duree): void {
            $this->executer(
                'INSERT INTO visite_etape (id_visite, id_salle, vue_le, duree_affichage) VALUES (:visite, :salle, NOW(), :duree)
                 ON DUPLICATE KEY UPDATE duree_affichage = LEAST(duree_affichage + VALUES(duree_affichage), 86400), vue_le = NOW()',
                ['visite' => $idVisite, 'salle' => $idSalle, 'duree' => $duree],
            );
            $this->executer(
                'UPDATE visite SET id_derniere_salle = :salle WHERE id = :visite',
                ['salle' => $idSalle, 'visite' => $idVisite],
            );
        });
    }

    public function terminer(string $idVisite): void
    {
        $this->executer('UPDATE visite SET terminee_le = COALESCE(terminee_le, NOW()) WHERE id = :id', ['id' => $idVisite]);
    }

    public function enregistrerAvis(string $idVisite, bool $aide): bool
    {
        return $this->executer(
            'UPDATE visite SET aide = :aide WHERE id = :id AND aide IS NULL',
            ['aide' => $aide, 'id' => $idVisite],
        )->rowCount() === 1;
    }

    /** @return list<array<string, mixed>> */
    public function etapesVues(string $idVisite): array
    {
        return $this->executer(
            'SELECT ve.id_salle, s.nom, s.type, s.departement, s.etage, ve.duree_affichage, ve.vue_le
             FROM visite_etape ve JOIN salle s ON s.id = ve.id_salle
             WHERE ve.id_visite = :id ORDER BY ve.vue_le, s.nom',
            ['id' => $idVisite],
        )->fetchAll();
    }

    public function compterAPurger(int $mois): int
    {
        return (int) $this->executer(
            'SELECT COUNT(*) FROM visite WHERE cree_le < (NOW() - INTERVAL :mois MONTH)',
            ['mois' => max(1, $mois)],
        )->fetchColumn();
    }

    public function purger(int $mois): int
    {
        return $this->executer(
            'DELETE FROM visite WHERE cree_le < (NOW() - INTERVAL :mois MONTH)',
            ['mois' => max(1, $mois)],
        )->rowCount();
    }
}
