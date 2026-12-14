<?php

declare(strict_types=1);

namespace App\Repository;

use App\Core\Database;
use PDO;
use PDOStatement;


abstract class Repository
{
    protected PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getInstance()->getConnexion();
    }

    /** @param array<string|int, mixed> $parametres */
    protected function executer(string $sql, array $parametres = []): PDOStatement
    {
        $requete = $this->pdo->prepare($sql);
        foreach ($parametres as $cle => $valeur) {
            $nom = is_int($cle) ? $cle + 1 : ':' . ltrim((string) $cle, ':');
            $type = match (true) {
                is_int($valeur)  => PDO::PARAM_INT,
                is_bool($valeur) => PDO::PARAM_INT,
                $valeur === null => PDO::PARAM_NULL,
                default          => PDO::PARAM_STR,
            };
            $requete->bindValue($nom, is_bool($valeur) ? (int) $valeur : $valeur, $type);
        }
        $requete->execute();

        return $requete;
    }

    /**
     * @param list<int> $valeurs
     * @return array{0: string, 1: array<string, int>}
     */
    protected function clauseIn(array $valeurs, string $prefixe = 'p'): array
    {
        $parametres = [];
        foreach (array_values($valeurs) as $i => $valeur) {
            $parametres[$prefixe . $i] = (int) $valeur;
        }
        if ($parametres === []) {
            return ['(NULL)', []];
        }

        return ['(:' . implode(', :', array_keys($parametres)) . ')', $parametres];
    }

    /** @template T  @param callable(): T $operation  @return T */
    public function transaction(callable $operation): mixed
    {
        $dejaEnCours = $this->pdo->inTransaction();
        if (!$dejaEnCours) {
            $this->pdo->beginTransaction();
        }
        try {
            $resultat = $operation();
            if (!$dejaEnCours) {
                $this->pdo->commit();
            }

            return $resultat;
        } catch (\Throwable $e) {
            if (!$dejaEnCours && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    protected static function dateSql(?\DateTimeInterface $date): ?string
    {
        return $date?->format('Y-m-d H:i:s');
    }
}
