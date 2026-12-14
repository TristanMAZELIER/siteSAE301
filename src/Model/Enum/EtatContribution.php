<?php

declare(strict_types=1);

namespace App\Model\Enum;

enum EtatContribution: string
{
    case EN_ATTENTE = 'en_attente';
    case VALIDEE = 'validee';
    case REFUSEE = 'refusee';
    case TRAITEE = 'traitee';

    public function libelle(): string
    {
        return match ($this) {
            self::EN_ATTENTE => 'En attente',
            self::VALIDEE    => 'Publiée',
            self::REFUSEE    => 'Refusée',
            self::TRAITEE    => 'Traitée',
        };
    }
}
