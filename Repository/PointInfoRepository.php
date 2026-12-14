<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\PointInfo;

final class PointInfoRepository extends Repository
{
    public function trouver(int $id): ?PointInfo
    {
        $ligne = $this->executer('SELECT id, titre, contenu, yaw, pitch, id_salle FROM point_info WHERE id = :id', ['id' => $id])->fetch();

        return $ligne ? PointInfo::depuisLigne($ligne) : null;
    }

    /** @return PointInfo[] */
    public function parSalle(int $idSalle): array
    {
        return array_map(
            [PointInfo::class, 'depuisLigne'],
            $this->executer('SELECT id, titre, contenu, yaw, pitch, id_salle FROM point_info WHERE id_salle = :id ORDER BY yaw', ['id' => $idSalle])->fetchAll(),
        );
    }

    public function enregistrer(PointInfo $point): PointInfo
    {
        $erreurs = $point->valider();
        if ($erreurs !== []) {
            throw new \DomainException(implode(' ', $erreurs));
        }
        $donnees = [
            'titre'    => $point->getTitre(),
            'contenu'  => $point->getContenu(),
            'yaw'      => $point->getYaw(),
            'pitch'    => $point->getPitch(),
            'id_salle' => $point->getIdSalle(),
        ];
        if ($point->getId() === null) {
            $this->executer('INSERT INTO point_info (titre, contenu, yaw, pitch, id_salle) VALUES (:titre, :contenu, :yaw, :pitch, :id_salle)', $donnees);
            $point->setId((int) $this->pdo->lastInsertId());
        } else {
            $this->executer('UPDATE point_info SET titre = :titre, contenu = :contenu, yaw = :yaw, pitch = :pitch, id_salle = :id_salle WHERE id = :id', $donnees + ['id' => $point->getId()]);
        }

        return $point;
    }

    public function supprimer(int $id): void
    {
        $this->executer('DELETE FROM point_info WHERE id = :id', ['id' => $id]);
    }

    /** @return list<array{yaw: float, pitch: float}> */
    public function positions(int $idSalle): array
    {
        return array_map(
            static fn (array $l): array => ['yaw' => (float) $l['yaw'], 'pitch' => (float) $l['pitch']],
            $this->executer('SELECT yaw, pitch FROM point_info WHERE id_salle = :id', ['id' => $idSalle])->fetchAll(),
        );
    }
}
