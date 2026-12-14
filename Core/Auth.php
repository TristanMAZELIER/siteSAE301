<?php

declare(strict_types=1);

namespace App\Core;

use App\Model\Administrateur;
use App\Model\Enum\Role;
use App\Repository\AdministrateurRepository;

final class Auth
{
    private const CLE_SESSION = 'admin';
    private const CLE_CSRF = '_csrf';
    private const HASH_FACTICE = '$2y$10$vPgyLbqtKRrH1m7FSLHNiePzhYylMs9/H2yBc4UZMQMlLlNyaB1tC';

    private AdministrateurRepository $repository;
    private ?Administrateur $courant = null;

    public function __construct(?AdministrateurRepository $repository = null)
    {
        $this->repository = $repository ?? new AdministrateurRepository();
    }

    /**
     * @throws HttpException
     */
    public function connecter(string $login, string $motDePasse): Administrateur
    {
        $admin = $this->repository->trouverParLogin($login);
        if ($admin === null) {
            password_verify($motDePasse, self::HASH_FACTICE);
            throw new HttpException(401, 'Identifiant ou mot de passe incorrect.');
        }

        if ($admin->estBloque()) {
            throw new HttpException(423, sprintf(
                'Compte bloqué après 5 tentatives infructueuses. Réessayez après %s.',
                $admin->getBloqueJusqua()?->format('H\hi'),
            ));
        }

        if (!$admin->verifierMotDePasse($motDePasse)) {
            $admin->enregistrerEchec();
            $this->repository->enregistrerTentative($admin);
            if ($admin->estBloque()) {
                throw new HttpException(423, sprintf(
                    'Trop de tentatives : le compte est bloqué pendant %d minutes (jusqu’à %s).',
                    Administrateur::MINUTES_BLOCAGE,
                    $admin->getBloqueJusqua()?->format('H\hi'),
                ));
            }
            $restantes = Administrateur::ECHECS_MAX - $admin->getEchecs();
            throw new HttpException(401, sprintf(
                'Identifiant ou mot de passe incorrect. %d tentative%s avant blocage temporaire.',
                $restantes,
                $restantes > 1 ? 's' : '',
            ));
        }

        $admin->reinitialiserEchecs();
        if ($admin->doitEtreRehache()) {
            $admin->setMotDePasseHash(password_hash($motDePasse, PASSWORD_DEFAULT));
            $this->repository->enregistrer($admin);
        } else {
            $this->repository->enregistrerTentative($admin);
        }

        session_regenerate_id(true);
        $_SESSION[self::CLE_SESSION] = ['id' => $admin->getId(), 'derniere_activite' => time()];
        unset($_SESSION[self::CLE_CSRF]);
        $this->courant = $admin;

        return $admin;
    }

    public function deconnecter(): void
    {
        unset($_SESSION[self::CLE_SESSION]);
        $this->courant = null;
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        unset($_SESSION[self::CLE_CSRF]);
    }

    public function utilisateur(): ?Administrateur
    {
        if ($this->courant !== null) {
            return $this->courant;
        }
        $session = $_SESSION[self::CLE_SESSION] ?? null;
        if (!is_array($session) || !isset($session['id'])) {
            return null;
        }
        $inactivite = (int) Config::get('app.admin_inactivite', 1800);
        if (time() - (int) ($session['derniere_activite'] ?? 0) > $inactivite) {
            $this->deconnecter();

            return null;
        }
        $admin = $this->repository->trouver((int) $session['id']);
        if ($admin === null) {
            $this->deconnecter();

            return null;
        }
        $_SESSION[self::CLE_SESSION]['derniere_activite'] = time();

        return $this->courant = $admin;
    }

    public function estConnecte(): bool
    {
        return $this->utilisateur() !== null;
    }

    /** @throws HttpException 401 */
    public function exigerConnexion(): Administrateur
    {
        $admin = $this->utilisateur();
        if ($admin === null) {
            throw new HttpException(401, 'Connexion requise.');
        }

        return $admin;
    }

    /** @throws HttpException */
    public function exigerRole(Role ...$roles): Administrateur
    {
        $admin = $this->exigerConnexion();
        if (!in_array($admin->getRole(), $roles, true)) {
            throw HttpException::interdit('Votre rôle ne permet pas cette action.');
        }

        return $admin;
    }

    public static function jetonCsrf(): string
    {
        if (empty($_SESSION[self::CLE_CSRF]) || !is_string($_SESSION[self::CLE_CSRF])) {
            $_SESSION[self::CLE_CSRF] = bin2hex(random_bytes(32));
        }

        return $_SESSION[self::CLE_CSRF];
    }

    public static function verifierCsrf(?string $jeton): bool
    {
        $attendu = $_SESSION[self::CLE_CSRF] ?? null;

        return is_string($attendu) && is_string($jeton) && $jeton !== '' && hash_equals($attendu, $jeton);
    }

    /** @throws HttpException 403 */
    public static function exigerCsrf(?string $jeton): void
    {
        if (!self::verifierCsrf($jeton)) {
            throw new HttpException(403, 'Jeton de sécurité invalide ou expiré : rechargez la page.');
        }
    }
}
