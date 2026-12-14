<?php

declare(strict_types=1);

namespace App\Model\Enum;

enum TypeContribution: string
{
    case COMMENTAIRE = 'commentaire';
    case QUESTION = 'question';
    case SIGNALEMENT = 'signalement';

    public function libelle(): string
    {
        return match ($this) {
            self::COMMENTAIRE => 'Commentaire',
            self::QUESTION    => 'Question',
            self::SIGNALEMENT => 'Signalement',
        };
    }

    public function estPubliable(): bool
    {
        return $this !== self::SIGNALEMENT;
    }
}
