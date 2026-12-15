<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddWebsiteBookingNotifications extends Migration
{
    public function up()
    {
        Schema::table('pw_hotel_bookings', function (Blueprint $table) {
            $table->string('notification_status', 15)->default('PENDING')->index();
            $table->dateTime('notification_sent_at')->nullable();
        });
    }

    public function down()
    {
        Schema::table('pw_hotel_bookings', function (Blueprint $table) {
            $table->dropIndex('pw_hotel_bookings_notification_status_index');
            $table->dropColumn(array('notification_status','notification_sent_at'));
        });
    }
}
