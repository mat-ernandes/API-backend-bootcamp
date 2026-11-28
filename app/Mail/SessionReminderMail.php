<?php

namespace App\Mail;

use App\Models\Appointment;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

/**
 * Lembrete de sessão enviado ao paciente.
 * Contém apenas primeiro nome, data, hora e o link de ação:
 * nenhuma informação clínica.
 */
class SessionReminderMail extends Mailable
{
    use Queueable;

    public const TIMEZONE = 'America/Sao_Paulo';

    public readonly string $firstName;

    public readonly string $date;

    public readonly string $time;

    public function __construct(Appointment $appointment, public readonly string $url)
    {
        $startsAt = $appointment->starts_at->copy()->timezone(self::TIMEZONE)->locale('pt_BR');

        $this->firstName = Str::before(trim($appointment->patient->name), ' ');
        // Ex.: "sábado, 29 de novembro de 2026" e "09:00"
        $this->date = $startsAt->translatedFormat('l, d \d\e F \d\e Y');
        $this->time = $startsAt->format('H:i');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Lembrete da sua sessão');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.lembrete-sessao',
            text: 'emails.lembrete-sessao-texto',
        );
    }
}
