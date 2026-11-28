<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\PsicologaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'psicologa@example.com';

    private const SENHA = 'senha-de-teste-123';

    private User $psicologa;

    protected function setUp(): void
    {
        parent::setUp();

        $this->psicologa = User::factory()->create([
            'name' => 'Psicóloga Teste',
            'email' => self::EMAIL,
            'password' => self::SENHA,
        ]);
    }

    protected function tearDown(): void
    {
        foreach (['SEED_PSICOLOGA_EMAIL', 'SEED_PSICOLOGA_PASSWORD'] as $var) {
            unset($_ENV[$var], $_SERVER[$var]);
        }

        parent::tearDown();
    }

    private function login(string $email = self::EMAIL, string $senha = self::SENHA)
    {
        return $this->postJson('/api/auth/login', ['email' => $email, 'password' => $senha]);
    }

    public function test_login_com_credenciais_corretas_devolve_token(): void
    {
        $response = $this->login();

        $response->assertOk()
            ->assertJsonStructure(['token', 'token_type', 'expires_at'])
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonMissingPath('password');

        $this->assertNotEmpty($response->json('token'));
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_senha_errada_e_email_inexistente_devolvem_a_mesma_resposta(): void
    {
        $senhaErrada = $this->login(self::EMAIL, 'senha-errada');
        $emailInexistente = $this->login('ninguem@example.com', self::SENHA);

        $senhaErrada->assertStatus(401)->assertExactJson(['message' => 'Credenciais inválidas']);
        $emailInexistente->assertStatus(401)->assertExactJson(['message' => 'Credenciais inválidas']);

        $this->assertSame($senhaErrada->getContent(), $emailInexistente->getContent());
    }

    public function test_login_invalido_devolve_422_em_json(): void
    {
        $this->postJson('/api/auth/login', ['email' => 'nao-e-email'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_rate_limit_devolve_429_na_sexta_tentativa(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->login(self::EMAIL, 'senha-errada')->assertStatus(401);
        }

        $this->login(self::EMAIL, 'senha-errada')
            ->assertStatus(429)
            ->assertJsonStructure(['message']);

        // Mesmo a senha correta é bloqueada enquanto o limite estiver ativo.
        $this->login()->assertStatus(429);
    }

    public function test_rate_limit_e_por_combinacao_de_email_e_ip(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->login(self::EMAIL, 'senha-errada');
        }

        // Outro e-mail, mesmo IP: ainda não está bloqueado.
        $this->login('outro@example.com', 'qualquer')->assertStatus(401);
    }

    public function test_me_sem_token_devolve_401(): void
    {
        $this->getJson('/api/auth/me')
            ->assertStatus(401)
            ->assertExactJson(['message' => 'Não autenticado.']);
    }

    public function test_me_com_token_devolve_dados_sem_senha(): void
    {
        $token = $this->login()->json('token');

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertExactJson([
                'id' => $this->psicologa->id,
                'name' => 'Psicóloga Teste',
                'email' => self::EMAIL,
            ]);
    }

    public function test_logout_revoga_o_token_atual(): void
    {
        $token = $this->login()->json('token');

        $this->withToken($token)->postJson('/api/auth/logout')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Limpa o usuário em cache do guard para simular uma nova requisição.
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/auth/me')->assertStatus(401);
    }

    public function test_logout_nao_revoga_outros_tokens(): void
    {
        $tokenA = $this->login()->json('token');
        $tokenB = $this->login()->json('token');

        $this->withToken($tokenA)->postJson('/api/auth/logout')->assertOk();
        $this->app['auth']->forgetGuards();

        $this->withToken($tokenB)->getJson('/api/auth/me')->assertOk();
    }

    public function test_token_expira_apos_o_tempo_configurado(): void
    {
        $token = $this->login()->json('token');

        $this->travel(config('sanctum.expiration') + 1)->minutes();
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/auth/me')->assertStatus(401);
    }

    public function test_senha_salva_no_banco_usa_argon2id(): void
    {
        $hash = DB::table('users')->where('id', $this->psicologa->id)->value('password');

        $this->assertStringStartsWith('$argon2id$', $hash);
    }

    public function test_nao_existe_rota_publica_de_cadastro(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Invasor',
            'email' => 'invasor@example.com',
            'password' => 'qualquer',
        ])->assertNotFound();

        $this->assertDatabaseMissing('users', ['email' => 'invasor@example.com']);
    }

    public function test_seeder_cria_psicologa_com_argon2id(): void
    {
        $this->definirEnv('SEED_PSICOLOGA_EMAIL', 'seed@example.com');
        $this->definirEnv('SEED_PSICOLOGA_PASSWORD', 'senha-do-seed');

        $this->seed(PsicologaSeeder::class);

        $user = User::where('email', 'seed@example.com')->firstOrFail();
        $this->assertSame('Psicóloga Teste', $user->name);
        $this->assertStringStartsWith('$argon2id$', $user->getAuthPassword());
    }

    public function test_seeder_falha_sem_variaveis_de_ambiente(): void
    {
        $this->definirEnv('SEED_PSICOLOGA_EMAIL', '');
        $this->definirEnv('SEED_PSICOLOGA_PASSWORD', '');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SEED_PSICOLOGA_EMAIL e SEED_PSICOLOGA_PASSWORD');

        $this->seed(PsicologaSeeder::class);
    }

    private function definirEnv(string $nome, string $valor): void
    {
        $_ENV[$nome] = $valor;
        $_SERVER[$nome] = $valor;
    }
}
