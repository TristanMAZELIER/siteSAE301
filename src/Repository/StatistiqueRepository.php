<?php

declare(strict_types=1);

namespace App\Repository;

final class StatistiqueRepository extends Repository
{
    /** @return array<string, int|float> */
    public function indicateurs(int $jours): array
    {
        $ligne = $this->executer(
            'SELECT COUNT(*) AS visites,
                    SUM(cp.id_formation IS NOT NULL) AS guidees,
                    SUM(v.terminee_le IS NOT NULL) AS terminees,
                    SUM(v.pmr = 1) AS pmr,
                    SUM(v.aide = 1) AS avis_oui,
                    SUM(v.aide IS NOT NULL) AS avis_total
             FROM visite v
             LEFT JOIN (SELECT id_visite, MIN(id_formation) AS id_formation FROM choix_parcours GROUP BY id_visite) cp ON cp.id_visite = v.id
             WHERE v.cree_le >= (NOW() - INTERVAL :jours DAY)',
            ['jours' => $jours],
        )->fetch() ?: [];
        $duree = $this->executer(
            'SELECT AVG(t.total) FROM (
                SELECT ve.id_visite, SUM(ve.duree_affichage) AS total
                FROM visite_etape ve JOIN visite v ON v.id = ve.id_visite
                WHERE v.cree_le >= (NOW() - INTERVAL :jours DAY)
                GROUP BY ve.id_visite) t',
            ['jours' => $jours],
        )->fetchColumn();

        $guidees = (int) ($ligne['guidees'] ?? 0);
        $terminees = (int) ($ligne['terminees'] ?? 0);
        $avisTotal = (int) ($ligne['avis_total'] ?? 0);

        return [
            'visites'         => (int) ($ligne['visites'] ?? 0),
            'guidees'         => $guidees,
            'terminees'       => $terminees,
            'taux_completion' => $guidees > 0 ? round($terminees / $guidees * 100, 1) : 0.0,
            'pmr'             => (int) ($ligne['pmr'] ?? 0),
            'duree_moyenne'   => (int) round((float) $duree),
            'avis_oui'        => (int) ($ligne['avis_oui'] ?? 0),
            'avis_total'      => $avisTotal,
            'avis_positifs'   => $avisTotal > 0 ? round((int) $ligne['avis_oui'] / $avisTotal * 100, 1) : 0.0,
        ];
    }

    /** @return list<array{jour: string, visites: int}> */
    public function parJour(int $jours): array
    {
        $comptes = [];
        foreach ($this->executer(
            'SELECT DATE(cree_le) AS jour, COUNT(*) AS nb FROM visite
             WHERE cree_le >= (CURDATE() - INTERVAL :jours DAY) GROUP BY DATE(cree_le)',
            ['jours' => $jours - 1],
        )->fetchAll() as $ligne) {
            $comptes[(string) $ligne['jour']] = (int) $ligne['nb'];
        }
        $resultat = [];
        $jour = new \DateTimeImmutable('today -' . ($jours - 1) . ' days');
        for ($i = 0; $i < $jours; $i++) {
            $cle = $jour->format('Y-m-d');
            $resultat[] = ['jour' => $cle, 'visites' => $comptes[$cle] ?? 0];
            $jour = $jour->modify('+1 day');
        }

        return $resultat;
    }

    /** @return list<array<string, mixed>> */
    public function parFormation(int $jours): array
    {
        $lignes = $this->executer(
            'SELECT f.id, f.code, f.nom,
                    COUNT(v.id) AS visites,
                    SUM(v.terminee_le IS NOT NULL) AS terminees,
                    SUM(v.pmr = 1) AS pmr,
                    AVG(t.total) AS duree_moyenne
             FROM formation f
             LEFT JOIN choix_parcours cp ON cp.id_formation = f.id
             LEFT JOIN visite v ON v.id = cp.id_visite AND v.cree_le >= (NOW() - INTERVAL :jours DAY)
             LEFT JOIN (SELECT id_visite, SUM(duree_affichage) AS total FROM visite_etape GROUP BY id_visite) t ON t.id_visite = v.id
             GROUP BY f.id, f.code, f.nom
             ORDER BY visites DESC, f.nom',
            ['jours' => $jours],
        )->fetchAll();
        $libre = $this->executer(
            'SELECT COUNT(*) AS visites, AVG(t.total) AS duree_moyenne
             FROM visite v
             LEFT JOIN (SELECT id_visite, SUM(duree_affichage) AS total FROM visite_etape GROUP BY id_visite) t ON t.id_visite = v.id
             WHERE v.cree_le >= (NOW() - INTERVAL :jours DAY)
               AND NOT EXISTS (SELECT 1 FROM choix_parcours cp WHERE cp.id_visite = v.id)',
            ['jours' => $jours],
        )->fetch() ?: ['visites' => 0, 'duree_moyenne' => 0];

        $resultat = [];
        foreach ($lignes as $ligne) {
            $visites = (int) $ligne['visites'];
            $terminees = (int) $ligne['terminees'];
            $resultat[] = [
                'id'            => (int) $ligne['id'],
                'code'          => (string) $ligne['code'],
                'nom'           => (string) $ligne['nom'],
                'visites'       => $visites,
                'terminees'     => $terminees,
                'taux'          => $visites > 0 ? round($terminees / $visites * 100, 1) : 0.0,
                'pmr'           => (int) $ligne['pmr'],
                'duree_moyenne' => (int) round((float) $ligne['duree_moyenne']),
            ];
        }
        $resultat[] = [
            'id' => null, 'code' => 'LIBRE', 'nom' => 'Navigation libre (sans parcours)',
            'visites' => (int) $libre['visites'], 'terminees' => 0, 'taux' => null, 'pmr' => null,
            'duree_moyenne' => (int) round((float) $libre['duree_moyenne']),
        ];

        return $resultat;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function parEtape(int $idFormation, int $jours): array
    {
        return array_map(static fn (array $l): array => [
            'ordre'       => (int) $l['ordre'],
            'id_salle'    => (int) $l['id_salle'],
            'nom'         => (string) $l['nom'],
            'priorite'    => (string) $l['priorite'],
            'vues'        => (int) $l['vues'],
            'temps_moyen' => (int) round((float) $l['temps_moyen']),
            'abandons'    => (int) $l['abandons'],
        ], $this->executer(
            'SELECT e.ordre, e.id_salle, s.nom, e.priorite,
                    (SELECT COUNT(*) FROM visite_etape ve
                       JOIN choix_parcours cp ON cp.id_visite = ve.id_visite AND cp.id_formation = e.id_formation
                       JOIN visite v ON v.id = ve.id_visite
                      WHERE ve.id_salle = e.id_salle AND v.cree_le >= (NOW() - INTERVAL :j1 DAY)) AS vues,
                    (SELECT AVG(ve.duree_affichage) FROM visite_etape ve
                       JOIN choix_parcours cp ON cp.id_visite = ve.id_visite AND cp.id_formation = e.id_formation
                       JOIN visite v ON v.id = ve.id_visite
                      WHERE ve.id_salle = e.id_salle AND v.cree_le >= (NOW() - INTERVAL :j2 DAY)) AS temps_moyen,
                    (SELECT COUNT(*) FROM visite v
                       JOIN choix_parcours cp ON cp.id_visite = v.id AND cp.id_formation = e.id_formation
                      WHERE v.terminee_le IS NULL AND v.id_derniere_salle = e.id_salle
                        AND v.cree_le >= (NOW() - INTERVAL :j3 DAY)) AS abandons
             FROM etape e JOIN salle s ON s.id = e.id_salle
             WHERE e.id_formation = :formation
             ORDER BY e.ordre',
            ['j1' => $jours, 'j2' => $jours, 'j3' => $jours, 'formation' => $idFormation],
        )->fetchAll());
    }

    /** @return array<string, int> */
    public function parDuree(int $jours): array
    {
        $resultat = ['libre' => 0, 'express_10' => 0, 'express_5' => 0];
        foreach ($this->executer(
            'SELECT duree, COUNT(*) AS nb FROM visite WHERE cree_le >= (NOW() - INTERVAL :jours DAY) GROUP BY duree',
            ['jours' => $jours],
        )->fetchAll() as $ligne) {
            $resultat[(string) $ligne['duree']] = (int) $ligne['nb'];
        }

        return $resultat;
    }

    /** @return list<array<string, mixed>> */
    public function lieuxPopulaires(int $jours, int $limite = 10): array
    {
        return $this->executer(
            'SELECT s.id, s.nom, s.departement, COUNT(*) AS vues, AVG(ve.duree_affichage) AS temps_moyen
             FROM visite_etape ve JOIN visite v ON v.id = ve.id_visite JOIN salle s ON s.id = ve.id_salle
             WHERE v.cree_le >= (NOW() - INTERVAL :jours DAY)
             GROUP BY s.id, s.nom, s.departement
             ORDER BY vues DESC LIMIT :limite',
            ['jours' => $jours, 'limite' => $limite],
        )->fetchAll();
    }

    /** @return array<string, array<string, int>> */
    public function contributions(): array
    {
        $resultat = [];
        foreach ($this->executer('SELECT type, etat, COUNT(*) AS nb FROM commentaire GROUP BY type, etat')->fetchAll() as $ligne) {
            $resultat[(string) $ligne['type']][(string) $ligne['etat']] = (int) $ligne['nb'];
        }

        return $resultat;
    }

    /** @return list<array<string, mixed>> */
    public function dernieresVisites(int $limite = 40): array
    {
        return $this->executer(
            'SELECT v.id, v.cree_le, v.duree, v.pmr, v.terminee_le, v.aide,
                    f.nom AS formation, s.nom AS derniere_salle,
                    COUNT(ve.id_salle) AS nb_etapes, COALESCE(SUM(ve.duree_affichage), 0) AS temps_total
             FROM visite v
             LEFT JOIN choix_parcours cp ON cp.id_visite = v.id
             LEFT JOIN formation f ON f.id = cp.id_formation
             LEFT JOIN salle s ON s.id = v.id_derniere_salle
             LEFT JOIN visite_etape ve ON ve.id_visite = v.id
             GROUP BY v.id, v.cree_le, v.duree, v.pmr, v.terminee_le, v.aide, f.nom, s.nom
             ORDER BY v.cree_le DESC
             LIMIT :limite',
            ['limite' => $limite],
        )->fetchAll();
    }
}
