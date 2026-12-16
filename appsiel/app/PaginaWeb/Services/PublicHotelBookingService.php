<?php

namespace App\PaginaWeb\Services;

use App\Hotel\HotelReservation;
use App\Hotel\HotelRoom;
use App\Hotel\Services\HotelReservationService;
use App\PaginaWeb\HotelSite;
use App\PaginaWeb\PublicHotelReservation;
use App\Core\Tercero;
use App\Ventas\Cliente;
use App\Ventas\Services\CustomerServices;
use Illuminate\Support\Facades\DB;

class PublicHotelBookingService
{
    public function period(HotelSite $site, array $input)
    {
        $timezone = new \DateTimeZone(config('app.timezone', 'America/Bogota'));
        $dates = array();
        foreach (array('arrival', 'departure') as $field) {
            $value = isset($input[$field]) ? $input[$field] : '';
            $date = \DateTime::createFromFormat('!Y-m-d', $value, $timezone);
            if (!$date || $date->format('Y-m-d') !== $value) throw new \DomainException('Ingrese fechas válidas de llegada y salida.');
            $dates[] = $date;
        }
        $nights = (int)$dates[0]->diff($dates[1])->format('%r%a');
        if ($nights < 1 || $nights > (int)$site->max_nights) throw new \DomainException('La estadía debe ser de 1 a ' . $site->max_nights . ' noches.');
        $from = $dates[0]->format('Y-m-d') . ' ' . $site->check_in_time . ':00';
        $until = $dates[1]->format('Y-m-d') . ' ' . $site->check_out_time . ':00';
        if ($from <= (new \DateTime('now', $timezone))->format('Y-m-d H:i:s')) throw new \DomainException('Seleccione una llegada futura según la hora de check-in del hotel.');
        return array($from, $until, $nights);
    }

    public function availableRooms(HotelSite $site, array $input)
    {
        list($from, $until) = $this->period($site, $input);
        $guests = isset($input['guests']) ? (int)$input['guests'] : 1;
        if ($guests < 1 || $guests > 30) throw new \DomainException('Ingrese entre 1 y 30 huéspedes.');
        $rooms = HotelRoom::where('empresa_id', $site->empresa_id)->where('is_active', 1)
            ->where('capacity', '>=', $guests)->whereNotIn('status', array(HotelRoom::STATUS_BLOQUEADA, HotelRoom::STATUS_MANTENIMIENTO))
            ->orderBy('capacity')->orderBy('room_number')->get();
        $available = array();
        $service = app(HotelReservationService::class);
        foreach ($rooms as $room) {
            $reservation = new HotelReservation(array('empresa_id' => $site->empresa_id, 'room_id' => $room->id, 'reserved_from' => $from, 'reserved_until' => $until, 'status' => HotelReservation::STATUS_ACTIVA));
            if ($service->getAvailabilityError($reservation) === null) {
                $available[] = array('id' => $room->id, 'type' => $room->room_type, 'capacity' => (int)$room->capacity);
            }
        }
        return $available;
    }

    public function requestKey($token)
    {
        return hash_hmac('sha256', $token, config('app.key'));
    }

    public function book(HotelSite $site, array $input, $token)
    {
        for ($attempt = 0; $attempt < 20; $attempt++) {
            try {
                return $this->persistBooking($site, $input, $token);
            } catch (\Illuminate\Database\QueryException $e) {
                // El índice único también protege reservas simultáneas de distintos sitios.
                if (!isset($e->errorInfo[1]) || (int)$e->errorInfo[1] !== 1062 ||
                    strpos($e->errorInfo[2], 'pw_hotel_bookings_reference_unique') === false) throw $e;
            }
        }
        throw new \DomainException('No fue posible asignar una referencia. Intente reservar nuevamente.');
    }

    protected function generateReference()
    {
        $alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $reference = '';
        for ($i = 0; $i < 5; $i++) $reference .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        return $reference;
    }

    private function persistBooking(HotelSite $site, array $input, $token)
    {
        // Bloquea primero el sitio: también serializa la idempotencia y la creación
        // de clientes. El bloqueo de habitación se comparte con recepción y el CRUD.
        return DB::transaction(function () use ($site, $input, $token) {
            $site = HotelSite::where('id', $site->id)->where('is_active', 1)->lockForUpdate()->first();
            if (!$site) throw new \DomainException('Las reservas en línea no están disponibles.');
            $key = $this->requestKey($token);
            $existing = PublicHotelReservation::where('request_key', $key)->lockForUpdate()->first();
            if ($existing) return $existing;
            list($from, $until) = $this->period($site, $input);
            $room = HotelRoom::where('empresa_id', $site->empresa_id)->where('id', (int)$input['room_id'])->lockForUpdate()->first();
            if (!$room || !$room->is_active || $room->capacity < (int)$input['guests'] || in_array($room->status, array(HotelRoom::STATUS_BLOQUEADA, HotelRoom::STATUS_MANTENIMIENTO))) {
                throw new \DomainException('La habitación no está disponible para esa cantidad de huéspedes.');
            }
            $reservation = new HotelReservation(array('empresa_id' => $site->empresa_id, 'room_id' => $room->id, 'reserved_from' => $from, 'reserved_until' => $until, 'status' => HotelReservation::STATUS_ACTIVA));
            $error = app(HotelReservationService::class)->getAvailabilityError($reservation, true);
            if ($error !== null) throw new \DomainException('La habitación acaba de ocuparse. Consulte nuevamente la disponibilidad.');
            $reference = $this->generateReference();
            $client = $this->createProvisionalGuest($site, $input);
            $reservation->cliente_id = $client->id;
            $reservation->notes = 'Reserva web ' . $reference . '. Huéspedes: ' . (int)$input['guests'] . '. ' . trim(isset($input['notes']) ? $input['notes'] : '');
            $reservation->save();
            // Una sesión administrativa puede reservar como visitante; no atribuirla al empleado.
            DB::table('hotel_reservations')->where('id', $reservation->id)->update(array('created_by' => null));
            $reservation->syncRoomStatus();
            return PublicHotelReservation::create(array(
                'site_id' => $site->id, 'reservation_id' => $reservation->id,
                'reference' => $reference, 'request_key' => $key,
                'guest_name' => trim($input['guest_name']), 'email' => strtolower(trim($input['email'])),
                'phone' => trim($input['phone']), 'guests' => (int)$input['guests'],
                'notes' => isset($input['notes']) ? trim($input['notes']) : '',
                'accepted_terms' => $site->terms, 'accepted_at' => date('Y-m-d H:i:s'),
            ));
        });
    }

    private function createProvisionalGuest(HotelSite $site, array $input)
    {
        // Nunca enlazar ni sobrescribir un tercero existente a partir de datos anónimos.
        // Identificación numérica temporal; recepción debe completar el documento real.
        do {
            $identification = '99' . random_int(100000000000, 999999999999);
        } while (Tercero::where('numero_identificacion', $identification)->exists());
        $data = (new CustomerServices())->preparar_datos(array(
            'core_empresa_id' => $site->empresa_id,
            'numero_identificacion' => $identification, 'id_tipo_documento_id' => 13,
            'descripcion' => trim($input['guest_name']), 'email' => strtolower(trim($input['email'])),
            'telefono1' => trim($input['phone']), 'creado_por' => 'hotel-online',
        ));
        // Selección explícita de bodega de la empresa, independiente de la sesión del visitante.
        $data['inv_bodega_id'] = (int)DB::table('inv_bodegas')->where('core_empresa_id', $site->empresa_id)->where('estado', 'Activo')->orderBy('id')->value('id');
        if (!$data['inv_bodega_id']) throw new \DomainException('El hotel debe configurar una bodega activa antes de habilitar reservas.');
        $thirdParty = Tercero::create($data);
        return Cliente::create(array_merge($data, array('core_tercero_id' => $thirdParty->id)));
    }
}
