<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Mail\SessionReminderMail;
use App\Models\Appointment;
use App\Models\AppointmentToken;
use App\Models\Patient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class SessionReminderCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Horário fixo para os testes não dependerem do relógio.
        $this->travelTo(Carbon::parse('2026-12-01 10:00:00'));
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function sessaoEm(int $minutos, AppointmentStatus $status = AppointmentStatus::Scheduled, array $extra = []): Appointment
    {
        return Appointment::factory()
            ->at(now()->addMinutes($minutos))
            ->status($status)
            ->create($extra);
    }

    /**
     * Roda o comando e devolve os e-mails enviados.
     *
     * @return Collection<int, SessionReminderMail>
     */
    private function rodarComando()
    {
        $this->artisan('lembretes:enviar')->assertSuccessful();

        return Mail::sent(SessionReminderMail::class);
    }

    private function tokenDoEmail(SessionReminderMail $mail): string
    {
        return Str::after($mail->url, '/sessao/');
    }

    public function test_envia_somente_para_sessoes_elegiveis(): void
    {
        Mail::fake();

        $em2h = $this->sessaoEm(120);
        $em23h = $this->sessaoEm(23 * 60);
        $em24hExato = $this->sessaoEm(24 * 60);

        $this->sessaoEm(24 * 60 + 15);                                  // fora da janela
        $this->sessaoEm(-60);                                            // já passou
        $this->sessaoEm(180, AppointmentStatus::Cancelled);              // cancelada
        $this->sessaoEm(240, AppointmentStatus::Confirmed);              // já confirmada
        $this->sessaoEm(300, AppointmentStatus::RescheduleRequested);    // pediu remarcação
        $this->sessaoEm(360, extra: ['reminder_sent_at' => now()->subHour()]); // já recebeu

        $enviados = $this->rodarComando();

        $this->assertCount(3, $enviados);
        foreach ([$em2h, $em23h, $em24hExato] as $sessao) {
            Mail::assertSent(SessionReminderMail::class, fn ($m) => $m->hasTo($sessao->patient->email));
            $this->assertNotNull($sessao->fresh()->reminder_sent_at);
        }

        $this->assertSame(3, AppointmentToken::count());
    }

    public function test_segunda_execucao_nao_reenvia(): void
    {
        Mail::fake();
        $this->sessaoEm(120);

        $this->rodarComando();
        $this->rodarComando();

        Mail::assertSentCount(1);
        $this->assertSame(1, AppointmentToken::count());
    }

    public function test_sessao_travada_por_outra_execucao_nao_recebe_envio_duplicado(): void
    {
        Mail::fake();
        $sessao = $this->sessaoEm(120);

        // Simula outra execução simultânea segurando a trava desta sessão.
        $lock = Cache::lock("lembrete-sessao:{$sessao->id}", 120);
        $this->assertTrue($lock->get());

        $this->rodarComando();
        Mail::assertNothingSent();
        $this->assertNull($sessao->fresh()->reminder_sent_at);

        $lock->release();
        $this->rodarComando();
        Mail::assertSentCount(1);
    }

    public function test_banco_guarda_so_o_hash_do_token(): void
    {
        Mail::fake();
        $sessao = $this->sessaoEm(120);

        $token = $this->tokenDoEmail($this->rodarComando()->first());

        $this->assertMatchesRegularExpression(AppointmentToken::PLAIN_REGEX, $token);

        $linha = (array) DB::table('appointment_tokens')->first();
        $this->assertSame(hash('sha256', $token), $linha['token_hash']);
        $this->assertSame(64, strlen($linha['token_hash']));

        // O texto puro não aparece em nenhuma coluna de tokens nem de sessões.
        foreach ([$linha, (array) DB::table('appointments')->where('id', $sessao->id)->first()] as $registro) {
            foreach ($registro as $valor) {
                $this->assertStringNotContainsString($token, (string) $valor);
            }
        }

        // Expira no início da sessão.
        $this->assertTrue(AppointmentToken::first()->expires_at->equalTo($sessao->starts_at));
    }

    public function test_email_tem_link_nome_data_e_nenhum_dado_extra(): void
    {
        Mail::fake();

        $patient = Patient::factory()->create([
            'name' => 'Joana Silva Fictícia',
            'email' => 'joana@teste.com',
            'phone' => '(14) 98888-7777',
        ]);
        Appointment::factory()->for($patient)->at(Carbon::parse('2026-12-02 09:00:00'))->create();

        $mail = $this->rodarComando()->first();
        $token = $this->tokenDoEmail($mail);

        $this->assertSame(config('app.url').'/sessao/'.$token, $mail->url);
        $this->assertSame('Lembrete da sua sessão', $mail->envelope()->subject);

        $corpo = $mail->render();

        $mail->assertSeeInHtml($mail->url);
        $mail->assertSeeInText($mail->url);
        $mail->assertSeeInHtml('Olá, Joana!', false);
        $mail->assertSeeInHtml('quarta-feira, 02 de dezembro de 2026');
        $mail->assertSeeInHtml('09:00');

        // Sem sobrenome, telefone, e-mail, status nem qualquer outro dado da sessão.
        foreach (['Silva', 'Fictícia', '98888', 'joana@teste.com', 'scheduled', 'patient_id'] as $proibido) {
            $this->assertStringNotContainsString($proibido, $corpo);
        }
    }

    public function test_data_do_email_usa_fuso_de_sao_paulo(): void
    {
        Mail::fake();
        Appointment::factory()->at(Carbon::parse('2026-12-01 21:30:00'))->create();

        $mail = $this->rodarComando()->first();

        $this->assertSame('21:30', $mail->time);
        $this->assertSame('terça-feira, 01 de dezembro de 2026', $mail->date);
    }

    public function test_falha_no_envio_registra_log_sem_dados_pessoais_e_permite_nova_tentativa(): void
    {
        $patient = Patient::factory()->create(['email' => 'falha@teste.com']);
        $sessao = Appointment::factory()->for($patient)->at(now()->addHours(2))->create();

        Log::spy();
        Mail::shouldReceive('to')->once()->andThrow(new TransportException('550 falha@teste.com rejeitado'));

        $this->artisan('lembretes:enviar')->assertSuccessful();

        $this->assertNull($sessao->fresh()->reminder_sent_at);
        $this->assertSame(0, AppointmentToken::count(), 'o token não enviado deve ser descartado');

        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $mensagem, array $contexto) use ($sessao) {
            $json = json_encode($contexto);

            return $contexto['appointment_id'] === $sessao->id
                && ! str_contains($json, '@')
                && ! str_contains($mensagem, '@');
        });

        // Na próxima execução, com o e-mail funcionando, o lembrete é enviado.
        Mail::swap(new MailManager($this->app));
        Mail::fake();
        $this->artisan('lembretes:enviar')->assertSuccessful();
        Mail::assertSentCount(1);
        $this->assertNotNull($sessao->fresh()->reminder_sent_at);
    }

    public function test_comando_esta_no_agendador_a_cada_15_minutos(): void
    {
        Artisan::call('schedule:list');
        $saida = Artisan::output();

        $this->assertStringContainsString('lembretes:enviar', $saida);
        $this->assertStringContainsString('*/15 * * * *', $saida);
    }
}
