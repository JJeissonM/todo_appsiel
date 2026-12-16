<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateWebsiteHotelBookingTables extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('pw_seccion') || !Schema::hasTable('pw_paginas') || !Schema::hasTable('pw_widget')) return;
        if (!Schema::hasTable('pw_hotel_sites')) Schema::create('pw_hotel_sites', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('empresa_id')->unsigned()->unique();
            $table->string('name');
            $table->string('booking_slug')->unique();
            $table->string('check_in_time', 5)->default('15:00');
            $table->string('check_out_time', 5)->default('12:00');
            $table->integer('max_nights')->unsigned()->default(30);
            $table->boolean('is_active')->default(0);
            $table->text('terms');
            $table->timestamps();
        });
        if (!Schema::hasTable('pw_hotel_booking_sections')) Schema::create('pw_hotel_booking_sections', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('widget_id')->unsigned()->unique();
            $table->integer('site_id')->unsigned()->index();
            $table->string('title')->default('Reserva tu estadía');
            $table->text('introduction')->nullable();
            $table->timestamps();
        });
        if (!Schema::hasTable('pw_hotel_bookings')) Schema::create('pw_hotel_bookings', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('site_id')->unsigned()->index();
            $table->integer('reservation_id')->unsigned()->unique();
            $table->string('reference', 64)->unique();
            $table->string('request_key', 64)->unique();
            $table->string('guest_name');
            $table->string('email');
            $table->string('phone', 40);
            $table->integer('guests')->unsigned();
            $table->text('notes')->nullable();
            $table->text('accepted_terms');
            $table->dateTime('accepted_at');
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('pw_hotel_bookings');
        Schema::dropIfExists('pw_hotel_booking_sections');
        Schema::dropIfExists('pw_hotel_sites');
    }
}
