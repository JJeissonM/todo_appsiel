<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\PaginaWeb\PublicHotelReservation;
use App\PaginaWeb\Services\BookingNotificationService;

class RetryWebsiteBookingEmails extends Command
{
    protected $signature = 'cms:retry-booking-emails {--limit=25 : Máximo de correos pendientes a procesar}';
    protected $description = 'Reintenta confirmaciones de reservas web pendientes o fallidas.';

    public function handle()
    {
        $limit = max(1, min(100, (int)$this->option('limit')));
        $bookings = PublicHotelReservation::whereIn('notification_status', array('PENDING','FAILED'))->orderBy('id')->take($limit)->get();
        $sent = 0;
        foreach ($bookings as $booking) if (app(BookingNotificationService::class)->send($booking)) $sent++;
        $this->info('Confirmaciones enviadas: ' . $sent . ' de ' . count($bookings) . '.');
        return $sent === count($bookings) ? 0 : 1;
    }
}
