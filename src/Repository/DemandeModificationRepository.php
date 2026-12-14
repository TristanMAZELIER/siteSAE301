<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\DemandeModification;

final class DemandeModificationRepository extends Repository
{
    private const SELECT = 'SELECT d.id, d.nom, d.email, d.statut_auteur, d.champ, d.valeur_proposee, d.valeur_retenue, d.etat,
                                   d.cree_le, d.traitee_le, d.id_salle, d.id_admin, d.motif, s.nom AS nom_salle
                            FROM demande_modification d JOIN salle s ON s.id = d.id_salle';

    public function trouver(int $id): ?DemandeModification
    {
        $ligne = $this->executer(self::SELECT . ' WHERE d.id = :id', ['id' => $id])->fetch();

        return $ligne ? DemandeModification::depuisLigne($ligne) : null;
    }

    /** @return DemandeModification[] */
    public function parEtat(string $etat = 'en_attente', int $limite = 100): array
    {
        $ordre = $etat === 'en_attente' ? 'd.cree_le ASC, d.id ASC' : 'd.traitee_le DESC';

        return array_map([DemandeModification::class, 'depuisLigne'], $this->executer(
            self::SELECT . ' WHERE d.etat = :etat ORDER BY ' . $ordre . ' LIMIT :limite',
            ['etat' => $etat, 'limite' => $limite],
        )->fetchAll());
    }

    /** @param list<int> $ids  @return DemandeModification[] */
    public function parIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        [$in, $parametres] = $this->clauseIn($ids);

        return array_map([DemandeModification::class, 'depuisLigne'], $this->executer(self::SELECT . ' WHERE d.id IN ' . $in . ' ORDER BY d.cree_le DESC', $parametres)->fetchAll());
    }

    public function compterEnAttente(): int
    {
        return (int) $this->executer("SELECT COUNT(*) FROM demande_modification WHERE etat = 'en_attente'")->fetchColumn();
    }

    public function compterRefuseesAnciennes(int $mois): int
    {
        return (int) $this->executer(
            "SELECT COUNT(*) FROM demande_modification WHERE etat = 'refusee' AND COALESCE(traitee_le, cree_le) < (NOW() - INTERVAL :mois MONTH)",
            ['mois' => max(1, $mois)],
        )->fetchColumn();
    }

    public function purgerRefusees(int $mois): int
    {
        return $this->executer(
            "DELETE FROM demande_modification WHERE etat = 'refusee' AND COALESCE(traitee_le, cree_le) < (NOW() - INTERVAL :mois MONTH)",
            ['mois' => max(1, $mois)],
        )->rowCount();
    }

    /** @return array<string, int> */
    public function compterParEtat(): array
    {
        $resultat = ['en_attente' => 0, 'acceptee' => 0, 'refusee' => 0];
        foreach ($this->executer('SELECT etat, COUNT(*) AS nb FROM demande_modification GROUP BY etat')->fetchAll() as $ligne) {
            $resultat[(string) $ligne['etat']] = (int) $ligne['nb'];
        }

        return $resultat;
    }

    public function enregistrer(DemandeModification $d): DemandeModification
    {
        $donnees = [
            'nom'             => $d->getNom(),
            'email'           => null,
            'statut_auteur'   => $d->getStatutAuteur(),
            'champ'           => $d->getChamp(),
            'valeur_proposee' => $d->getValeurProposee(),
            'valeur_retenue'  => $d->getValeurRetenue(),
            'etat'            => $d->getEtat()->value,
            'cree_le'         => self::dateSql($d->getCreeLe()),
            'traitee_le'      => self::dateSql($d->getTraiteeLe()),
            'id_salle'        => $d->getIdSalle(),
            'id_admin'        => $d->getIdAdmin(),
            'motif'           => $d->getMotif(),
        ];
        if ($d->getId() === null) {
            $this->executer(
                'INSERT INTO demande_modification (nom, email, statut_auteur, champ, valeur_proposee, valeur_retenue, etat, cree_le, traitee_le, id_salle, id_admin, motif)
                 VALUES (:nom, :email, :statut_auteur, :champ, :valeur_proposee, :valeur_retenue, :etat, :cree_le, :traitee_le, :id_salle, :id_admin, :motif)',
                $donnees,
            );
            $d->setId((int) $this->pdo->lastInsertId());
        } else {
            $this->executer(
                'UPDATE demande_modification SET nom = :nom, email = :email, statut_auteur = :statut_auteur, champ = :champ,
                        valeur_proposee = :valeur_proposee, valeur_retenue = :valeur_retenue, etat = :etat, cree_le = :cree_le,
                        traitee_le = :traitee_le, id_salle = :id_salle, id_admin = :id_admin, motif = :motif
                 WHERE id = :id',
                $donnees + ['id' => $d->getId()],
            );
        }

        return $d;
    }

    public function supprimer(int $id): void
    {
        $this->executer('DELETE FROM demande_modification WHERE id = :id', ['id' => $id]);
    }
}
