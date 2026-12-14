<?php

declare(strict_types=1);

namespace App\Model\Enum;

enum Departement: string
{
    case CHIMIE = 'chimie';
    case MMI = 'mmi';
    case INFO = 'info';
    case INSPE = 'inspe';
    case COMMUN = 'commun';

    public function libelle(): string
    {
        return match ($this) {
            self::CHIMIE => 'Chimie',
            self::MMI    => 'MMI',
            self::INFO   => 'Informatique',
            self::INSPE  => 'INSPÉ',
            self::COMMUN => 'Espace commun',
        };
    }

    public function couleur(): string
    {
        return match ($this) {
            self::CHIMIE => 'vert',
            self::MMI    => 'rouge',
            self::INFO   => 'bleu',
            self::INSPE  => 'violet',
            self::COMMUN => 'noir',
        };
    }
}
