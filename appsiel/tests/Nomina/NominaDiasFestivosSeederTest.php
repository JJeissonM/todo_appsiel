<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/../../database/seeds/NominaDiasFestivos2026Y2027Seeder.php';

class NominaDiasFestivosSeederTest extends TestCase
{
    public function test_omite_la_carga_si_la_tabla_no_existe()
    {
        (new NominaDiasFestivos2026Y2027Seeder())->run();
        $this->assertFalse(Schema::hasTable('nom_dias_festivos'));
    }

    public function test_carga_ambos_anios_y_al_repetir_conserva_los_registros_existentes()
    {
        $this->crearTabla(true);
        DB::table('nom_dias_festivos')->insert([
            ['fecha'=>'2026-01-01','observacion'=>'Descripción original','created_at'=>'2025-12-01 08:00:00','updated_at'=>'2025-12-01 08:00:00'],
            ['fecha'=>'2026-11-21','observacion'=>'Festivo local','created_at'=>null,'updated_at'=>null],
            ['fecha'=>'2025-12-25','observacion'=>'Año anterior','created_at'=>null,'updated_at'=>null],
        ]);
        $seeder = new NominaDiasFestivos2026Y2027Seeder();
        $seeder->run();
        $primeraCarga = DB::table('nom_dias_festivos')->orderBy('id')->get();
        $seeder->run();
        $this->assertEquals($primeraCarga, DB::table('nom_dias_festivos')->orderBy('id')->get());
        $this->assertEquals(40, DB::table('nom_dias_festivos')->count());
        $original = DB::table('nom_dias_festivos')->where('fecha', '2026-01-01')->first();
        $this->assertEquals('Descripción original', $original->observacion);
        $this->assertEquals('2025-12-01 08:00:00', $original->updated_at);
        $this->assertEquals(1, DB::table('nom_dias_festivos')->where('fecha', '2026-11-21')->count());
    }

    public function test_fechas_exactas_con_semana_santa_traslados_y_nuevo_festivo()
    {
        $this->crearTabla(false);
        (new NominaDiasFestivos2026Y2027Seeder())->run();
        $esperadas = [
            '2026-01-01','2026-01-12','2026-03-23','2026-04-02','2026-04-03',
            '2026-05-01','2026-05-18','2026-06-08','2026-06-15','2026-06-29',
            '2026-07-13','2026-07-20','2026-08-07','2026-08-17','2026-10-12',
            '2026-11-02','2026-11-16','2026-12-08','2026-12-25',
            '2027-01-01','2027-01-11','2027-03-22','2027-03-25','2027-03-26',
            '2027-05-01','2027-05-10','2027-05-31','2027-06-07','2027-07-05',
            '2027-07-12','2027-07-20','2027-08-07','2027-08-16','2027-10-18',
            '2027-11-01','2027-11-15','2027-12-08','2027-12-25',
        ];
        $reales = [];
        foreach (DB::table('nom_dias_festivos')->orderBy('fecha')->get() as $fila) {
            $reales[] = $fila->fecha;
            $this->assertNotEmpty($fila->observacion);
        }
        $this->assertSame($esperadas, $reales);
        $calendario = new App\Nomina\Services\CalendarioLaboralColombia();
        $this->assertArrayNotHasKey('2025-07-14', $calendario->nacionales(2025));
        $this->assertArrayHasKey('2026-07-13', $calendario->nacionales(2026));
        $this->assertArrayHasKey('2027-07-12', $calendario->nacionales(2027));
    }

    private function crearTabla($conTimestamps)
    {
        Schema::create('nom_dias_festivos', function (Blueprint $table) use ($conTimestamps) {
            $table->increments('id');
            $table->date('fecha');
            $table->string('observacion');
            if ($conTimestamps) { $table->timestamps(); }
        });
    }
}
