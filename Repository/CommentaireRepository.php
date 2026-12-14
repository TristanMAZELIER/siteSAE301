<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\Commentaire;

final class CommentaireRepository extends Repository
{
    private const SELECT = 'SELECT c.id, c.nom_auteur, c.statut_auteur, c.contenu, c.cree_le, c.id_salle, c.type, c.etat,
                                   c.motif, c.reponse, c.repondu_le, c.modere_le, c.id_admin, s.nom AS nom_salle
                            FROM commentaire c JOIN salle s ON s.id = c.id_salle';

    public function trouver(int $id): ?Commentaire
    {
        $ligne = $this->executer(self::SELECT . ' WHERE c.id = :id', ['id' => $id])->fetch();

        return $ligne ? Commentaire::depuisLigne($ligne) : null;
    }

    /** @return Commentaire[] */
    public function publiesParSalle(int $idSalle, int $limite = 30): array
    {
        return array_map([Commentaire::class, 'depuisLigne'], $this->executer(
            self::SELECT . " WHERE c.id_salle = :id AND c.etat = 'validee' AND c.type <> 'signalement'
                             ORDER BY c.cree_le DESC LIMIT :limite",
            ['id' => $idSalle, 'limite' => $limite],
        )->fetchAll());
    }

    /**
     * @param array{type?: string|null, id_salle?: int|null} $filtres
     * @return array{elements: Commentaire[], total: int}
     */
    public function publies(array $filtres, int $limite = 20, int $decalage = 0): array
    {
        $conditions = ["c.etat = 'validee'", "c.type <> 'signalement'"];
        $parametres = [];
        if (!empty($filtres['type']) && in_array($filtres['type'], ['commentaire', 'question'], true)) {
            $conditions[] = 'c.type = :type';
            $parametres['type'] = $filtres['type'];
        }
        if (!empty($filtres['id_salle'])) {
            $conditions[] = 'c.id_salle = :salle';
            $parametres['salle'] = (int) $filtres['id_salle'];
        }
        $where = ' WHERE ' . implode(' AND ', $conditions);
        $total = (int) $this->executer('SELECT COUNT(*) FROM commentaire c' . $where, $parametres)->fetchColumn();
        $elements = array_map([Commentaire::class, 'depuisLigne'], $this->executer(
            self::SELECT . $where . ' ORDER BY c.cree_le DESC LIMIT :limite OFFSET :decalage',
            $parametres + ['limite' => $limite, 'decalage' => $decalage],
        )->fetchAll());

        return ['elements' => $elements, 'total' => $total];
    }

    /**
     * @param array{etat?: string|null, type?: string|null} $filtres
     * @return Commentaire[]
     */
    public function file(array $filtres = [], int $limite = 100): array
    {
        $etat = $filtres['etat'] ?? 'en_attente';
        $conditions = ['c.etat = :etat'];
        $parametres = ['etat' => $etat, 'limite' => $limite];
        if (!empty($filtres['type'])) {
            $conditions[] = 'c.type = :type';
            $parametres['type'] = $filtres['type'];
        }
        $ordre = $etat === 'en_attente' ? 'c.cree_le ASC, c.id ASC' : 'COALESCE(c.modere_le, c.cree_le) DESC';

        return array_map([Commentaire::class, 'depuisLigne'], $this->executer(
            self::SELECT . ' WHERE ' . implode(' AND ', $conditions) . ' ORDER BY ' . $ordre . ' LIMIT :limite',
            $parametres,
        )->fetchAll());
    }

    /** @return array<string, int> */
    public function compterParEtat(): array
    {
        $resultat = ['en_attente' => 0, 'validee' => 0, 'refusee' => 0, 'traitee' => 0];
        foreach ($this->executer('SELECT etat, COUNT(*) AS nb FROM commentaire GROUP BY etat')->fetchAll() as $ligne) {
            $resultat[(string) $ligne['etat']] = (int) $ligne['nb'];
        }

        return $resultat;
    }

    public function compterEnAttente(): int
    {
        return (int) $this->executer("SELECT COUNT(*) FROM commentaire WHERE etat = 'en_attente'")->fetchColumn();
    }

    public function compterSignalementsEnAttente(): int
    {
        return (int) $this->executer("SELECT COUNT(*) FROM commentaire WHERE etat = 'en_attente' AND type = 'signalement'")->fetchColumn();
    }

    /**
     * @return array{par_type: array<string, int>, recentes: int, plus_ancienne: string|null}
     */
    public function resumeFileAttente(): array
    {
        $parType = ['commentaire' => 0, 'question' => 0, 'signalement' => 0];
        foreach ($this->executer("SELECT type, COUNT(*) AS nb FROM commentaire WHERE etat = 'en_attente' GROUP BY type")->fetchAll() as $ligne) {
            $parType[(string) $ligne['type']] = (int) $ligne['nb'];
        }
        $ligne = $this->executer(
            "SELECT SUM(cree_le >= (NOW() - INTERVAL 1 DAY)) AS recentes, MIN(cree_le) AS plus_ancienne
             FROM commentaire WHERE etat = 'en_attente'",
        )->fetch();

        return [
            'par_type'      => $parType,
            'recentes'      => (int) ($ligne['recentes'] ?? 0),
            'plus_ancienne' => isset($ligne['plus_ancienne']) ? (string) $ligne['plus_ancienne'] : null,
        ];
    }

    public function compterRefuseesAnciennes(int $mois): int
    {
        return (int) $this->executer(
            "SELECT COUNT(*) FROM commentaire WHERE etat = 'refusee' AND COALESCE(modere_le, cree_le) < (NOW() - INTERVAL :mois MONTH)",
            ['mois' => max(1, $mois)],
        )->fetchColumn();
    }

    public function purgerRefusees(int $mois): int
    {
        return $this->executer(
            "DELETE FROM commentaire WHERE etat = 'refusee' AND COALESCE(modere_le, cree_le) < (NOW() - INTERVAL :mois MONTH)",
            ['mois' => max(1, $mois)],
        )->rowCount();
    }

    /** @param list<int> $ids  @return Commentaire[] */
    public function parIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        [$in, $parametres] = $this->clauseIn($ids);

        return array_map([Commentaire::class, 'depuisLigne'], $this->executer(self::SELECT . ' WHERE c.id IN ' . $in . ' ORDER BY c.cree_le DESC', $parametres)->fetchAll());
    }

    public function enregistrer(Commentaire $c): Commentaire
    {
        $donnees = [
            'nom_auteur'    => $c->getNomAuteur(),
            'statut_auteur' => $c->getStatutAuteur(),
            'contenu'       => $c->getContenu(),
            'cree_le'       => self::dateSql($c->getCreeLe()),
            'id_salle'      => $c->getIdSalle(),
            'type'          => $c->getType()->value,
            'etat'          => $c->getEtat()->value,
            'motif'         => $c->getMotif(),
            'reponse'       => $c->getReponse(),
            'repondu_le'    => self::dateSql($c->getReponduLe()),
            'modere_le'     => self::dateSql($c->getModereLe()),
            'id_admin'      => $c->getIdAdmin(),
        ];
        if ($c->getId() === null) {
            $this->executer(
                'INSERT INTO commentaire (nom_auteur, statut_auteur, contenu, cree_le, id_salle, type, etat, motif, reponse, repondu_le, modere_le, id_admin)
                 VALUES (:nom_auteur, :statut_auteur, :contenu, :cree_le, :id_salle, :type, :etat, :motif, :reponse, :repondu_le, :modere_le, :id_admin)',
                $donnees,
            );
            $c->setId((int) $this->pdo->lastInsertId());
        } else {
            $this->executer(
                'UPDATE commentaire SET nom_auteur = :nom_auteur, statut_auteur = :statut_auteur, contenu = :contenu, cree_le = :cree_le,
                        id_salle = :id_salle, type = :type, etat = :etat, motif = :motif, reponse = :reponse,
                        repondu_le = :repondu_le, modere_le = :modere_le, id_admin = :id_admin
                 WHERE id = :id',
                $donnees + ['id' => $c->getId()],
            );
        }

        return $c;
    }

    public function supprimer(int $id): void
    {
        $this->executer('DELETE FROM commentaire WHERE id = :id', ['id' => $id]);
    }

    /** @return list<array<string, mixed>> */
    public function historique(int $limite = 50): array
    {
        return $this->executer(
            "SELECT c.id, c.type, c.etat, c.contenu, c.modere_le, c.repondu_le, s.nom AS nom_salle, a.login
             FROM commentaire c JOIN salle s ON s.id = c.id_salle LEFT JOIN administrateur a ON a.id = c.id_admin
             WHERE c.etat <> 'en_attente' OR c.reponse IS NOT NULL
             ORDER BY COALESCE(c.repondu_le, c.modere_le, c.cree_le) DESC LIMIT :limite",
            ['limite' => $limite],
        )->fetchAll();
    }

    /** @return array<string, int> */
    public function nouvellesDepuis(\DateTimeInterface $depuis): array
    {
        $resultat = ['commentaire' => 0, 'question' => 0, 'signalement' => 0];
        foreach ($this->executer('SELECT type, COUNT(*) AS nb FROM commentaire WHERE cree_le >= :depuis GROUP BY type', ['depuis' => self::dateSql($depuis)])->fetchAll() as $ligne) {
            $resultat[(string) $ligne['type']] = (int) $ligne['nb'];
        }

        return $resultat;
    }
}
