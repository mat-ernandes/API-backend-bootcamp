<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Garante que /api/* sempre responde em JSON, mesmo quando o cliente
 * não envia "Accept: application/json" (ex.: curl, navegador, Accept: *\/*).
 */
class ApiJsonResponsesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function rotasProtegidas(): array
    {
        return [
            'patients' => ['/api/patients'],
            'appointments' => ['/api/appointments'],
            'auth/me' => ['/api/auth/me'],
        ];
    }

    /**
     * @return array<string, array{array<string, string>}>
     */
    public static function headersAccept(): array
    {
        return [
            'sem header Accept' => [[]],
            'Accept */*' => [['Accept' => '*/*']],
            'Accept text/html' => [['Accept' => 'text/html']],
        ];
    }

    /**
     * @return array<string, array{string, array<string, string>}>
     */
    public static function rotasEHeaders(): array
    {
        $casos = [];
        foreach (self::rotasProtegidas() as $rota => [$url]) {
            foreach (self::headersAccept() as $nome => [$headers]) {
                $casos["{$rota} ({$nome})"] = [$url, $headers];
            }
        }

        return $casos;
    }

    /**
     * Requisição "crua", sem o Accept padrão que o get() do Laravel adiciona.
     *
     * @param  array<string, string>  $headers
     */
    private function requisicao(string $metodo, string $url, array $headers)
    {
        $server = ['HTTP_ACCEPT' => $headers['Accept'] ?? ''];
        if (! isset($headers['Accept'])) {
            unset($server['HTTP_ACCEPT']);
        }

        return $this->call($metodo, $url, [], [], [], $server);
    }

    /**
     * @param  array<string, string>  $headers
     */
    #[DataProvider('rotasEHeaders')]
    public function test_rota_protegida_sem_token_devolve_401_json(string $url, array $headers): void
    {
        $response = $this->requisicao('GET', $url, $headers);

        $response->assertStatus(401);
        $this->assertStringContainsString('application/json', $response->headers->get('Content-Type'));
        $this->assertFalse($response->isRedirect());
        $this->assertSame(['message' => 'Não autenticado.'], $response->json());
    }

    /**
     * @param  array<string, string>  $headers
     */
    #[DataProvider('headersAccept')]
    public function test_404_em_rota_inexistente_responde_json(array $headers): void
    {
        $response = $this->requisicao('GET', '/api/rota-inexistente', $headers);

        $response->assertStatus(404);
        $this->assertStringContainsString('application/json', $response->headers->get('Content-Type'));
        $this->assertArrayHasKey('message', $response->json());
    }

    /**
     * @param  array<string, string>  $headers
     */
    #[DataProvider('headersAccept')]
    public function test_405_em_metodo_nao_permitido_responde_json(array $headers): void
    {
        // /api/auth/me só aceita GET.
        $response = $this->requisicao('DELETE', '/api/auth/me', $headers);

        $response->assertStatus(405);
        $this->assertStringContainsString('application/json', $response->headers->get('Content-Type'));
        $this->assertArrayHasKey('message', $response->json());
    }
}
