<?php

namespace App\Models;

use App\Enums\AppointmentStatus;
use Database\Factories\AppointmentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Appointment extends Model
{
    /** @use HasFactory<AppointmentFactory> */
    use HasFactory;

    /**
     * Somente estes campos podem ser preenchidos em massa.
     * reminder_sent_at fica de fora: é controlado pelo sistema, não pelo cliente.
     *
     * @var list<string>
     */
    protected $fillable = ['patient_id', 'starts_at', 'ends_at', 'status'];

    /**
     * Status padrão ao criar.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'scheduled',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'status' => AppointmentStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * @return HasMany<AppointmentToken, $this>
     */
    public function tokens(): HasMany
    {
        return $this->hasMany(AppointmentToken::class);
    }

    /**
     * Sessões não canceladas que se sobrepõem ao intervalo informado.
     * Dois intervalos se sobrepõem quando um começa antes do outro terminar.
     *
     * @param  Builder<Appointment>  $query
     */
    public function scopeOverlapping(Builder $query, mixed $startsAt, mixed $endsAt, ?int $ignoreId = null): void
    {
        $query->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->when($ignoreId, fn (Builder $q) => $q->whereKeyNot($ignoreId));
    }
}
