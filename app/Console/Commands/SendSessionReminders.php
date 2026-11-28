<?php

namespace App\Console\Commands;

use App\Enums\AppointmentStatus;
use App\Mail\SessionReminderMail;
use App\Models\Appointment;
use App\Models\AppointmentToken;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendSessionReminders extends Command
{
    protected $signature = 'lembretes:enviar';

    protected $description = 'Envia por e-mail o lembrete das sessões que começam nas próximas 24 horas';

    public function handle(): int
    {
        $ids = Appointment::query()
            ->where('status', AppointmentStatus::Scheduled->value)
            ->whereNull('reminder_sent_at')
            ->where('starts_at', '>', now())
            ->where('starts_at', '<=', now()->addHours(24))
            ->orderBy('starts_at')
            ->pluck('id');

        $sent = 0;
        $failed = 0;

        foreach ($ids as $id) {
            // Trava por sessão: se outra execução do comando estiver
            // cuidando desta sessão, esta execução pula para a próxima.
            $lock = Cache::lock("lembrete-sessao:{$id}", 120);

            if (! $lock->get()) {
                continue;
            }

            try {
                $result = $this->sendReminder($id);
                $sent += $result === true ? 1 : 0;
                $failed += $result === false ? 1 : 0;
            } finally {
                $lock->release();
            }
        }

        $this->info("Lembretes enviados: {$sent}. Falhas: {$failed}.");

        return self::SUCCESS;
    }

    /**
     * @return bool|null true = enviado, false = falhou, null = não precisava mais enviar
     */
    private function sendReminder(int $id): ?bool
    {
        // Relê a sessão dentro da trava: outra execução pode ter acabado de enviar.
        $appointment = Appointment::with('patient')
            ->whereKey($id)
            ->where('status', AppointmentStatus::Scheduled->value)
            ->whereNull('reminder_sent_at')
            ->where('starts_at', '>', now())
            ->first();

        if (! $appointment) {
            return null;
        }

        $plainToken = AppointmentToken::issueFor($appointment);

        try {
            Mail::to($appointment->patient->email)->send(
                new SessionReminderMail($appointment, route('sessao.show', $plainToken)),
            );
        } catch (Throwable $e) {
            // O token que não chegou ao paciente é descartado.
            AppointmentToken::where('token_hash', AppointmentToken::hash($plainToken))->delete();

            // Só o id da sessão e a classe do erro: a mensagem do servidor de
            // e-mail pode conter o endereço do paciente.
            Log::warning('Falha ao enviar lembrete de sessão.', [
                'appointment_id' => $appointment->id,
                'erro' => $e::class,
            ]);

            return false;
        }

        // Só marca como enviado depois do envio bem-sucedido. O whereNull torna
        // a atualização atômica mesmo se a trava expirar.
        Appointment::whereKey($appointment->id)
            ->whereNull('reminder_sent_at')
            ->update(['reminder_sent_at' => now()]);

        Log::info('Lembrete de sessão enviado.', ['appointment_id' => $appointment->id]);

        return true;
    }
}
