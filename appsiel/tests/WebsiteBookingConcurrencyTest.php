<?php

use App\Hotel\HotelRoom;
use App\PaginaWeb\HotelSite;
use Illuminate\Support\Facades\DB;

class WebsiteBookingConcurrencyTest extends TestCase
{
    public function test_reserva_interna_y_publica_simultaneas_no_duplican_habitacion()
    {
        if (!app()->environment(array('local','testing')) || !function_exists('proc_open') || DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Requiere procesos CLI y MySQL local/de pruebas.');
        }
        $site=HotelSite::where('is_active',1)->firstOrFail();
        $room=HotelRoom::where('empresa_id',$site->empresa_id)->firstOrFail()->replicate();
        $room->room_number='CMS-'.str_random(10);$room->capacity=1;$room->status='DISPONIBLE';$room->is_active=1;$room->save();
        $token=bin2hex(random_bytes(32));
        $processes=array();
        try {
            DB::beginTransaction();
            DB::table('hotel_rooms')->where('id',$room->id)->lockForUpdate()->first();
            foreach (array('public','internal') as $mode) {
                $command=escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/fixtures/website_booking_worker.php').' '.escapeshellarg($mode).' '.(int)$room->id.' '.(int)$site->id.' '.escapeshellarg($token);
                $pipes=array();
                $process=proc_open($command,array(0=>array('pipe','r'),1=>array('pipe','w'),2=>array('pipe','w')),$pipes,base_path());
                if (!is_resource($process)) throw new RuntimeException('No inició el trabajador.');
                fclose($pipes[0]);$processes[]=array($process,$pipes);
            }
            // Ambos procesos esperan el mismo bloqueo antes de guardar.
            usleep(500000);
            DB::commit();
            $results=array();
            foreach ($processes as $entry) {
                $results[]=trim(stream_get_contents($entry[1][1]));
                $error=stream_get_contents($entry[1][2]);
                fclose($entry[1][1]);fclose($entry[1][2]);
                $this->assertSame(0,proc_close($entry[0]),$error);
            }
            $processes=array();
            sort($results);
            $this->assertSame(array('CONFLICT','CREATED'),$results);
            $this->assertEquals(1,DB::table('hotel_reservations')->where('room_id',$room->id)->count());
        } finally {
            if (DB::connection()->transactionLevel()) DB::rollBack();
            foreach ($processes as $entry) {
                if (is_resource($entry[0])) proc_terminate($entry[0]);
            }
            $reservationIds=DB::table('hotel_reservations')->where('room_id',$room->id)->lists('id');
            DB::table('pw_hotel_bookings')->whereIn('reservation_id',$reservationIds)->delete();
            DB::table('hotel_reservations')->where('room_id',$room->id)->delete();
            $thirdPartyIds=DB::table('core_terceros')->where('descripcion','CMS concurrencia '.$token)->where('creado_por','hotel-online')->lists('id');
            DB::table('vtas_clientes')->whereIn('core_tercero_id',$thirdPartyIds)->delete();
            DB::table('core_terceros')->whereIn('id',$thirdPartyIds)->delete();
            DB::table('hotel_rooms')->where('id',$room->id)->delete();
        }
    }
}
