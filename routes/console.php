<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Lembretes de sessão: a cada 15 minutos, sem sobrepor execuções.
Schedule::command('lembretes:enviar')
    ->everyFifteenMinutes()
    ->withoutOverlapping();
