<?php

namespace App\Enums;

/**
 * Status possíveis de uma sessão (agendamento).
 */
enum AppointmentStatus: string
{
    case Scheduled = 'scheduled';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
    case RescheduleRequested = 'reschedule_requested';

    /**
     * Lista de valores aceitos, útil para validação.
     *
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
