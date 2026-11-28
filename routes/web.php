<?php

use App\Http\Controllers\PatientSessionController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Páginas públicas do paciente (link do e-mail de lembrete). Sem login:
// o token de uso único é a credencial. Limite de 10 requisições/minuto por IP.
// O formato do token é validado no controller, para que um token malformado
// mostre a mesma página genérica (e não um 404 diferente).
Route::middleware('throttle:sessao-publica')
    ->prefix('sessao/{token}')
    ->name('sessao.')
    ->controller(PatientSessionController::class)
    ->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/confirmar', 'confirm')->name('confirmar');
        Route::post('/cancelar', 'cancel')->name('cancelar');
        Route::post('/remarcar', 'reschedule')->name('remarcar');
    });
