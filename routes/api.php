<?php

use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

// Autenticação da psicóloga. Não existe rota pública de cadastro:
// a única usuária é criada pelo seeder (PsicologaSeeder).
Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
    });
});
