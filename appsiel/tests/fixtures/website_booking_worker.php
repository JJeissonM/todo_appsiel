<?php

// Trabajador CLI de la prueba de concurrencia. Nunca atiende solicitudes web.
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../../bootstrap/autoload.php';
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment(array('local','testing'))) exit(2);
$mode = $argv[1];
$roomId = (int)$argv[2];
$site = App\PaginaWeb\HotelSite::findOrFail((int)$argv[3]);
$token = $argv[4];
try {
    if ($mode === 'public') {
        app(App\PaginaWeb\Services\PublicHotelBookingService::class)->book($site, array(
            'arrival'=>'2036-04-10','departure'=>'2036-04-12','guests'=>1,'room_id'=>$roomId,
            'guest_name'=>'CMS concurrencia '.$token,'email'=>'cms-concurrency@example.invalid','phone'=>'3000000000','notes'=>'Prueba de concurrencia',
        ), $token);
    } else {
        App\Hotel\HotelReservation::create(array(
            'empresa_id'=>$site->empresa_id,'room_id'=>$roomId,
            'cliente_id'=>(int)Illuminate\Support\Facades\DB::table('vtas_clientes')->orderBy('id')->value('id'),
            'reserved_from'=>'2036-04-10 15:00:00','reserved_until'=>'2036-04-12 12:00:00','status'=>'ACTIVA','notes'=>'CMS concurrencia interna',
        ));
    }
    echo 'CREATED';
} catch (Exception $e) {
    if ($e instanceof DomainException || $e instanceof Illuminate\Validation\ValidationException || strpos($e->getMessage(),'cruza') !== false) echo 'CONFLICT';
    else { echo get_class($e).': '.$e->getMessage(); exit(3); }
}
