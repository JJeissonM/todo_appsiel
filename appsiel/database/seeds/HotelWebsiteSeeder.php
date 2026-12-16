<?php

use Illuminate\Database\Seeder;
use App\Hotel\HotelRoom;
use App\PaginaWeb\Services\HotelWebsiteInstaller;

class HotelWebsiteSeeder extends Seeder
{
    public function run()
    {
        if (!filter_var(env('HOTEL_MODULE_ENABLED', env('HOTEL_MODULE_SEEDERS_ENABLED', false)), FILTER_VALIDATE_BOOLEAN)) {
            throw new \RuntimeException('Habilite Gestión Hotelera antes de instalar el sitio.');
        }
        $empresaId = (int)env('HOTEL_WEBSITE_EMPRESA_ID', HotelRoom::orderBy('empresa_id')->value('empresa_id'));
        $reset = filter_var(env('HOTEL_WEBSITE_RESET', false), FILTER_VALIDATE_BOOLEAN);
        $upgrade = filter_var(env('HOTEL_WEBSITE_UPGRADE_CMS', false), FILTER_VALIDATE_BOOLEAN);
        $site = app(HotelWebsiteInstaller::class)->install($empresaId, $reset, $upgrade);
        if ($this->command) $this->command->info('Sitio hotelero instalado: ' . $site->name . '. Página de reservas: /sitio-reservas');
    }
}
