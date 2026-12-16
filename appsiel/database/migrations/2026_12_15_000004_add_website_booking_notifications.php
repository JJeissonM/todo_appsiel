<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddWebsiteBookingNotifications extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('pw_hotel_bookings')) return;
        if (Schema::hasColumn('pw_hotel_bookings', 'notification_status') && Schema::hasColumn('pw_hotel_bookings', 'notification_sent_at')) return;
        Schema::table('pw_hotel_bookings', function (Blueprint $table) {
            if (!Schema::hasColumn('pw_hotel_bookings', 'notification_status')) $table->string('notification_status', 15)->default('PENDING')->index();
            if (!Schema::hasColumn('pw_hotel_bookings', 'notification_sent_at')) $table->dateTime('notification_sent_at')->nullable();
        });
    }

    public function down()
    {
        if (!Schema::hasTable('pw_hotel_bookings')) return;
        Schema::table('pw_hotel_bookings', function (Blueprint $table) {
            if (Schema::hasColumn('pw_hotel_bookings', 'notification_status')) {
                $table->dropIndex('pw_hotel_bookings_notification_status_index');
                $table->dropColumn('notification_status');
            }
            if (Schema::hasColumn('pw_hotel_bookings', 'notification_sent_at')) $table->dropColumn('notification_sent_at');
        });
    }
}
