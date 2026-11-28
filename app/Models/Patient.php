<?php

namespace App\Models;

use Database\Factories\PatientFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Patient extends Model
{
    /** @use HasFactory<PatientFactory> */
    use HasFactory;

    /**
     * Somente estes campos podem ser preenchidos em massa
     * (proteção contra mass assignment).
     *
     * @var list<string>
     */
    protected $fillable = ['name', 'email', 'phone'];

    /**
     * email e phone são criptografados com o APP_KEY antes de ir ao banco.
     * Limitação: não dá para criar índice único nem buscar por esses campos
     * no SQL, pois o texto cifrado muda a cada gravação.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email' => 'encrypted',
            'phone' => 'encrypted',
        ];
    }

    /**
     * @return HasMany<Appointment, $this>
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }
}
