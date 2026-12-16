<?php

namespace App\Console\Commands;

use App\Nomina\Services\ConciliacionLibroVacaciones;
use Illuminate\Console\Command;

class ConciliarLibroVacaciones extends Command
{
    protected $signature = 'nomina:conciliar-libro-vacaciones {empresa : ID de empresa} {--corte= : Fecha YYYY-MM-DD}';
    protected $description = 'Lista pagos sin libro de vacaciones; solo lectura, no infiere días de dinero u horas.';

    public function handle()
    {
        $empresa = (int)$this->argument('empresa');
        $corte = $this->option('corte') ?: date('Y-m-d');
        $fecha = \DateTime::createFromFormat('!Y-m-d', $corte);
        if ($empresa <= 0 || !$fecha || $fecha->format('Y-m-d') !== $corte) {
            $this->error('Empresa o fecha de corte inválida.'); return 1;
        }
        $query = ConciliacionLibroVacaciones::faltantes(null, $corte)->where('documento.core_empresa_id', $empresa);
        $total = 0;
        $this->line('registro;contrato;documento;fecha;concepto;devengo');
        $query->select('registro.id','registro.nom_contrato_id','registro.nom_doc_encabezado_id','documento.fecha','registro.nom_concepto_id','registro.valor_devengo')
            ->distinct()->orderBy('registro.id')->chunk(200, function ($filas) use (&$total) {
                foreach ($filas as $fila) {
                    $this->line(implode(';', (array)$fila)); $total++;
                }
            });
        $this->info('Líneas pendientes de conciliación: '.$total.'. Verifique días y períodos contra soportes antes de registrar pagos históricos.');
        return $total > 0 ? 2 : 0;
    }
}
