<?php

namespace App\PaginaWeb;

// Registro privado del origen y consentimiento de una reserva web.
// La única interfaz anónima es PublicHotelReservationController; no ofrece listados ni edición.
class PublicHotelReservation extends CmsRecord
{
    protected $table = 'pw_hotel_bookings';
    protected $guarded = array('id');
    protected $hidden = array('request_key', 'accepted_terms', 'email', 'phone', 'guest_name', 'notes');
    public $urls_acciones = '{"show":"web/id_fila"}';
    protected static $listColumns = array('reference' => 'Referencia', 'guest_name' => 'Huésped', 'email' => 'Correo', 'reservation_id' => 'Reserva', 'created_at' => 'Creada');
    public $encabezado_tabla = array('Selección', 'Referencia', 'Huésped', 'Correo', 'Reserva', 'Creada');

    protected static function listQuery($search)
    {
        $ids = HotelSite::where('empresa_id', \Auth::check() ? \Auth::user()->empresa_id : 0)->lists('id');
        return parent::listQuery($search)->whereIn('site_id', $ids);
    }

    public function reservation() { return $this->belongsTo(\App\Hotel\HotelReservation::class, 'reservation_id'); }
    public function validar_eliminacion($id) { return 'Conserve el origen web. Anule la reserva desde Gestión Hotelera.'; }
}
