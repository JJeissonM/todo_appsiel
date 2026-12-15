<?php

namespace App\Http\Controllers\web;

use App\Http\Controllers\Controller;
use App\PaginaWeb\HotelSite;
use App\PaginaWeb\HotelBookingSection;
use App\PaginaWeb\PublicHotelReservation;
use App\PaginaWeb\Services\PublicHotelBookingService;
use Illuminate\Http\Request;

class PublicHotelReservationController extends Controller
{
    private function site($slug)
    {
        if (!filter_var(env('HOTEL_MODULE_ENABLED', env('HOTEL_MODULE_SEEDERS_ENABLED', false)), FILTER_VALIDATE_BOOLEAN)) abort(404);
        if (\App\Sistema\Aplicacion::where('app', 'pagina_web')->value('estado') === 'Inactivo') abort(404);
        // Una sección publicada es condición necesaria para abrir su endpoint público.
        $site = HotelSite::where('booking_slug', $slug)->where('is_active', 1)->firstOrFail();
        $published = \DB::table('pw_hotel_booking_sections as booking')
            ->join('pw_widget as widget', 'widget.id', '=', 'booking.widget_id')
            ->join('pw_paginas as page', 'page.id', '=', 'widget.pagina_id')
            ->join('pw_seccion as section', 'section.id', '=', 'widget.seccion_id')
            ->where('booking.site_id', $site->id)->where('widget.estado', 'ACTIVO')
            ->whereIn('page.estado', array('Activo','Activa'))
            ->where('section.is_active', 1)->where('section.codigo', 'hotel_booking')->exists();
        if (!$published) abort(404);
        return $site;
    }

    public function availability(Request $request, $slug)
    {
        $site = $this->site($slug);
        $this->validate($request, array('arrival' => 'required|date_format:Y-m-d', 'departure' => 'required|date_format:Y-m-d', 'guests' => 'required|integer|min:1|max:30'));
        try {
            $rooms = app(PublicHotelBookingService::class)->availableRooms($site, $request->only('arrival','departure','guests'));
            return response()->json(array('rooms' => $rooms))->header('Cache-Control', 'no-store');
        } catch (\DomainException $e) {
            return response()->json(array('message' => $e->getMessage()), 422);
        }
    }

    public function store(Request $request, $slug)
    {
        $site = $this->site($slug);
        $this->validate($request, array(
            'arrival' => 'required|date_format:Y-m-d', 'departure' => 'required|date_format:Y-m-d',
            'guests' => 'required|integer|min:1|max:30', 'room_id' => 'required|integer|min:1',
            'guest_name' => 'required|string|max:150', 'email' => 'required|email|max:180',
            'phone' => 'required|string|max:40', 'notes' => 'string|max:1500',
            'terms' => 'accepted', 'website' => 'size:0', 'booking_token' => 'required|string|size:64',
        ));
        $tokens = $request->session()->get('hotel_booking_tokens', array());
        $token = $request->input('booking_token');
        if (!isset($tokens[$token]) || (int)$tokens[$token]['site_id'] !== (int)$site->id || $tokens[$token]['expires'] < time() || !isset($tokens[$token]['terms_hash']) || !hash_equals($tokens[$token]['terms_hash'], hash('sha256', $site->terms))) {
            return redirect()->back()->withInput($request->except('_token','booking_token'))->withErrors(array('booking' => 'El formulario venció. Consulte disponibilidad y vuelva a enviar.'));
        }
        try {
            $booking = app(PublicHotelBookingService::class)->book($site, $request->only('arrival','departure','guests','room_id','guest_name','email','phone','notes'), $token);
        } catch (\DomainException $e) {
            return redirect()->back()->withInput($request->except('_token','booking_token'))->withErrors(array('booking' => $e->getMessage()));
        }
        app(\App\PaginaWeb\Services\BookingNotificationService::class)->send($booking);
        $request->session()->put('hotel_booking_receipt', array('site_id' => $site->id, 'reference' => $booking->reference));
        return redirect()->route('hotel.public.receipt', array($site->booking_slug, $booking->reference));
    }

    public function receipt(Request $request, $slug, $reference)
    {
        $site = $this->site($slug);
        $receipt = $request->session()->get('hotel_booking_receipt', array());
        if (!isset($receipt['reference']) || !hash_equals($receipt['reference'], $reference) || (int)$receipt['site_id'] !== (int)$site->id) abort(404);
        $booking = PublicHotelReservation::with('reservation')->where('site_id', $site->id)->where('reference', $reference)->firstOrFail();
        return response()->view('web.hotel.receipt', compact('site','booking'))->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
