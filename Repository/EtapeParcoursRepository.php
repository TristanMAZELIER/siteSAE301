<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\EtapeParcours;

final class EtapeParcoursRepository extends Repository
{
    /** @return EtapeParcours[]*/
    public function parFormation(int $idFormation): array
    {
        return array_map(
            [EtapeParcours::class, 'depuisLigne'],
            $this->executer(
                'SELECT id_formation, id_salle, ordre, texte_guide, priorite, duree FROM etape WHERE id_formation = :id ORDER BY ordre',
                ['id' => $idFormation],
            )->fetchAll(),
        );
    }

    /** @return array<int, list<EtapeParcours>> */
    public function toutesParFormation(): array
    {
        $resultat = [];
        foreach ($this->executer('SELECT id_formation, id_salle, ordre, texte_guide, priorite, duree FROM etape ORDER BY id_formation, ordre')->fetchAll() as $ligne) {
            $resultat[(int) $ligne['id_formation']][] = EtapeParcours::depuisLigne($ligne);
        }

        return $resultat;
    }

    /**
     * @param EtapeParcours[] $etapes
     */
    public function remplacerParcours(int $idFormation, array $etapes): void
    {
        $this->transaction(function () use ($idFormation, $etapes): void {
            $this->executer('DELETE FROM etape WHERE id_formation = :id', ['id' => $idFormation]);
            $ordre = 1;
            foreach ($etapes as $etape) {
                $this->executer(
                    'INSERT INTO etape (id_formation, id_salle, ordre, texte_guide, priorite, duree)
                     VALUES (:formation, :salle, :ordre, :texte, :priorite, :duree)',
                    [
                        'formation' => $idFormation,
                        'salle'     => $etape->getIdSalle(),
                        'ordre'     => $ordre++,
                        'texte'     => $etape->getTexteGuide(),
                        'priorite'  => $etape->getPriorite()->value,
                        'duree'     => $etape->getDuree(),
                    ],
                );
            }
        });
    }

    /** @return list<int>*/
    public function formationsDeSalle(int $idSalle): array
    {
        return array_map('intval', array_column(
            $this->executer('SELECT id_formation FROM etape WHERE id_salle = :id', ['id' => $idSalle])->fetchAll(),
            'id_formation',
        ));
    }
}
