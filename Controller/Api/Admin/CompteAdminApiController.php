<?php

declare(strict_types=1);

namespace App\Controller\Api\Admin;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Model\Administrateur;
use App\Model\Enum\Role;
use App\Repository\AdministrateurRepository;


final class CompteAdminApiController extends AdminApiController
{
    protected function executer(Request $requete, Administrateur $admin): Response
    {
        $comptes = new AdministrateurRepository();

        return match ($requete->methode()) {
            'GET'    => self::ok(['comptes' => array_map(static fn (Administrateur $a): array => $a->toArray(), $comptes->tous())]),
            'POST'   => self::ok(['compte' => self::creer($requete->corps(), $comptes)->toArray()], 201),
            'PUT'    => self::ok(['compte' => self::modifier((int) $requete->entier('id', 0), $requete->corps(), $comptes, $admin)->toArray()]),
            'DELETE' => $this->supprimer((int) $requete->entier('id', 0), $comptes, $admin),
            default  => throw self::methodeNonAutorisee(),
        };
    }

    /** @param array<string, mixed> $donnees */
    public static function creer(array $donnees, AdministrateurRepository $comptes): Administrateur
    {
        $role = Role::tryFrom((string) ($donnees['role'] ?? ''));
        $compte = new Administrateur(null, (string) ($donnees['login'] ?? ''), '', 0, null, $role ?? Role::MODERATEUR);
        $erreurs = $compte->valider();
        if ($role === null) {
            $erreurs['role'] = 'Rôle inconnu.';
        }
        $mdp = (string) ($donnees['mot_de_passe'] ?? '');
        $erreursMdp = Administrateur::controlerMotDePasse($mdp);
        if ($erreursMdp !== []) {
            $erreurs['mot_de_passe'] = implode(' ', $erreursMdp);
        }
        if ($erreurs !== []) {
            throw HttpException::validation($erreurs);
        }
        $compte->definirMotDePasse($mdp);

        return $comptes->enregistrer($compte);
    }

    /** @param array<string, mixed> $donnees */
    public static function modifier(int $id, array $donnees, AdministrateurRepository $comptes, Administrateur $courant): Administrateur
    {
        $compte = $comptes->trouver($id) ?? throw HttpException::introuvable('Compte introuvable.');
        if (!empty($donnees['role'])) {
            $role = Role::tryFrom((string) $donnees['role']) ?? throw HttpException::validation(['role' => 'Rôle inconnu.']);
            if ($compte->getId() === $courant->getId() && $role !== Role::ADMIN) {
                throw HttpException::validation(['role' => 'Vous ne pouvez pas retirer votre propre rôle d’administrateur.']);
            }
            if ($compte->estAdmin() && $role !== Role::ADMIN && $comptes->compterAdmins() <= 1) {
                throw HttpException::validation(['role' => 'Il doit rester au moins un administrateur.']);
            }
            $compte->setRole($role);
        }
        if (!empty($donnees['mot_de_passe'])) {
            $erreurs = Administrateur::controlerMotDePasse((string) $donnees['mot_de_passe']);
            if ($erreurs !== []) {
                throw HttpException::validation(['mot_de_passe' => implode(' ', $erreurs)]);
            }
            $compte->definirMotDePasse((string) $donnees['mot_de_passe']);
        }
        if (!empty($donnees['debloquer'])) {
            $compte->reinitialiserEchecs();
        }

        return $comptes->enregistrer($compte);
    }

    private function supprimer(int $id, AdministrateurRepository $comptes, Administrateur $courant): Response
    {
        $compte = $comptes->trouver($id) ?? throw HttpException::introuvable('Compte introuvable.');
        if ($compte->getId() === $courant->getId()) {
            throw HttpException::validation(['id' => 'Vous ne pouvez pas supprimer votre propre compte.']);
        }
        if ($compte->estAdmin() && $comptes->compterAdmins() <= 1) {
            throw HttpException::validation(['id' => 'Il doit rester au moins un administrateur.']);
        }
        $comptes->supprimer($id);

        return self::ok(['message' => sprintf('Le compte « %s » a été supprimé.', $compte->getLogin())]);
    }
}
