<?php
enum Role: string {
    case ADMIN = 'admin';
    case MODERATEUR = 'moderateur';

    public function libelle(): string
    {
        return match ($this) {
            self::ADMIN      => 'Administrateur',
            self::MODERATEUR => 'Modérateur',
        };
    }
}
?>