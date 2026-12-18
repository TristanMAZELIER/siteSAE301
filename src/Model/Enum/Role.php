<?php

declare(strict_types=1);

namespace App\Model\Enum;

enum Role: string
{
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
