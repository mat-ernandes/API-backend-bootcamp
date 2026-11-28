<?php

namespace Database\Seeders;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Patient;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Dados de demonstração (fictícios). NÃO é chamado pelo DatabaseSeeder.
 * Uso: php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $patients = Patient::factory()->count(5)->create();

        $tomorrow = Carbon::tomorrow();
        $inThreeDays = Carbon::today()->addDays(3);

        // [paciente, início, status] — horários sem sobreposição.
        $sessions = [
            [0, $tomorrow->copy()->setTime(9, 0), AppointmentStatus::Scheduled],
            [1, $tomorrow->copy()->setTime(10, 0), AppointmentStatus::Confirmed],
            [2, $tomorrow->copy()->setTime(14, 0), AppointmentStatus::Scheduled],
            [3, $inThreeDays->copy()->setTime(9, 0), AppointmentStatus::RescheduleRequested],
            [4, $inThreeDays->copy()->setTime(11, 0), AppointmentStatus::Cancelled],
            [0, $inThreeDays->copy()->setTime(15, 0), AppointmentStatus::Scheduled],
        ];

        foreach ($sessions as [$index, $startsAt, $status]) {
            Appointment::factory()
                ->for($patients[$index])
                ->at($startsAt)
                ->status($status)
                ->create();
        }
    }
}
