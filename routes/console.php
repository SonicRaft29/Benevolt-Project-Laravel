<?php

use App\Services\StatistiquesBenevolt;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Output\OutputInterface;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('benevolt:statistiques', function (StatistiquesBenevolt $statistiques) {
    $this->output->writeln(json_encode($statistiques->lire(), JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
})->purpose('Lire les statistiques mises en cache pour le rapport Power BI local');
