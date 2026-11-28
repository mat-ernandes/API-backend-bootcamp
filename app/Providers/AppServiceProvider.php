<?php

namespace App\Providers;

use App\Http\Controllers\PatientSessionController;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Limite de tentativas de login: 5 por minuto para cada
        // combinação de e-mail + IP (protege contra força bruta).
        RateLimiter::for('login', function (Request $request) {
            $email = Str::lower(Str::transliterate((string) $request->input('email')));

            return Limit::perMinute(5)
                ->by($email.'|'.$request->ip())
                ->response(function (Request $request, array $headers) {
                    return response()->json([
                        'message' => 'Muitas tentativas de login. Tente novamente em instantes.',
                    ], 429, $headers);
                });
        });

        // Páginas públicas do link de lembrete: 10 requisições por minuto por IP
        // (dificulta tentar adivinhar tokens por força bruta).
        RateLimiter::for('sessao-publica', function (Request $request) {
            return Limit::perMinute(10)
                ->by($request->ip())
                ->response(function (Request $request, array $headers) {
                    return response()->view('sessao.mensagem', [
                        'title' => 'Muitas tentativas',
                        'message' => 'Você fez muitas requisições em pouco tempo. Aguarde um minuto e tente novamente.',
                    ], 429, $headers + PatientSessionController::HEADERS);
                });
        });
    }
}
