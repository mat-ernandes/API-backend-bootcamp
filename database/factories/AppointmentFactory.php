<?php

namespace Database\Factories;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * Sessões fictícias de 50 minutos no futuro.
 * Atenção: a factory não verifica sobreposição; use at() para fixar o horário.
 *
 * @extends Factory<Appointment>
 */
class AppointmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startsAt = Carbon::now()
            ->addDays(fake()->numberBetween(2, 30))
            ->setTime(fake()->numberBetween(8, 18), 0);

        return [
            'patient_id' => Patient::factory(),
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addMinutes(50),
            'status' => AppointmentStatus::Scheduled,
        ];
    }

    /**
     * Fixa o início da sessão (duração de 50 minutos).
     */
    public function at(Carbon $startsAt, int $minutes = 50): static
    {
        return $this->state(fn () => [
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addMinutes($minutes),
        ]);
    }

    public function status(AppointmentStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }
}
