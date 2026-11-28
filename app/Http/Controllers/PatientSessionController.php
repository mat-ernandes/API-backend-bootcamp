<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Mail\SessionReminderMail;
use App\Models\AppointmentToken;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Páginas públicas (sem login) que o paciente abre pelo link do e-mail.
 * O token na URL é a única credencial: vale uma vez e expira no início da sessão.
 */
class PatientSessionController extends Controller
{
    /**
     * Cabeçalhos das páginas com token na URL:
     * - no-referrer: o token não vaza no cabeçalho Referer para outros sites;
     * - no-store: a página não fica em cache do navegador ou de proxies;
     * - noindex: buscadores não indexam o link.
     */
    public const HEADERS = [
        'Referrer-Policy' => 'no-referrer',
        'Cache-Control' => 'no-store, private',
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    /**
     * GET /sessao/{token}: só exibe. Não altera nada, para que verificadores
     * de link e pré-carregamento do e-mail não confirmem nem cancelem por engano.
     */
    public function show(string $token): Response
    {
        $actionable = AppointmentToken::findActionable($token);

        if (! $actionable) {
            return self::invalid();
        }

        $startsAt = $actionable->appointment->starts_at->copy()
            ->timezone(SessionReminderMail::TIMEZONE)
            ->locale('pt_BR');

        return response()->view('sessao.show', [
            'token' => $token,
            'date' => $startsAt->translatedFormat('l, d \d\e F \d\e Y'),
            'time' => $startsAt->format('H:i'),
        ])->withHeaders(self::HEADERS);
    }

    public function confirm(string $token): Response
    {
        return $this->act($token, AppointmentStatus::Confirmed, 'Sessão confirmada', 'Obrigado! Sua presença está confirmada.');
    }

    public function cancel(string $token): Response
    {
        return $this->act($token, AppointmentStatus::Cancelled, 'Sessão cancelada', 'Sua sessão foi cancelada e o horário foi liberado.');
    }

    public function reschedule(string $token): Response
    {
        return $this->act($token, AppointmentStatus::RescheduleRequested, 'Pedido de remarcação enviado', 'Recebemos seu pedido. O consultório vai entrar em contato para combinar um novo horário.');
    }

    /**
     * Aplica a ação dentro de uma transação, com as linhas travadas, e consome
     * o token de forma atômica. Duas requisições simultâneas com o mesmo token
     * não conseguem aplicar duas ações.
     */
    private function act(string $plain, AppointmentStatus $status, string $title, string $message): Response
    {
        $appointmentId = DB::transaction(function () use ($plain, $status) {
            $token = AppointmentToken::findActionable($plain, lock: true);

            if (! $token || ! $token->consume()) {
                return null;
            }

            $token->appointment->update(['status' => $status]);

            return $token->appointment_id;
        });

        if (! $appointmentId) {
            return self::invalid();
        }

        // Só id da sessão e ação: sem nome, e-mail ou telefone.
        Log::info('Ação do paciente via link do lembrete.', [
            'appointment_id' => $appointmentId,
            'acao' => $status->value,
        ]);

        return response()
            ->view('sessao.mensagem', ['title' => $title, 'message' => $message])
            ->withHeaders(self::HEADERS);
    }

    /**
     * Página genérica para QUALQUER falha (token inexistente, expirado, usado,
     * malformado ou sessão em outro status). Não revela o motivo.
     */
    public static function invalid(): Response
    {
        return response()->view('sessao.mensagem', [
            'title' => 'Link inválido ou expirado',
            'message' => 'Este link não pode mais ser usado. Se precisar, entre em contato com o consultório.',
        ], 404)->withHeaders(self::HEADERS);
    }
}
