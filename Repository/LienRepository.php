<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\Lien;

final class LienRepository extends Repository
{
    public function trouver(int $id): ?Lien
    {
        $ligne = $this->executer('SELECT id, yaw, pitch, id_depart, id_arrivee FROM lien WHERE id = :id', ['id' => $id])->fetch();

        return $ligne ? Lien::depuisLigne($ligne) : null;
    }

    /** @return Lien[] */
    public function parDepart(int $idSalle): array
    {
        return array_map(
            [Lien::class, 'depuisLigne'],
            $this->executer('SELECT id, yaw, pitch, id_depart, id_arrivee FROM lien WHERE id_depart = :id ORDER BY yaw', ['id' => $idSalle])->fetchAll(),
        );
    }

    /** @return Lien[] */
    public function tous(): array
    {
        return array_map([Lien::class, 'depuisLigne'], $this->executer('SELECT id, yaw, pitch, id_depart, id_arrivee FROM lien ORDER BY id_depart, yaw')->fetchAll());
    }

    public function existe(int $idDepart, int $idArrivee, ?int $saufId = null): bool
    {
        return (bool) $this->executer(
            'SELECT COUNT(*) FROM lien WHERE id_depart = :depart AND id_arrivee = :arrivee AND id <> :sauf',
            ['depart' => $idDepart, 'arrivee' => $idArrivee, 'sauf' => $saufId ?? 0],
        )->fetchColumn();
    }

    public function enregistrer(Lien $lien): Lien
    {
        $erreurs = $lien->valider();
        if ($erreurs !== []) {
            throw new \DomainException(implode(' ', $erreurs));
        }
        if ($this->existe($lien->getIdDepart(), $lien->getIdArrivee(), $lien->getId())) {
            throw new \DomainException('Un lien existe déjà entre ces deux lieux dans ce sens.');
        }
        $donnees = [
            'yaw'        => $lien->getYaw(),
            'pitch'      => $lien->getPitch(),
            'id_depart'  => $lien->getIdDepart(),
            'id_arrivee' => $lien->getIdArrivee(),
        ];
        if ($lien->getId() === null) {
            $this->executer('INSERT INTO lien (yaw, pitch, id_depart, id_arrivee) VALUES (:yaw, :pitch, :id_depart, :id_arrivee)', $donnees);
            $lien->setId((int) $this->pdo->lastInsertId());
        } else {
            $this->executer('UPDATE lien SET yaw = :yaw, pitch = :pitch, id_depart = :id_depart, id_arrivee = :id_arrivee WHERE id = :id', $donnees + ['id' => $lien->getId()]);
        }

        return $lien;
    }

    public function supprimer(int $id): void
    {
        $this->executer('DELETE FROM lien WHERE id = :id', ['id' => $id]);
    }

    public function compter(): int
    {
        return (int) $this->executer('SELECT COUNT(*) FROM lien')->fetchColumn();
    }
}
