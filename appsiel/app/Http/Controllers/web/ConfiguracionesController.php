<?php

namespace App\Http\Controllers\web;

use App\web\Configuraciones;
use App\web\Configuracionfuente;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ConfiguracionesController extends Controller
{
    public function index() {}

    public function store(Request $request)
    {
        return $this->saveConfiguration($request, new Configuraciones);
    }

    public function update(Request $request, $id)
    {
        return $this->saveConfiguration($request, Configuraciones::findOrFail($id));
    }

    private function saveConfiguration(Request $request, Configuraciones $configuration)
    {
        $rules = array('fuentes'=>'array', 'fuentes.*'=>'exists:pw_fuentes,id');
        foreach (array('color_primario','color_segundario','color_terciario') as $field) $rules[$field] = 'required|regex:/^#[a-fA-F0-9]{6}$/';
        $this->validate($request, $rules);
        DB::transaction(function () use ($request, $configuration) {
            $configuration->fill($request->only('color_primario','color_segundario','color_terciario'));
            $configuration->save();
            // Al cambiar solo colores no se eliminan fuentes utilizadas por los componentes.
            if ($request->has('fuentes')) {
                $selected = array_values(array_unique(array_filter((array)$request->input('fuentes'))));
                Configuracionfuente::where('configuracion_id', $configuration->id)->whereNotIn('fuente_id', $selected)->delete();
                foreach ($selected as $source) Configuracionfuente::firstOrCreate(array('fuente_id'=>$source, 'configuracion_id'=>$configuration->id));
            }
        });
        return redirect()->back()->with('flash_message', 'Configuración almacenada correctamente.');
    }
}
