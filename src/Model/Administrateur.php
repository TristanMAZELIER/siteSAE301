<?php
declare(strict_types=1);
namespace App\Model;

use App\Model\Enum\Role;


class Administrateur{
    private ?int $id;
    private string $login;
    private string $motDePasseHash;
    private int $echecs;
    private ?\DateTime $bloqueJusqua;
    private Role $role;

    public const LONGUEUR_MIN_MOT_DE_PASSE = 12;
    public const ECHECS_MAX = 5;
    public const MINUTES_BLOCAGE = 15;

    public function __construct(?int $id, string $login, string $motDePasseHash, int $echecs = 0, ?\DateTime $bloqueJusqua = null, Role $role = Role::MODERATEUR){
        $this->id = $id;
        $this->login = trim($login);
        $this->motDePasseHash = $motDePasseHash;
        $this->echecs = $echecs;
        $this->bloqueJusqua = $bloqueJusqua;
        $this->role = $role;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): void
    {
        $this->id = $id;
    }

    public function getLogin(): string
    {
        return $this->login;
    }

    public function setLogin(string $login): void
    {
        $this->login = trim($login);
    }

    public function getMotDePasseHash(): string
    {
        return $this->motDePasseHash;
    }

    public function setMotDePasseHash(string $motDePasseHash): void
    {
        $this->motDePasseHash = $motDePasseHash;
    }

    public function getEchecs(): int
    {
        return $this->echecs;
    }

    public function setEchecs(int $echecs): void
    {
        $this->echecs = $echecs;
    }

    public function getBloqueJusqua(): ?\DateTime
    {
        return $this->bloqueJusqua;
    }

    public function setBloqueJusqua(?\DateTime $bloqueJusqua): void
    {
        $this->bloqueJusqua = $bloqueJusqua;
    }

    public function getRole(): Role
    {
        return $this->role;
    }

    public function setRole(Role $role): void
    {
        $this->role = $role;
    }

    public function estAdmin(): bool
    {
        return $this->role === Role::ADMIN;
    }

    public function estModerateur(): bool
    {
        return $this->role === Role::MODERATEUR;
    }


    public function verifierMotDePasse(string $m): bool{
        return password_verify($m, $this->motDePasseHash);
    }

    public function definirMotDePasse(string $motDePasse): void
    {
        $erreurs = self::controlerMotDePasse($motDePasse);
        if ($erreurs !== []) {
            throw new \DomainException(implode(' ', $erreurs));
        }
        $this->motDePasseHash = password_hash($motDePasse, PASSWORD_DEFAULT);
    }

    /** @return list<string> */
    public static function controlerMotDePasse(string $motDePasse): array
    {
        $erreurs = [];
        if (mb_strlen($motDePasse) < self::LONGUEUR_MIN_MOT_DE_PASSE) {
            $erreurs[] = 'Le mot de passe doit contenir au moins 12 caractères.';
        }
        if (mb_strlen($motDePasse) > 128) {
            $erreurs[] = 'Le mot de passe ne doit pas dépasser 128 caractères.';
        }

        return $erreurs;
    }

    public function doitEtreRehache(): bool
    {
        return password_needs_rehash($this->motDePasseHash, PASSWORD_DEFAULT);
    }

    public function estBloque(?\DateTimeInterface $maintenant = null): bool
    {
        $maintenant ??= new \DateTime();

        return $this->bloqueJusqua !== null && $this->bloqueJusqua > $maintenant;
    }

    public function enregistrerEchec(?\DateTime $maintenant = null): void
    {
        $maintenant ??= new \DateTime();
        $this->echecs++;
        if ($this->echecs >= self::ECHECS_MAX) {
            $this->bloqueJusqua = (clone $maintenant)->modify('+' . self::MINUTES_BLOCAGE . ' minutes');
            $this->echecs = 0;
        }
    }

    public function reinitialiserEchecs(): void
    {
        $this->echecs = 0;
        $this->bloqueJusqua = null;
    }

    /** @return array<string, string> */
    public function valider(): array
    {
        $erreurs = [];
        if (!preg_match('/^[a-zA-Z0-9._-]{3,60}$/', $this->login)) {
            $erreurs['login'] = 'L’identifiant doit contenir 3 à 60 caractères (lettres, chiffres, point, tiret).';
        }

        return $erreurs;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id'            => $this->id,
            'login'         => $this->login,
            'role'          => $this->role->value,
            'role_libelle'  => $this->role->libelle(),
            'echecs'        => $this->echecs,
            'bloque_jusqua' => $this->bloqueJusqua?->format(\DateTimeInterface::ATOM),
            'est_bloque'    => $this->estBloque(),
        ];
    }

    /** @param array<string, mixed> $ligne */
    public static function depuisLigne(array $ligne): self
    {
        return new self(
            (int) $ligne['id'],
            (string) $ligne['login'],
            (string) $ligne['mot_de_passe_hash'],
            (int) $ligne['echecs'],
            !empty($ligne['bloque_jusqua']) ? new \DateTime((string) $ligne['bloque_jusqua']) : null,
            Role::tryFrom((string) ($ligne['role'] ?? '')) ?? Role::MODERATEUR,
        );
    }
}
