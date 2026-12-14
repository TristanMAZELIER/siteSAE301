<?php

declare(strict_types=1);

namespace App\Model\Enum;

/** Priorité d'une étape dans un parcours : les étapes facultatives sautent en premier en mode express. */
enum PrioriteEtape: string
{
    case ESSENTIELLE = 'essentielle';
    case FACULTATIVE = 'facultative';

    public function libelle(): string
    {
        return match ($this) {
            self::ESSENTIELLE => 'Essentielle',
            self::FACULTATIVE => 'Facultative',
        };
    }
}
?>