<?php

namespace App\PaginaWeb\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class CmsInstallationService
{
    public function install()
    {
        DB::transaction(function () {
            foreach (SectionCatalog::definitions() as $code => $definition) {
                $row = DB::table('pw_seccion')->where('codigo', $code)->first();
                if (!$row) DB::table('pw_seccion')->insert(array(
                    'codigo' => $code, 'nombre' => $definition[0], 'descripcion' => $definition[0],
                    'preview' => '', 'tipo' => 'GENERICO', 'is_active' => 1, 'orden' => 10,
                    'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
                ));
            }
            $appId = (int)DB::table('sys_aplicaciones')->where('app', 'pagina_web')->value('id');
            if (!$appId) throw new \RuntimeException('Instale la aplicación Página Web antes del catálogo CMS.');
            $codes = array();
            foreach (SectionCatalog::definitions() as $code => $definition) $codes[$code] = $definition[0];
            $this->register($appId, 'Catálogo de secciones', 'pw_seccion', 'App\\web\\Seccion', array(
                $this->field('Nombre de sección CMS','nombre','bsText'),
                $this->field('Descripción de sección CMS','descripcion','bsText'),
                $this->field('Componente de sección CMS','codigo','select',json_encode($codes)),
                $this->field('Vista previa de sección CMS','preview','imagen','',false),
                $this->field('Tipo de sección CMS','tipo','select','{"GENERICO":"GENERICO","ESTANDAR":"ESTANDAR"}',true,'GENERICO'),
                $this->field('Sección CMS activa','is_active','select','{"1":"Sí","0":"No"}',true,'1'),
                $this->field('Orden de sección CMS','orden','bsText','',true,'10'),
            ), 'pagina_web.sections', true);
            $this->register($appId, 'Sitios web hoteleros', 'pw_hotel_sites', 'App\\PaginaWeb\\HotelSite', array(
                $this->field('Nombre del sitio hotelero','name','bsText'),
                $this->field('Código público del hotel','booking_slug','bsText'),
                $this->field('Hora de check-in web (HH:MM)','check_in_time','bsText','',true,'15:00'),
                $this->field('Hora de check-out web (HH:MM)','check_out_time','bsText','',true,'12:00'),
                $this->field('Máximo de noches web','max_nights','bsText','',true,'30'),
                $this->field('Reservas web habilitadas','is_active','select','{"1":"Sí","0":"No"}',true,'0'),
                $this->field('Condiciones de reserva web','terms','bsTextArea'),
            ), 'pagina_web.hotel_sites', true);
            $this->register($appId, 'Formularios de reservas', 'pw_hotel_booking_sections', 'App\\PaginaWeb\\HotelBookingSection', array(
                $this->field('Bloque de reservas web','widget_id','select','model_App\\web\\Widget'),
                $this->field('Sitio del formulario de reservas','site_id','select','model_App\\PaginaWeb\\HotelSite'),
                $this->field('Título del formulario de reservas','title','bsText','',true,'Reserva tu estadía'),
                $this->field('Introducción del formulario de reservas','introduction','bsTextArea','',false),
            ), 'pagina_web.booking_sections', true);
            $this->register($appId, 'Reservas recibidas por web', 'pw_hotel_bookings', 'App\\PaginaWeb\\PublicHotelReservation', array(
                $this->field('Referencia de reserva web','reference','bsText'),
                $this->field('Contacto de reserva web','guest_name','bsText'),
                $this->field('Correo de reserva web','email','bsText'),
                $this->field('Teléfono de reserva web','phone','bsText'),
                $this->field('Huéspedes de reserva web','guests','bsText'),
                $this->field('Reserva hotelera vinculada','reservation_id','select','model_App\\Hotel\\HotelReservation'),
                $this->field('Observaciones de reserva web','notes','bsTextArea','',false),
                $this->field('Consentimiento de reserva web','accepted_terms','bsTextArea'),
                $this->field('Aceptado en','accepted_at','bsText'),
                $this->field('Estado de confirmación por correo web','notification_status','bsText'),
            ), 'pagina_web.bookings', false);
            $this->permission($appId, 0, 'pagina_web.manage', 'Administrar contenidos web', 'pagina_web');
            app(CmsMenuService::class)->install($appId);
        });
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function field($label, $name, $type, $options = '', $required = true, $value = 'null')
    {
        return array('descripcion' => $label, 'name' => $name, 'tipo' => $type, 'opciones' => $options,
            'value' => $value, 'atributos' => '{"class":"form-control"}', 'definicion' => '',
            'requerido' => $required ? 1 : 0, 'editable' => 1, 'unico' => 0);
    }

    private function register($appId, $label, $table, $namespace, $fields, $permissionName, $editable)
    {
        $model = DB::table('sys_modelos')->where('name_space', $namespace)->first();
        $data = array('descripcion' => $label, 'modelo' => $table, 'name_space' => $namespace,
            'modelo_relacionado' => '', 'url_crear' => $editable ? 'web/create' : '',
            'url_edit' => $editable ? 'web/id_fila/edit' : '', 'url_ver' => 'web/id_fila',
            'url_print' => '', 'enlaces' => '', 'url_estado' => '', 'url_eliminar' => '',
            'controller_complementario' => '', 'url_form_create' => '',
            'home_miga_pan' => 'pagina_web,Página Web', 'ruta_storage_imagen' => '', 'ruta_storage_archivo_adjunto' => '',
            'updated_at' => date('Y-m-d H:i:s'));
        if ($model) {
            $modelId = $model->id;
            DB::table('sys_modelos')->where('id', $modelId)->update($data);
        } else {
            $data['created_at'] = date('Y-m-d H:i:s');
            $modelId = DB::table('sys_modelos')->insertGetId($data);
        }
        // Los campos CMS son exclusivos; no altera definiciones de otras aplicaciones.
        foreach ($fields as $order => $field) {
            if (!$editable) $field['editable'] = 0;
            $existing = DB::table('sys_campos')->where('descripcion', $field['descripcion'])->where('name', $field['name'])->first();
            if ($existing) {
                $fieldId = $existing->id;
                // Conserva tipo, atributos, requisitos y valores configurados en la instalación.
                if ($namespace === 'App\\web\\Seccion' && $field['name'] === 'codigo' && $existing->tipo === 'select') {
                    DB::table('sys_campos')->where('id', $fieldId)->update(array('opciones'=>$field['opciones']));
                }
            } else $fieldId = DB::table('sys_campos')->insertGetId($field);
            if (!DB::table('sys_modelo_tiene_campos')->where('core_modelo_id', $modelId)->where('core_campo_id', $fieldId)->exists()) {
                DB::table('sys_modelo_tiene_campos')->insert(array('core_modelo_id' => $modelId, 'core_campo_id' => $fieldId, 'orden' => $order + 1));
            }
        }
        $this->permission($appId, $modelId, $permissionName, $label, 'web');
    }

    private function permission($appId, $modelId, $name, $label, $url)
    {
        $permission = Permission::firstOrNew(array('name' => $name));
        $permission->fill(array('core_app_id' => $appId, 'modelo_id' => $modelId, 'descripcion' => $label,
            'url' => $url, 'parent' => 0, 'orden' => 20, 'enabled' => 1, 'fa_icon' => 'globe'));
        $permission->save();
        foreach (array('SuperAdmin','Administrador','WebMaster') as $roleName) {
            $role = Role::where('name', $roleName)->first();
            if ($role && !DB::table('role_has_permissions')->where('role_id', $role->id)->where('permission_id', $permission->id)->exists()) $role->givePermissionTo($permission);
        }
    }
}
