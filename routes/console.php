<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('loterias:importar --ultimos=30')->dailyAt('06:00')->timezone('America/Sao_Paulo')->withoutOverlapping();

Schedule::command('votacoes:lembrar')->everyFiveMinutes()->withoutOverlapping();
