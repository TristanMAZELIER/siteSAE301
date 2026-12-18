<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\Administrateur;

final class AdministrateurRepository extends Repository
{
    private const COLONNES = 'id, login, mot_de_passe_hash, echecs, bloque_jusqua, role';

    public function trouver(int $id): ?Administrateur
    {
        $ligne = $this->executer('SELECT ' . self::COLONNES . ' FROM administrateur WHERE id = :id', ['id' => $id])->fetch();

        return $ligne ? Administrateur::depuisLigne($ligne) : null;
    }

    public function trouverParLogin(string $login): ?Administrateur
    {
        $ligne = $this->executer('SELECT ' . self::COLONNES . ' FROM administrateur WHERE login = :login', ['login' => trim($login)])->fetch();

        return $ligne ? Administrateur::depuisLigne($ligne) : null;
    }

    /** @return Administrateur[] */
    public function tous(): array
    {
        return array_map([Administrateur::class, 'depuisLigne'], $this->executer('SELECT ' . self::COLONNES . ' FROM administrateur ORDER BY role, login')->fetchAll());
    }

    public function enregistrer(Administrateur $a): Administrateur
    {
        $erreurs = $a->valider();
        if ($erreurs !== []) {
            throw new \DomainException(implode(' ', $erreurs));
        }
        $doublon = $this->executer(
            'SELECT COUNT(*) FROM administrateur WHERE login = :login AND id <> :id',
            ['login' => $a->getLogin(), 'id' => $a->getId() ?? 0],
        )->fetchColumn();
        if ($doublon) {
            throw new \DomainException('Cet identifiant est déjà utilisé.');
        }
        $donnees = [
            'login'  => $a->getLogin(),
            'hash'   => $a->getMotDePasseHash(),
            'echecs' => $a->getEchecs(),
            'bloque' => self::dateSql($a->getBloqueJusqua()),
            'role'   => $a->getRole()->value,
        ];
        if ($a->getId() === null) {
            $this->executer('INSERT INTO administrateur (login, mot_de_passe_hash, echecs, bloque_jusqua, role) VALUES (:login, :hash, :echecs, :bloque, :role)', $donnees);
            $a->setId((int) $this->pdo->lastInsertId());
        } else {
            $this->executer('UPDATE administrateur SET login = :login, mot_de_passe_hash = :hash, echecs = :echecs, bloque_jusqua = :bloque, role = :role WHERE id = :id', $donnees + ['id' => $a->getId()]);
        }

        return $a;
    }

    public function enregistrerTentative(Administrateur $a): void
    {
        $this->executer(
            'UPDATE administrateur SET echecs = :echecs, bloque_jusqua = :bloque WHERE id = :id',
            ['echecs' => $a->getEchecs(), 'bloque' => self::dateSql($a->getBloqueJusqua()), 'id' => $a->getId()],
        );
    }

    public function supprimer(int $id): void
    {
        $this->executer('DELETE FROM administrateur WHERE id = :id', ['id' => $id]);
    }

    public function compterAdmins(): int
    {
        return (int) $this->executer("SELECT COUNT(*) FROM administrateur WHERE role = 'admin'")->fetchColumn();
    }
}