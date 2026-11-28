<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PatientSessionPageTest extends TestCase
{
    use RefreshDatabase;

    private Appointment $sessao;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-01 10:00:00'));
        $this->sessao = Appointment::factory()->at(Carbon::parse('2026-12-02 09:00:00'))->create();
        $this->token = AppointmentToken::issueFor($this->sessao);
    }

    private function paginaGenerica()
    {
        return $this->get('/sessao/'.str_repeat('x', 43));
    }

    private function assertPaginaGenerica($response): void
    {
        $response->assertStatus(404)
            ->assertSee('Link inválido ou expirado')
            ->assertDontSee('Confirmar')
            ->assertHeader('Referrer-Policy', 'no-referrer');

        // Corpo idêntico ao de um token qualquer inexistente: não revela o motivo.
        $this->assertSame($this->paginaGenerica()->getContent(), $response->getContent());
    }

    public function test_get_mostra_data_e_botoes_sem_alterar_nada(): void
    {
        $response = $this->get("/sessao/{$this->token}");

        $response->assertOk()
            ->assertSee('quarta-feira, 02 de dezembro de 2026')
            ->assertSee('09:00')
            ->assertSee('Confirmar')
            ->assertSee('Cancelar')
            ->assertSee('Pedir remarcação')
            ->assertSee('name="_token"', false)
            ->assertSee('method="POST"', false)
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        // A página não mostra dados pessoais do paciente.
        $response->assertDontSee($this->sessao->patient->name)
            ->assertDontSee($this->sessao->patient->email);

        // Abrir o link (ou um verificador de links abrir) não muda nada.
        $this->get("/sessao/{$this->token}")->assertOk();
        $this->assertSame(AppointmentStatus::Scheduled, $this->sessao->fresh()->status);
        $this->assertNull(AppointmentToken::first()->used_at);
    }

    /**
     * @return array<string, array{string, AppointmentStatus, string}>
     */
    public static function acoes(): array
    {
        return [
            'confirmar' => ['confirmar', AppointmentStatus::Confirmed, 'Sessão confirmada'],
            'cancelar' => ['cancelar', AppointmentStatus::Cancelled, 'Sessão cancelada'],
            'remarcar' => ['remarcar', AppointmentStatus::RescheduleRequested, 'Pedido de remarcação enviado'],
        ];
    }

    #[DataProvider('acoes')]
    public function test_acao_muda_status_consome_token_e_registra_log(string $acao, AppointmentStatus $esperado, string $titulo): void
    {
        Log::spy();

        $this->post("/sessao/{$this->token}/{$acao}")
            ->assertOk()
            ->assertSee($titulo);

        $this->assertSame($esperado, $this->sessao->fresh()->status);
        $this->assertNotNull(AppointmentToken::first()->used_at);

        $patient = $this->sessao->patient;
        Log::shouldHaveReceived('info')->withArgs(function (string $mensagem, array $contexto) use ($esperado, $patient) {
            $json = json_encode($contexto);

            return $contexto === ['appointment_id' => $this->sessao->id, 'acao' => $esperado->value]
                && ! str_contains($json, $patient->email)
                && ! str_contains($json, $patient->name);
        });

        // Token já usado: qualquer nova tentativa cai na página genérica.
        $this->assertPaginaGenerica($this->get("/sessao/{$this->token}"));
        $this->assertPaginaGenerica($this->post("/sessao/{$this->token}/confirmar"));
        $this->assertSame($esperado, $this->sessao->fresh()->status);
    }

    public function test_cancelar_libera_o_horario(): void
    {
        $this->post("/sessao/{$this->token}/cancelar")->assertOk();

        $this->assertFalse(
            Appointment::overlapping($this->sessao->starts_at, $this->sessao->ends_at)->exists()
        );
    }

    public function test_token_expirado_mostra_pagina_generica(): void
    {
        AppointmentToken::query()->update(['expires_at' => now()->subMinute()]);

        $this->assertPaginaGenerica($this->get("/sessao/{$this->token}"));
        $this->assertPaginaGenerica($this->post("/sessao/{$this->token}/confirmar"));
        $this->assertSame(AppointmentStatus::Scheduled, $this->sessao->fresh()->status);
    }

    public function test_sessao_ja_iniciada_mostra_pagina_generica(): void
    {
        $this->travelTo(Carbon::parse('2026-12-02 09:01:00'));

        $this->assertPaginaGenerica($this->get("/sessao/{$this->token}"));
        $this->assertPaginaGenerica($this->post("/sessao/{$this->token}/cancelar"));
    }

    public function test_sessao_em_outro_status_mostra_pagina_generica(): void
    {
        // Ex.: a psicóloga confirmou pela API antes do paciente clicar.
        $this->sessao->update(['status' => AppointmentStatus::Confirmed]);

        $this->assertPaginaGenerica($this->get("/sessao/{$this->token}"));
        $this->assertPaginaGenerica($this->post("/sessao/{$this->token}/cancelar"));
        $this->assertSame(AppointmentStatus::Confirmed, $this->sessao->fresh()->status);
        $this->assertNull(AppointmentToken::first()->used_at);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function tokensInvalidos(): array
    {
        $valido = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        return [
            'inexistente (formato válido)' => [$valido],
            'curto demais' => ['abc'],
            'longo demais' => [str_repeat('a', 44)],
            'caractere inválido' => [str_repeat('a', 42).'!'],
            'tentativa de SQL' => ["' OR 1=1 --".str_repeat('a', 32)],
            'muito longo' => [str_repeat('a', 5000)],
        ];
    }

    #[DataProvider('tokensInvalidos')]
    public function test_token_inexistente_ou_malformado_mostra_pagina_generica(string $token): void
    {
        $url = '/sessao/'.rawurlencode($token);

        $this->assertPaginaGenerica($this->get($url));
        $this->assertPaginaGenerica($this->post($url.'/confirmar'));
        $this->assertSame(AppointmentStatus::Scheduled, $this->sessao->fresh()->status);
    }

    public function test_rate_limit_devolve_429_na_decima_primeira_requisicao(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->get('/sessao/'.str_repeat('z', 43))->assertStatus(404);
        }

        $this->get('/sessao/'.str_repeat('z', 43))
            ->assertStatus(429)
            ->assertSee('Muitas tentativas');

        // O limite vale para o IP, inclusive com um token válido e nos POSTs.
        $this->get("/sessao/{$this->token}")->assertStatus(429);
        $this->post("/sessao/{$this->token}/confirmar")->assertStatus(429);
        $this->assertSame(AppointmentStatus::Scheduled, $this->sessao->fresh()->status);
    }
}
