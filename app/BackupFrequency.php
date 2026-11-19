<?php

namespace App;

/** Supported automatic backup cadences. */
enum BackupFrequency: string
{
    case DAILY = 'daily';
    case WEEKLY = 'weekly';
    case MONTHLY = 'monthly';

    public function label(): string
    {
        return match ($this) {
            self::DAILY => 'Diario',
            self::WEEKLY => 'Semanal',
            self::MONTHLY => 'Mensual',
        };
    }

    /** Human-readable explanation of when the schedule fires. */
    public function description(): string
    {
        return match ($this) {
            self::DAILY => 'Todos los días a la hora indicada.',
            self::WEEKLY => 'Cada lunes a la hora indicada.',
            self::MONTHLY => 'El primer día de cada mes a la hora indicada.',
        };
    }
}
