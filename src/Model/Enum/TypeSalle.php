<?php

declare(strict_types=1);

namespace App\Model\Enum;

enum TypeSalle: string
{
    case SALLE = 'salle';
    case COULOIR = 'couloir';

    public function libelle(): string
    {
        return match ($this) {
            self::SALLE   => 'Salle',
            self::COULOIR => 'Couloir / zone de passage',
        };
    }
}
