<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        Commands\ConciliarLibroVacaciones::class,
        Commands\RetryWebsiteBookingEmails::class,
        Commands\ReconstruirRetenciones::class,
        // Commands\Inspire::class,
        Commands\GenerarAuxiliarTerceros::class,
        Commands\RunSqlFileWithChecks::class,
        Commands\CorregirMedioRecaudoMovimientos::class,
        Commands\ConvertirFacturasEstudiantesElectronicas::class,
        Commands\DiagnosticarTurnosPiloto::class,
        Commands\LiberarNotasCreditoBotComoFactura::class,
        Commands\ConciliarConsecutivosPos::class,
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // $schedule->command('inspire')
        //          ->hourly();
    }
}
