<?php

namespace App\PaginaWeb\Services;

use App\PaginaWeb\PublicHotelReservation;
use App\PaginaWeb\HotelSite;
use App\Core\Empresa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class BookingNotificationService
{
    public function send(PublicHotelReservation $booking)
    {
        // Se llama después de confirmar la reserva. Un error de correo nunca
        // revierte la reserva ni se presenta como un error de disponibilidad.
        return DB::transaction(function () use ($booking) {
            $booking = PublicHotelReservation::where('id', $booking->id)->lockForUpdate()->firstOrFail();
            if ($booking->notification_status === 'SENT') return true;
            if (!$booking->reservation || $booking->reservation->status !== \App\Hotel\HotelReservation::STATUS_ACTIVA) {
                $booking->notification_status = 'SKIPPED';
                $booking->save();
                return true;
            }
            $site = HotelSite::findOrFail($booking->site_id);
            $company = Empresa::findOrFail($site->empresa_id);
            try {
                Mail::send('web.hotel.booking-email', compact('booking','site','company'), function ($message) use ($booking, $site) {
                    $message->to($booking->email, $booking->guest_name)->subject('Tu reserva en ' . $site->name . ' · ' . $booking->reference);
                });
                if (count(Mail::failures()) > 0) throw new \RuntimeException('El transporte rechazó el destinatario.');
                $booking->notification_status = 'SENT';
                $booking->notification_sent_at = date('Y-m-d H:i:s');
                $booking->save();
                return true;
            } catch (\Exception $e) {
                $booking->notification_status = 'FAILED';
                $booking->save();
                Log::warning('No se pudo enviar la confirmación de reserva web.', array('reference' => $booking->reference));
                return false;
            }
        });
    }
}
