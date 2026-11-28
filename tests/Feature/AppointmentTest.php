<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentToken;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AppointmentTest extends TestCase
{
    use RefreshDatabase;

    private Patient $patient;

    private Carbon $amanha;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::factory()->create());
        $this->patient = Patient::factory()->create();
        $this->amanha = Carbon::tomorrow();
    }

    /**
     * Monta o corpo de uma sessão amanhã, no horário informado.
     *
     * @return array<string, mixed>
     */
    private function sessao(string $inicio, string $fim): array
    {
        return [
            'patient_id' => $this->patient->id,
            'starts_at' => $this->amanha->format('Y-m-d').' '.$inicio,
            'ends_at' => $this->amanha->format('Y-m-d').' '.$fim,
        ];
    }

    public function test_crud_de_agendamentos(): void
    {
        // Criar: status padrão é scheduled, e status enviado é ignorado.
        $resposta = $this->postJson('/api/appointments', $this->sessao('09:00', '09:50') + ['status' => 'confirmed'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'scheduled')
            ->assertJsonPath('data.patient.id', $this->patient->id)
            ->assertJsonPath('data.reminder_sent_at', null);
        $id = $resposta->json('data.id');

        // O paciente embutido mostra só id e nome (sem e-mail/telefone).
        $this->assertSame(['id', 'name'], array_keys($resposta->json('data.patient')));

        // Mostrar
        $this->getJson("/api/appointments/{$id}")->assertOk()->assertJsonPath('data.id', $id);

        // Listar
        $this->getJson('/api/appointments')->assertOk()->assertJsonCount(1, 'data');

        // Atualizar status
        $this->putJson("/api/appointments/{$id}", ['status' => 'confirmed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed');

        // Excluir
        $this->deleteJson("/api/appointments/{$id}")->assertNoContent();
        $this->assertDatabaseMissing('appointments', ['id' => $id]);
    }

    public function test_reminder_sent_at_nao_pode_ser_definido_pelo_cliente(): void
    {
        $id = $this->postJson('/api/appointments', $this->sessao('09:00', '09:50') + [
            'reminder_sent_at' => now()->toDateTimeString(),
        ])->assertCreated()->json('data.id');

        $this->assertNull(Appointment::find($id)->reminder_sent_at);
    }

    public function test_filtros_por_status_e_data(): void
    {
        Appointment::factory()->for($this->patient)->at($this->amanha->copy()->setTime(9, 0))->create();
        Appointment::factory()->for($this->patient)->at($this->amanha->copy()->setTime(11, 0))
            ->status(AppointmentStatus::Confirmed)->create();
        Appointment::factory()->for($this->patient)->at(Carbon::today()->addDays(5)->setTime(9, 0))->create();

        $this->getJson('/api/appointments?status=confirmed')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'confirmed');

        $this->getJson('/api/appointments?date='.$this->amanha->format('Y-m-d'))
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson('/api/appointments?status=scheduled&date='.$this->amanha->format('Y-m-d'))
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson('/api/appointments?status=invalido&date=31/12/2026')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status', 'date']);
    }

    public function test_campos_obrigatorios(): void
    {
        $this->postJson('/api/appointments', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['patient_id', 'starts_at', 'ends_at']);
    }

    public function test_paciente_inexistente(): void
    {
        $this->postJson('/api/appointments', ['patient_id' => 9999] + $this->sessao('09:00', '09:50'))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['patient_id']);
    }

    public function test_fim_deve_ser_depois_do_inicio(): void
    {
        $this->postJson('/api/appointments', $this->sessao('10:00', '09:00'))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ends_at']);

        $this->postJson('/api/appointments', $this->sessao('10:00', '10:00'))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ends_at']);
    }

    public function test_inicio_deve_ser_no_futuro(): void
    {
        $ontem = Carbon::yesterday()->format('Y-m-d');

        $this->postJson('/api/appointments', [
            'patient_id' => $this->patient->id,
            'starts_at' => "{$ontem} 09:00",
            'ends_at' => "{$ontem} 09:50",
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['starts_at']);
    }

    public function test_data_invalida(): void
    {
        $this->postJson('/api/appointments', [
            'patient_id' => $this->patient->id,
            'starts_at' => 'amanhã cedo',
            'ends_at' => '2026-13-45 99:99',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['starts_at', 'ends_at']);
    }

    public function test_nao_permite_sobreposicao(): void
    {
        $this->postJson('/api/appointments', $this->sessao('09:00', '10:00'))->assertCreated();

        // Começa no meio, termina no meio, engloba e está contido.
        foreach ([['09:30', '10:30'], ['08:30', '09:30'], ['08:00', '11:00'], ['09:15', '09:45']] as [$inicio, $fim]) {
            $this->postJson('/api/appointments', $this->sessao($inicio, $fim))
                ->assertStatus(422)
                ->assertJsonPath('errors.starts_at.0', 'Já existe uma sessão agendada que se sobrepõe a este horário.');
        }

        // Encostado (termina exatamente quando a outra começa / começa quando termina) é permitido.
        $this->postJson('/api/appointments', $this->sessao('10:00', '10:50'))->assertCreated();
        $this->postJson('/api/appointments', $this->sessao('08:00', '09:00'))->assertCreated();
    }

    public function test_sessao_cancelada_libera_o_horario(): void
    {
        Appointment::factory()->for($this->patient)
            ->at($this->amanha->copy()->setTime(9, 0))
            ->status(AppointmentStatus::Cancelled)
            ->create();

        $this->postJson('/api/appointments', $this->sessao('09:00', '09:50'))->assertCreated();
    }

    public function test_atualizacao_tambem_verifica_sobreposicao_e_datas(): void
    {
        Appointment::factory()->for($this->patient)->at($this->amanha->copy()->setTime(9, 0))->create();
        $outra = Appointment::factory()->for($this->patient)->at($this->amanha->copy()->setTime(11, 0))->create();

        // Mover para cima da sessão das 9h: conflito.
        $this->putJson("/api/appointments/{$outra->id}", [
            'starts_at' => $this->amanha->format('Y-m-d').' 09:30',
            'ends_at' => $this->amanha->format('Y-m-d').' 10:20',
        ])->assertStatus(422)->assertJsonValidationErrors(['starts_at']);

        // Alterar só o fim para antes do início atual: inválido.
        $this->putJson("/api/appointments/{$outra->id}", [
            'ends_at' => $this->amanha->format('Y-m-d').' 10:00',
        ])->assertStatus(422)->assertJsonValidationErrors(['ends_at']);

        // Atualizar a própria sessão sem mudar horário não conflita com ela mesma.
        $this->putJson("/api/appointments/{$outra->id}", ['status' => 'reschedule_requested'])
            ->assertOk()
            ->assertJsonPath('data.status', 'reschedule_requested');

        // Status inválido.
        $this->putJson("/api/appointments/{$outra->id}", ['status' => 'pago'])
            ->assertStatus(422)->assertJsonValidationErrors(['status']);
    }

    /**
     * Sessão amanhã às 11h, com lembrete já enviado, um token pendente e um já usado.
     *
     * @return array{Appointment, string, AppointmentToken}
     */
    private function sessaoComLembrete(AppointmentStatus $status): array
    {
        $sessao = Appointment::factory()->for($this->patient)
            ->at($this->amanha->copy()->setTime(11, 0))
            ->status($status)
            ->create(['reminder_sent_at' => now()->subHour()]);

        $pendente = AppointmentToken::issueFor($sessao);
        AppointmentToken::issueFor($sessao);
        $usado = AppointmentToken::where('token_hash', '!=', AppointmentToken::hash($pendente))->first();
        $usado->consume();

        return [$sessao, $pendente, $usado];
    }

    /**
     * @return array<string, array{AppointmentStatus}>
     */
    public static function statusQueVoltamParaScheduled(): array
    {
        return [
            'reschedule_requested' => [AppointmentStatus::RescheduleRequested],
            'confirmed' => [AppointmentStatus::Confirmed],
        ];
    }

    #[DataProvider('statusQueVoltamParaScheduled')]
    public function test_mudar_horario_reinicia_lembrete_tokens_e_status(AppointmentStatus $status): void
    {
        [$sessao, $pendente, $usado] = $this->sessaoComLembrete($status);

        $this->putJson("/api/appointments/{$sessao->id}", [
            'starts_at' => $this->amanha->format('Y-m-d').' 15:00',
            'ends_at' => $this->amanha->format('Y-m-d').' 15:50',
        ])->assertOk()
            ->assertJsonPath('data.status', 'scheduled')
            ->assertJsonPath('data.reminder_sent_at', null);

        $sessao->refresh();
        $this->assertNull($sessao->reminder_sent_at);
        $this->assertSame(AppointmentStatus::Scheduled, $sessao->status);

        // O link antigo não vale mais; o token já usado fica como histórico.
        $this->assertNull(AppointmentToken::findActionable($pendente));
        $this->assertDatabaseMissing('appointment_tokens', ['token_hash' => AppointmentToken::hash($pendente)]);
        $this->assertDatabaseHas('appointment_tokens', ['id' => $usado->id]);
        $this->get("/sessao/{$pendente}")->assertStatus(404)->assertSee('Link inválido ou expirado');
    }

    public function test_mudar_horario_com_status_explicito_mantem_o_status_informado(): void
    {
        [$sessao, $pendente] = $this->sessaoComLembrete(AppointmentStatus::RescheduleRequested);

        $this->putJson("/api/appointments/{$sessao->id}", [
            'starts_at' => $this->amanha->format('Y-m-d').' 15:00',
            'ends_at' => $this->amanha->format('Y-m-d').' 15:50',
            'status' => 'confirmed',
        ])->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.reminder_sent_at', null);

        $this->assertDatabaseMissing('appointment_tokens', ['token_hash' => AppointmentToken::hash($pendente)]);
    }

    public function test_sem_mudar_horario_nao_mexe_em_lembrete_nem_tokens(): void
    {
        [$sessao, $pendente] = $this->sessaoComLembrete(AppointmentStatus::RescheduleRequested);
        $lembreteOriginal = $sessao->reminder_sent_at->toDateTimeString();

        // Mesmo horário (em outro formato) + só o fim mudou + troca do paciente:
        // nada disso é mudança de starts_at.
        $outro = Patient::factory()->create();
        $this->putJson("/api/appointments/{$sessao->id}", [
            'patient_id' => $outro->id,
            'starts_at' => $this->amanha->format('Y-m-d').'T11:00:00',
            'ends_at' => $this->amanha->format('Y-m-d').' 12:00',
        ])->assertOk()
            ->assertJsonPath('data.status', 'reschedule_requested');

        $sessao->refresh();
        $this->assertSame($lembreteOriginal, $sessao->reminder_sent_at->toDateTimeString());
        $this->assertSame(AppointmentStatus::RescheduleRequested, $sessao->status);
        $this->assertSame(2, $sessao->tokens()->count());
        $this->assertDatabaseHas('appointment_tokens', ['token_hash' => AppointmentToken::hash($pendente), 'used_at' => null]);
    }

    public function test_demo_seeder_cria_dados_ficticios(): void
    {
        $this->seed(DemoSeeder::class);

        // 5 do DemoSeeder + 1 criado no setUp.
        $this->assertSame(6, Patient::count());
        $this->assertTrue(Patient::all()->every(fn (Patient $p) => str_ends_with($p->email, '@teste.com')));
        $this->assertGreaterThan(0, Appointment::whereDate('starts_at', $this->amanha)->count());

        // "Amanhã" é calculado no fuso de São Paulo.
        $this->assertSame('America/Sao_Paulo', config('app.timezone'));
        $amanhaSp = Carbon::now('America/Sao_Paulo')->addDay()->toDateString();
        $this->assertGreaterThan(0, Appointment::whereDate('starts_at', $amanhaSp)->count());

        // Os horários de demonstração não se sobrepõem.
        Appointment::where('status', '!=', 'cancelled')->get()->each(function (Appointment $a) {
            $this->assertFalse(Appointment::overlapping($a->starts_at, $a->ends_at, $a->id)->exists());
        });
    }

    public function test_reativar_sessao_cancelada_em_horario_ocupado_e_bloqueado(): void
    {
        $cancelada = Appointment::factory()->for($this->patient)
            ->at($this->amanha->copy()->setTime(9, 0))
            ->status(AppointmentStatus::Cancelled)
            ->create();
        Appointment::factory()->for($this->patient)->at($this->amanha->copy()->setTime(9, 0))->create();

        $this->putJson("/api/appointments/{$cancelada->id}", ['status' => 'scheduled'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['starts_at']);
    }
}
