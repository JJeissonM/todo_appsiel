<?php

// Rutas independientes del CRUD administrativo y de la tienda.
Route::get('hotel-online/{slug}/disponibilidad', 'web\PublicHotelReservationController@availability')
    ->middleware('throttle:30,1')->name('hotel.public.availability');
Route::post('hotel-online/{slug}/reservar', 'web\PublicHotelReservationController@store')
    ->middleware('throttle:6,1')->name('hotel.public.store');
Route::get('hotel-online/{slug}/confirmacion/{reference}', 'web\PublicHotelReservationController@receipt')
    ->middleware('throttle:30,1')->name('hotel.public.receipt');
