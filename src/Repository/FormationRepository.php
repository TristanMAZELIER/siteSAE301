<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\Formation;

final class FormationRepository extends Repository
{
    private EtapeParcoursRepository $etapes;

    public function __construct(?\PDO $pdo = null)
    {
        parent::__construct($pdo);
        $this->etapes = new EtapeParcoursRepository($this->pdo);
    }

    public function trouver(int $id, bool $avecEtapes = true): ?Formation
    {
        $ligne = $this->executer('SELECT id, code, nom, brouillon FROM formation WHERE id = :id', ['id' => $id])->fetch();
        if (!$ligne) {
            return null;
        }
        $formation = $this->hydrater($ligne);
        if ($avecEtapes) {
            $formation->setEtapes($this->etapes->parFormation($id));
        }

        return $formation;
    }

    public function trouverParCode(string $code): ?Formation
    {
        $id = $this->executer('SELECT id FROM formation WHERE code = :code', ['code' => strtoupper($code)])->fetchColumn();

        return $id === false ? null : $this->trouver((int) $id);
    }

    /** @return Formation[] */
    public function toutes(): array
    {
        $etapes = $this->etapes->toutesParFormation();
        $formations = [];
        foreach ($this->executer('SELECT id, code, nom, brouillon FROM formation ORDER BY id')->fetchAll() as $ligne) {
            $formation = $this->hydrater($ligne);
            $formation->setEtapes($etapes[(int) $ligne['id']] ?? []);
            $formations[] = $formation;
        }

        return $formations;
    }

    public function enregistrer(Formation $formation): Formation
    {
        $erreurs = $formation->valider();
        if ($erreurs !== []) {
            throw new \DomainException(implode(' ', $erreurs));
        }
        $doublon = $this->executer(
            'SELECT COUNT(*) FROM formation WHERE code = :code AND id <> :id',
            ['code' => $formation->getCode(), 'id' => $formation->getId() ?? 0],
        )->fetchColumn();
        if ($doublon) {
            throw new \DomainException('Ce code de formation est déjà utilisé.');
        }
        if ($formation->getId() === null) {
            $this->executer('INSERT INTO formation (code, nom) VALUES (:code, :nom)', ['code' => $formation->getCode(), 'nom' => $formation->getNom()]);
            $formation->setId((int) $this->pdo->lastInsertId());
        } else {
            $this->executer('UPDATE formation SET code = :code, nom = :nom WHERE id = :id', ['code' => $formation->getCode(), 'nom' => $formation->getNom(), 'id' => $formation->getId()]);
        }

        return $formation;
    }

    public function supprimer(int $id): void
    {
        $this->executer('DELETE FROM formation WHERE id = :id', ['id' => $id]);
    }

    public function enregistrerBrouillon(int $id, ?string $json): void
    {
        $this->executer('UPDATE formation SET brouillon = :brouillon WHERE id = :id', ['brouillon' => $json, 'id' => $id]);
    }

    /** @param array<string, mixed> $ligne */
    private function hydrater(array $ligne): Formation
    {
        $formation = new Formation((int) $ligne['id'], (string) $ligne['code'], (string) $ligne['nom']);
        $formation->setBrouillon($ligne['brouillon'] ?? null);

        return $formation;
    }
}
