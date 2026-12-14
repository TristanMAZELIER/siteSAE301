<?php

declare(strict_types=1);

namespace App\Model\Enum;

use App\Core\Config;

enum DureeVisite: string
{
    case LIBRE = 'libre';
    case EXPRESS_10 = 'express_10';
    case EXPRESS_5 = 'express_5';

    public function libelle(): string
    {
        return match ($this) {
            self::LIBRE      => 'Visite complète, à ton rythme',
            self::EXPRESS_10 => 'Express 10 minutes',
            self::EXPRESS_5  => 'Express 5 minutes',
        };
    }

    public function budget(): ?int
    {
        return match ($this) {
            self::LIBRE      => null,
            self::EXPRESS_10 => (int) Config::get('visite.budgets.express_10', 600),
            self::EXPRESS_5  => (int) Config::get('visite.budgets.express_5', 300),
        };
    }
}
