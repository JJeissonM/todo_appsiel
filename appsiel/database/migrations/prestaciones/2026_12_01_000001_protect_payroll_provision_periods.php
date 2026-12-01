<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ProtectPayrollProvisionPeriods extends Migration
{
    public function up()
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            throw new RuntimeException('Esta migración requiere MySQL 5.7+ o MariaDB con columnas generadas.');
        }
        $tablas = ['core_empresas', 'core_consecutivos_documentos', 'nom_consolidados_prestaciones_sociales',
            'nom_contabilizaciones_procesos', 'contab_doc_encabezados', 'contab_doc_registros',
            'contab_movimientos', 'cxp_movimientos'];
        foreach ($tablas as $tabla) {
            $metadata = DB::select('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$tabla]);
            if (count($metadata) !== 1 || strtoupper($metadata[0]->ENGINE) !== 'INNODB') {
                throw new RuntimeException('La integridad transaccional requiere InnoDB: ' . $tabla);
            }
        }
        // No deduplicar automáticamente: las diferencias requieren conciliación.
        $duplicados = DB::select("SELECT nom_contrato_id FROM nom_consolidados_prestaciones_sociales
            GROUP BY nom_contrato_id, tipo_prestacion, EXTRACT(YEAR_MONTH FROM fecha_fin_mes) HAVING COUNT(*) > 1 LIMIT 1");
        $procesos = DB::select("SELECT core_empresa_id FROM nom_contabilizaciones_procesos
            WHERE proceso_contabilizado = 'provision_prestaciones_sociales'
            GROUP BY core_empresa_id, EXTRACT(YEAR_MONTH FROM fecha) HAVING COUNT(*) > 1 LIMIT 1");
        if ($duplicados || $procesos) {
            throw new RuntimeException('Existen períodos duplicados. Conciliarlos antes de instalar los índices.');
        }
        // Cada ALTER es atómico; las comprobaciones permiten reanudar si el
        // segundo ALTER falla, sin eliminar ni reescribir los registros previos.
        if (!Schema::hasColumn('nom_consolidados_prestaciones_sociales', 'periodo_consolidado')) {
            DB::statement('ALTER TABLE nom_consolidados_prestaciones_sociales
                ADD periodo_consolidado INT GENERATED ALWAYS AS (EXTRACT(YEAR_MONTH FROM fecha_fin_mes)) STORED,
                ADD UNIQUE KEY nom_consolidado_contrato_prestacion_mes_unique
                    (nom_contrato_id, tipo_prestacion, periodo_consolidado)');
        }
        if (!Schema::hasColumn('nom_contabilizaciones_procesos', 'periodo_provision')) {
            // Otros procesos (documentos de nómina, PILA) pueden tener varios
            // documentos por mes: NULL los excluye de esta restricción.
            DB::statement("ALTER TABLE nom_contabilizaciones_procesos
                ADD periodo_provision INT GENERATED ALWAYS AS
                    (CASE WHEN proceso_contabilizado = 'provision_prestaciones_sociales'
                          THEN EXTRACT(YEAR_MONTH FROM fecha) ELSE NULL END) STORED,
                ADD UNIQUE KEY nom_provision_empresa_mes_unique (core_empresa_id, periodo_provision)");
        }
    }

    public function down()
    {
        if (Schema::hasColumn('nom_contabilizaciones_procesos', 'periodo_provision')) {
            DB::statement('ALTER TABLE nom_contabilizaciones_procesos DROP INDEX nom_provision_empresa_mes_unique, DROP COLUMN periodo_provision');
        }
        if (Schema::hasColumn('nom_consolidados_prestaciones_sociales', 'periodo_consolidado')) {
            DB::statement('ALTER TABLE nom_consolidados_prestaciones_sociales DROP INDEX nom_consolidado_contrato_prestacion_mes_unique, DROP COLUMN periodo_consolidado');
        }
    }
}
