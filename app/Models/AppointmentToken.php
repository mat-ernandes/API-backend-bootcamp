<?php

namespace App\Models;

use App\Enums\AppointmentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Token de uso único enviado ao paciente para confirmar, cancelar
 * ou pedir remarcação de uma sessão sem precisar de login.
 */
class AppointmentToken extends Model
{
    /**
     * Formato do token em texto puro: 32 bytes aleatórios em base64url
     * sem "=" de preenchimento, ou seja, 43 caracteres [A-Za-z0-9_-].
     */
    public const PLAIN_REGEX = '/^[A-Za-z0-9_-]{43}$/';

    /**
     * used_at fica de fora: só é preenchido pela ação atômica de consumo.
     *
     * @var list<string>
     */
    protected $fillable = ['appointment_id', 'token_hash', 'expires_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Appointment, $this>
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /**
     * Cria um token para a sessão e devolve o valor em texto puro.
     * No banco fica apenas o hash SHA-256; o texto puro não é gravado em lugar nenhum.
     * O token expira no início da sessão.
     */
    public static function issueFor(Appointment $appointment): string
    {
        $plain = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        static::create([
            'appointment_id' => $appointment->id,
            'token_hash' => static::hash($plain),
            'expires_at' => $appointment->starts_at,
        ]);

        return $plain;
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }

    /**
     * O formato é conferido antes de qualquer consulta ao banco.
     */
    public static function hasValidFormat(string $plain): bool
    {
        return preg_match(self::PLAIN_REGEX, $plain) === 1;
    }

    /**
     * Busca um token que ainda permite ação: formato válido, existe, não foi usado,
     * não expirou, e a sessão está "scheduled" e no futuro. Qualquer falha devolve
     * null, sem distinguir o motivo. Com $lock, trava as linhas (usar em transação).
     */
    public static function findActionable(string $plain, bool $lock = false): ?self
    {
        // Formato conferido antes de consultar o banco.
        if (! static::hasValidFormat($plain)) {
            return null;
        }

        $token = static::where('token_hash', static::hash($plain))
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->first();

        if (! $token) {
            return null;
        }

        $appointment = Appointment::whereKey($token->appointment_id)
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->first();

        if (! $appointment
            || $appointment->status !== AppointmentStatus::Scheduled
            || ! $appointment->starts_at->isFuture()) {
            return null;
        }

        return $token->setRelation('appointment', $appointment);
    }

    /**
     * Marca o token como usado de forma atômica. Devolve false se outra
     * requisição já o consumiu (o UPDATE só afeta linhas com used_at nulo).
     */
    public function consume(): bool
    {
        $affected = static::whereKey($this->id)
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        return $affected === 1;
    }
}
