<?php

declare(strict_types=1);

namespace App\Model\Enum;

enum EtatDemande: string
{
    case EN_ATTENTE = 'en_attente';
    case ACCEPTEE = 'acceptee';
    case REFUSEE = 'refusee';

    public function libelle(): string
    {
        return match ($this) {
            self::EN_ATTENTE => 'En attente',
            self::ACCEPTEE   => 'Acceptée',
            self::REFUSEE    => 'Refusée',
        };
    }
}
