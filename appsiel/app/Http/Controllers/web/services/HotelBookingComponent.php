<?php

namespace App\Http\Controllers\web\services;

use App\PaginaWeb\HotelBookingSection;

class HotelBookingComponent implements IDrawComponent
{
    private $widget;
    public function __construct($widget) { $this->widget = $widget; }

    public function DrawComponent()
    {
        if (!filter_var(env('HOTEL_MODULE_ENABLED', env('HOTEL_MODULE_SEEDERS_ENABLED', false)), FILTER_VALIDATE_BOOLEAN)) return '';
        $section = HotelBookingSection::with('site')->where('widget_id', $this->widget)->first();
        if (!$section || !$section->site || !$section->site->is_active) return '';
        $site = $section->site;
        $token = bin2hex(random_bytes(32));
        $tokens = session()->get('hotel_booking_tokens', array());
        foreach ($tokens as $key => $value) if ($value['expires'] < time()) unset($tokens[$key]);
        while (count($tokens) >= 8) array_shift($tokens);
        $tokens[$token] = array('site_id' => $site->id, 'expires' => time() + 7200, 'terms_hash' => hash('sha256', $site->terms));
        session()->put('hotel_booking_tokens', $tokens);
        return view('web.hotel.booking-form', compact('section','site','token'))->render();
    }

    public function viewComponent()
    {
        $modelId = \App\Sistema\Modelo::where('name_space', 'App\\PaginaWeb\\HotelBookingSection')->value('id');
        $record = HotelBookingSection::where('widget_id', $this->widget)->first();
        return redirect($record ? 'web/' . $record->id . '/edit?id=10&id_modelo=' . $modelId : 'web/create?id=10&id_modelo=' . $modelId . '&widget_id=' . $this->widget);
    }
}
