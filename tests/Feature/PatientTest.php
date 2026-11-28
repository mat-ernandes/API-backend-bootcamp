<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PatientTest extends TestCase
{
    use RefreshDatabase;

    private function autenticar(): void
    {
        Sanctum::actingAs(User::factory()->create());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function rotasProtegidas(): array
    {
        return [
            'patients.index' => ['GET', '/api/patients'],
            'patients.store' => ['POST', '/api/patients'],
            'patients.show' => ['GET', '/api/patients/1'],
            'patients.update' => ['PUT', '/api/patients/1'],
            'patients.destroy' => ['DELETE', '/api/patients/1'],
            'appointments.index' => ['GET', '/api/appointments'],
            'appointments.store' => ['POST', '/api/appointments'],
            'appointments.show' => ['GET', '/api/appointments/1'],
            'appointments.update' => ['PUT', '/api/appointments/1'],
            'appointments.destroy' => ['DELETE', '/api/appointments/1'],
        ];
    }

    #[DataProvider('rotasProtegidas')]
    public function test_rotas_sem_token_devolvem_401(string $metodo, string $url): void
    {
        $this->json($metodo, $url)
            ->assertStatus(401)
            ->assertExactJson(['message' => 'Não autenticado.']);
    }

    public function test_email_e_telefone_ficam_criptografados_no_banco(): void
    {
        $this->autenticar();

        $id = $this->postJson('/api/patients', [
            'name' => 'Paciente Fictício',
            'email' => 'paciente@teste.com',
            'phone' => '(14) 99999-1234',
        ])->assertCreated()->json('data.id');

        // Consulta direta, sem passar pelo model.
        $linha = DB::table('patients')->where('id', $id)->first();

        $this->assertNotSame('paciente@teste.com', $linha->email);
        $this->assertNotSame('(14) 99999-1234', $linha->phone);
        $this->assertStringNotContainsString('paciente@teste.com', $linha->email);
        $this->assertStringNotContainsString('99999-1234', $linha->phone);

        // O valor gravado é decifrável com o APP_KEY.
        $this->assertSame('paciente@teste.com', Crypt::decryptString($linha->email));

        // E volta correto pelo model e pela API.
        $patient = Patient::findOrFail($id);
        $this->assertSame('paciente@teste.com', $patient->email);
        $this->assertSame('(14) 99999-1234', $patient->phone);

        $this->getJson("/api/patients/{$id}")
            ->assertOk()
            ->assertJsonPath('data.email', 'paciente@teste.com')
            ->assertJsonPath('data.phone', '(14) 99999-1234');
    }

    public function test_crud_de_pacientes(): void
    {
        $this->autenticar();

        // Criar
        $id = $this->postJson('/api/patients', [
            'name' => 'Maria Fictícia',
            'email' => 'maria@teste.com',
            'phone' => '14999998888',
        ])->assertCreated()
            ->assertJsonStructure(['data' => ['id', 'name', 'email', 'phone', 'created_at', 'updated_at']])
            ->json('data.id');

        // Listar
        $this->getJson('/api/patients')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Maria Fictícia');

        // Mostrar
        $this->getJson("/api/patients/{$id}")->assertOk()->assertJsonPath('data.email', 'maria@teste.com');

        // Atualizar (parcial)
        $this->putJson("/api/patients/{$id}", ['phone' => '(14) 3333-4444'])
            ->assertOk()
            ->assertJsonPath('data.phone', '(14) 3333-4444')
            ->assertJsonPath('data.name', 'Maria Fictícia');

        // Excluir
        $this->deleteJson("/api/patients/{$id}")->assertNoContent();
        $this->getJson("/api/patients/{$id}")->assertNotFound();
    }

    public function test_campos_obrigatorios_e_formatos(): void
    {
        $this->autenticar();

        $this->postJson('/api/patients', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'email']);

        $this->postJson('/api/patients', [
            'name' => str_repeat('a', 256),
            'email' => 'nao-e-email',
            'phone' => '123',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'email', 'phone']);
    }

    public function test_campos_fora_do_fillable_sao_ignorados(): void
    {
        $this->autenticar();

        $id = $this->postJson('/api/patients', [
            'id' => 999,
            'name' => 'Paciente Fictício',
            'email' => 'paciente@teste.com',
            'created_at' => '2000-01-01 00:00:00',
        ])->assertCreated()->json('data.id');

        $this->assertNotSame(999, $id);
        $this->assertNotSame('2000', substr((string) Patient::find($id)->created_at, 0, 4));
    }

    public function test_excluir_paciente_exclui_seus_agendamentos(): void
    {
        $this->autenticar();

        $patient = Patient::factory()->create();
        Appointment::factory()->count(2)->for($patient)->sequence(
            ['starts_at' => now()->addDays(2)->setTime(9, 0), 'ends_at' => now()->addDays(2)->setTime(9, 50)],
            ['starts_at' => now()->addDays(3)->setTime(9, 0), 'ends_at' => now()->addDays(3)->setTime(9, 50)],
        )->create();
        $outro = Appointment::factory()->create();

        $this->deleteJson("/api/patients/{$patient->id}")->assertNoContent();

        $this->assertDatabaseMissing('appointments', ['patient_id' => $patient->id]);
        $this->assertDatabaseHas('appointments', ['id' => $outro->id]);
    }
}
