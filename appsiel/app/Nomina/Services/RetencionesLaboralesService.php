<?php

namespace App\Nomina\Services;

use App\Contabilidad\ContabCuenta;
use App\Contabilidad\RegistroRetencion;
use App\Contabilidad\Retencion;
use App\Contabilidad\Services\Retenciones\ConceptosDeclaracion;
use App\Nomina\NomDocRegistro;
use Illuminate\Support\Facades\DB;

/** Se utiliza dentro de la transacción y el bloqueo del documento de nómina. */
class RetencionesLaboralesService
{
    public function registros($documento)
    {
        return RegistroRetencion::where('core_empresa_id', $documento->core_empresa_id)
            ->where('core_tipo_transaccion_id', $documento->core_tipo_transaccion_id)
            ->where('core_tipo_doc_app_id', $documento->core_tipo_doc_app_id)
            ->where('consecutivo', $documento->consecutivo)->where('tipo', 'practicada');
    }

    public function registrar($documento, $lineaId, $cuentaId, $valor, $usuario)
    {
        $linea = NomDocRegistro::with(['concepto.cpto_dian', 'tercero'])->where('id', $lineaId)
            ->where('nom_doc_encabezado_id', $documento->id)
            ->where('core_empresa_id', $documento->core_empresa_id)->lockForUpdate()->first();
        if (!$linea || !$linea->concepto || !$linea->concepto->cpto_dian
            || $linea->concepto->cpto_dian->codigo !== 'RETENCION_FUENTE'
            || $linea->concepto->naturaleza !== 'deduccion' || !$linea->tercero
            || (int)$linea->tercero->core_empresa_id !== (int)$documento->core_empresa_id
            || (float)$valor <= 0 || abs((float)$linea->valor_deduccion - (float)$valor) > 0.005) {
            throw new \RuntimeException('No se pudo validar el origen de la retención laboral.');
        }

        // Serializar la creación del catálogo por cuenta, también entre documentos distintos.
        $cuenta = ContabCuenta::where('id', $cuentaId)->where('core_empresa_id', $documento->core_empresa_id)
            ->lockForUpdate()->first();
        if (!$cuenta) { throw new \RuntimeException('La cuenta de retención laboral no pertenece a la empresa.'); }
        $categoria = DB::table('contab_categorias_retenciones')->where('nombre_corto', 'RTEFTE')->first();
        if (!$categoria) { throw new \RuntimeException('Configure la categoría RTEFTE de retenciones en la fuente.'); }
        $retenciones = Retencion::where('nombre_corto', 'NOM_RETEFTE')->where('cta_compras_id', $cuentaId)
            ->where('estado', 'Activo')->get();
        if (count($retenciones) > 1) { throw new \RuntimeException('Hay más de una retención laboral configurada para la cuenta.'); }
        $retencion = $retenciones->first();
        if (!$retencion) {
            $retencion = Retencion::create([
                'categoria_retenciones_id'=>$categoria->id, 'descripcion'=>'Retenciones laborales',
                'nombre_corto'=>'NOM_RETEFTE', 'tasa_retencion'=>0,
                'cta_compras_id'=>$cuentaId, 'cta_compras_devol_id'=>$cuentaId,
                'cta_ventas_id'=>0, 'cta_ventas_devol_id'=>0, 'estado'=>'Activo',
            ]);
        }
        if (!$retencion->exists || (int)$retencion->categoria_retenciones_id !== (int)$categoria->id) {
            throw new \RuntimeException('No se pudo validar el catálogo de retenciones laborales.');
        }
        // La nómina conserva el descuento, pero no una base depurada ni tarifa histórica.
        // Cero es el soporte numérico obligatorio; el reporte lo presenta como pendiente.
        $detalle = json_encode(['origen'=>'nomina', 'nom_doc_registro_id'=>(int)$linea->id,
            'nom_concepto_id'=>(int)$linea->nom_concepto_id, 'base_pendiente'=>true, 'tarifa_pendiente'=>true]);
        $registro = RegistroRetencion::create([
            'tipo'=>'practicada', 'numero_certificado'=>'', 'fecha_certificado'=>$documento->fecha,
            'fecha_recepcion_certificado'=>$documento->fecha, 'numero_doc_identidad_agente_retencion'=>'',
            'razon_social_agente_retencion'=>'', 'contab_retencion_id'=>$retencion->id,
            'compras_doc_registro_id'=>0, 'valor_base_retencion'=>0, 'tasa_retencion'=>0,
            'valor'=>$valor, 'detalle'=>$detalle, 'core_empresa_id'=>$documento->core_empresa_id,
            'core_tipo_transaccion_id'=>$documento->core_tipo_transaccion_id,
            'core_tipo_doc_app_id'=>$documento->core_tipo_doc_app_id, 'consecutivo'=>$documento->consecutivo,
            'core_tercero_id'=>$linea->core_tercero_id, 'fecha'=>$documento->fecha,
            'tipo_persona_retenida'=>ConceptosDeclaracion::persona($linea->tercero->tipo),
            'documento_tabla'=>'nom_doc_encabezados', 'documento_id'=>$documento->id,
            'estado'=>'Activo', 'creado_por'=>$usuario, 'modificado_por'=>'',
        ]);
        if (!$registro->exists) { throw new \RuntimeException('No se guardó el registro de retención laboral.'); }
        return $registro;
    }
}
