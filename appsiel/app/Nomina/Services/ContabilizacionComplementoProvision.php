<?php

namespace App\Nomina\Services;

use App\Core\TipoDocApp;
use App\Nomina\ComplementoProvision;
use App\Nomina\ConsolidadoPrestacionesSociales;
use App\Nomina\ContabilizacionProceso;
use App\Nomina\NomContrato;
use App\Contabilidad\ContabMovimiento;
use App\Contabilidad\ContabDocRegistro;
use App\CxP\CxpMovimiento;
use App\CxP\CxpAbono;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ContabilizacionComplementoProvision extends ContabilizacionProvisionNomina
{
    const PROCESO = 'provision_prestaciones_complemento';
    protected $contratoId;
    protected $ajuste;

    public function __construct($fecha, $tipo, $contrato)
    {
        parent::__construct($fecha, $tipo);
        ComplementosProvision::exigirTabla();
        $ids = ComplementosProvision::contratos([$contrato]);
        $this->contratoId = $ids[0];
    }

    protected function cargar()
    {
        $consulta = ComplementosProvision::consulta($this->contratoId, $this->fecha_final_promedios);
        $pendientes = (clone $consulta)->where('estado', 'Pendiente')->get();
        if ($pendientes->count() > 1) { throw new \RuntimeException('Hay complementos pendientes duplicados. Requieren revisión.'); }
        $this->ajuste = $pendientes->first();
        if (!$this->ajuste) {
            $this->ajuste = $consulta->where('estado', 'Contabilizado')->orderBy('id', 'desc')->first();
        }
        if (!$this->ajuste) { throw new \RuntimeException('Contrato #'.$this->contratoId.': genere primero el complemento de consolidados del mes.'); }
        return $this->ajuste;
    }

    public function documento_contabilizado()
    {
        $ajuste = $this->cargar();
        if ($ajuste->estado !== 'Contabilizado') { return null; }
        $proceso = ContabilizacionProceso::where('id', $ajuste->contabilizacion_proceso_id)
            ->where('core_empresa_id', PeriodoPrestaciones::empresa())->where('proceso_contabilizado', self::PROCESO)->first();
        if (!$proceso) { throw new \RuntimeException('El complemento tiene una contabilización inconsistente.'); }
        $header = $this->get_document_header($proceso->core_tipo_transaccion_id, $proceso->core_tipo_doc_app_id, $proceso->consecutivo);
        if (!$header) { throw new \RuntimeException('No existe el comprobante del complemento.'); }
        $this->validar_documento_existente($header);
        return $header;
    }

    protected function validar_origen()
    {
        ComplementosProvision::contratos([$this->contratoId]);
        $actual = ComplementosProvision::normalizar(ComplementosProvision::oficiales($this->contratoId, $this->fecha_final_promedios));
        if ($actual != ComplementosProvision::normalizar(json_decode($this->ajuste->datos_anteriores, true))) {
            throw new \RuntimeException('El consolidado cambió después de preparar el complemento. Revise antes de contabilizar.');
        }
        $nuevos = json_decode($this->ajuste->datos_nuevos, true);
        ComplementosProvision::validarCuatro($nuevos);
        $finAnterior = PeriodoPrestaciones::limites($this->fecha_final_promedios)[0];
        if (ComplementoProvision::where('core_empresa_id', PeriodoPrestaciones::empresa())
            ->where('nom_contrato_id', $this->contratoId)->where('fecha_fin_mes', '<', $finAnterior)->where('estado', 'Pendiente')->exists()
            || ConsolidadoPrestacionesSociales::where('nom_contrato_id', $this->contratoId)
                ->where('fecha_fin_mes', '<', $finAnterior)->where('estado', 'Activo')->exists()) {
            throw new \RuntimeException('Contrato #'.$this->contratoId.': contabilice primero sus provisiones o complementos anteriores.');
        }
        // El saldo anterior usado por el cálculo debe coincidir con el saldo ya oficializado.
        $anteriores = ComplementosProvision::normalizar(ComplementosProvision::oficiales($this->contratoId,
            PeriodoPrestaciones::anterior($this->fecha_final_promedios)[1]));
        foreach ($nuevos as $tipo=>$fila) {
            if ((int)$fila['nom_contrato_id'] !== $this->contratoId || $fila['fecha_fin_mes'] !== $this->fecha_final_promedios
                || $fila['estado'] !== 'Contabilizado') {
                throw new \RuntimeException('El complemento contiene datos de otro contrato, período o estado.');
            }
            $saldo = isset($anteriores[$tipo]) ? $anteriores[$tipo]['valor_acumulado'] : 0;
            if (abs($saldo - $fila['valor_acumulado_mes_anterior']) > 0.001) {
                throw new \RuntimeException('El saldo anterior cambió. Genere nuevamente los complementos del contrato #'.$this->contratoId.'.');
            }
        }
        $calculadas = (new \App\Http\Controllers\Nomina\ConsolidadoPrestacionesController)
            ->calcular_complemento($this->fecha_final_promedios, $this->contratoId);
        foreach ($calculadas as $calculada) {
            if ($calculada->estado !== 'Activo') { throw new \RuntimeException((string)$calculada->estado); }
        }
        $vigentes = ComplementosProvision::normalizar($calculadas);
        foreach ($vigentes as &$fila) { $fila['estado'] = 'Contabilizado'; }
        unset($fila);
        if ($vigentes != $nuevos) {
            throw new \RuntimeException('La nómina o los parámetros cambiaron después del cálculo. Genere nuevamente el complemento antes de contabilizar.');
        }
    }

    protected function registros_para_contabilizar()
    {
        $this->cargar();
        if ($this->ajuste->estado !== 'Pendiente') { throw new \RuntimeException('El complemento ya está contabilizado.'); }
        $this->validar_origen();
        $anteriores = json_decode($this->ajuste->datos_anteriores, true);
        $nuevos = json_decode($this->ajuste->datos_nuevos, true);
        $contrato = NomContrato::with('tercero')->findOrFail($this->contratoId);
        $filas = collect([]);
        foreach ($nuevos as $tipo=>$datos) {
            $base = isset($anteriores[$tipo]) && $anteriores[$tipo]['estado'] === 'Contabilizado'
                ? $anteriores[$tipo]['valor_consolidado_mes'] : 0;
            $diferencia = round($datos['valor_consolidado_mes'] - $base, 0);
            if ($diferencia < 0) { $this->validar_cxp_reversion($tipo, $contrato->core_tercero_id); }
            $fila = new ConsolidadoPrestacionesSociales($datos);
            $fila->valor_consolidado_mes = $diferencia;
            $fila->setRelation('contrato', $contrato);
            $filas->push($fila);
        }
        return $filas;
    }

    protected function validar_cxp_reversion($tipo, $tercero)
    {
        $pendiente = CxpMovimiento::join('nom_contabilizaciones_procesos as origen', function ($join) {
            $join->on('origen.core_empresa_id', '=', 'cxp_movimientos.core_empresa_id')
                ->on('origen.core_tipo_transaccion_id', '=', 'cxp_movimientos.core_tipo_transaccion_id')
                ->on('origen.core_tipo_doc_app_id', '=', 'cxp_movimientos.core_tipo_doc_app_id')
                ->on('origen.consecutivo', '=', 'cxp_movimientos.consecutivo');
        })->where('origen.core_empresa_id', PeriodoPrestaciones::empresa())
            ->whereIn('origen.proceso_contabilizado', ['provision_prestaciones_sociales', self::PROCESO])
            ->where('origen.fecha', '<=', PeriodoPrestaciones::limites($this->fecha_final_promedios)[1])
            ->where('cxp_movimientos.core_tercero_id', $tercero)->where('cxp_movimientos.detalle', $tipo)
            ->where('cxp_movimientos.saldo_pendiente', '>', 0)->exists();
        if ($pendiente) {
            throw new \RuntimeException('La disminución de '.$tipo.' tiene CxP pendientes. Concilie ese auxiliar antes de contabilizar la diferencia.');
        }
    }

    protected function permite_reversion($fila) { return true; }

    protected function nombre_proceso() { return self::PROCESO; }

    protected function consolidados_del_mes($fecha)
    {
        return parent::consolidados_del_mes($fecha)->where('nom_contrato_id', $this->contratoId);
    }

    protected function validar_movimiento()
    {
        if ($this->movimiento_contabilizar && !$this->movimiento_contabilizar->count()) {
            // Ajuste de pagos, días o acumulados sin diferencia en gasto mensual.
            $this->valor_debito_total = $this->valor_credito_total = 0;
            return;
        }
        parent::validar_movimiento();
    }

    protected function crear_encabezado_documento_contable($numero)
    {
        $header = parent::crear_encabezado_documento_contable($numero);
        $header->documento_soporte = 'PROV-NOM-COMP-'.$this->ajuste->id;
        $header->descripcion = 'Complemento de provisiones '.$this->fecha_final_promedios.'; contrato '.$this->contratoId.'; '.$this->ajuste->motivo;
        // No exceder la longitud habitual del campo descripción del comprobante.
        $header->descripcion = mb_substr($header->descripcion, 0, 250);
        $header->save();
        ContabilizacionProceso::where('core_empresa_id', PeriodoPrestaciones::empresa())
            ->where('core_tipo_transaccion_id', $header->core_tipo_transaccion_id)
            ->where('core_tipo_doc_app_id', $header->core_tipo_doc_app_id)->where('consecutivo', $numero)
            ->update(['descripcion'=>$header->descripcion]);
        return $header;
    }

    public function contabilizar()
    {
        return PeriodoPrestaciones::ejecutar(function () {
            $existente = $this->documento_contabilizado();
            if ($existente) { return $existente; }
            $this->get_lineas_html_movimiento_contable();
            $this->validar_movimiento();
            $tipo = TipoDocApp::find($this->core_tipo_doc_app_id);
            if (!$tipo || $tipo->estado !== 'Activo') { throw new \RuntimeException('Tipo de documento contable inexistente o inactivo.'); }
            $numero = TipoDocApp::reservar_consecutivo(PeriodoPrestaciones::empresa(), $this->core_tipo_doc_app_id);
            $header = $this->crear_encabezado_documento_contable($numero);
            $this->encabezado_doc = $header;
            $this->almacenar_movimiento_contable($numero);
            foreach (json_decode($this->ajuste->datos_nuevos, true) as $tipo=>$datos) {
                $filas = $this->consolidados_del_mes($this->fecha_final_promedios)->where('tipo_prestacion', $tipo)->get();
                if ($filas->count() > 1) { throw new \RuntimeException('Consolidados duplicados al aplicar el complemento.'); }
                $fila = $filas->first() ?: new ConsolidadoPrestacionesSociales;
                $fila->fill($datos)->save();
            }
            $proceso = ContabilizacionProceso::where('core_empresa_id', PeriodoPrestaciones::empresa())
                ->where('core_tipo_transaccion_id', $header->core_tipo_transaccion_id)->where('core_tipo_doc_app_id', $header->core_tipo_doc_app_id)
                ->where('consecutivo', $numero)->firstOrFail();
            $this->ajuste->fill(['estado'=>'Contabilizado','contabilizacion_proceso_id'=>$proceso->id,'modificado_por'=>Auth::user()->email])->save();
            $this->validar_documento_existente($header);
            return $header;
        });
    }

    public static function retirar_complemento($proceso)
    {
        return PeriodoPrestaciones::ejecutar(function () use ($proceso) {
            $ajuste = ComplementoProvision::where('core_empresa_id', PeriodoPrestaciones::empresa())
                ->where('contabilizacion_proceso_id', $proceso->id)->where('estado', 'Contabilizado')->firstOrFail();
            $servicio = new static($proceso->fecha, $proceso->core_tipo_doc_app_id, $ajuste->nom_contrato_id);
            $header = $servicio->documento_contabilizado();
            if (!$header || $header->consecutivo != $proceso->consecutivo || $header->core_tipo_doc_app_id != $proceso->core_tipo_doc_app_id) {
                throw new \RuntimeException('Retire primero el último complemento del contrato y mes.');
            }
            if (ComplementoProvision::where('core_empresa_id', PeriodoPrestaciones::empresa())
                ->where('nom_contrato_id', $ajuste->nom_contrato_id)->where('id', '>', $ajuste->id)
                ->whereIn('estado', ['Pendiente','Contabilizado'])->exists()
                || ConsolidadoPrestacionesSociales::where('nom_contrato_id', $ajuste->nom_contrato_id)
                    ->where('fecha_fin_mes', '>', PeriodoPrestaciones::limites($proceso->fecha)[1])->exists()) {
                throw new \RuntimeException('Retire primero los consolidados y complementos posteriores de este contrato.');
            }
            $actuales = ComplementosProvision::oficiales($ajuste->nom_contrato_id, $proceso->fecha);
            if (ComplementosProvision::normalizar($actuales) != json_decode($ajuste->datos_nuevos, true)) {
                throw new \RuntimeException('Los saldos oficiales cambiaron después del complemento. No se retirará automáticamente.');
            }
            $key = ['core_empresa_id'=>PeriodoPrestaciones::empresa(),'core_tipo_transaccion_id'=>$proceso->core_tipo_transaccion_id,
                'core_tipo_doc_app_id'=>$proceso->core_tipo_doc_app_id,'consecutivo'=>$proceso->consecutivo];
            if (CxpMovimiento::where($key)->where('valor_pagado', '<>', 0)->exists()
                || CxpAbono::where('core_empresa_id', PeriodoPrestaciones::empresa())
                    ->where('doc_cxp_transacc_id', $proceso->core_tipo_transaccion_id)->where('doc_cxp_tipo_doc_id', $proceso->core_tipo_doc_app_id)
                    ->where('doc_cxp_consecutivo', $proceso->consecutivo)->exists()) {
                throw new \RuntimeException('El complemento tiene abonos de CxP; concilie antes de retirarlo.');
            }
            CxpMovimiento::where($key)->delete();
            ContabMovimiento::where($key)->delete();
            ContabDocRegistro::where('contab_doc_encabezado_id', $header->id)->update(['estado'=>'Anulado']);
            $header->estado = 'Anulado'; $header->modificado_por = Auth::user()->email; $header->save();
            $anteriores = json_decode($ajuste->datos_anteriores, true);
            foreach ($actuales as $fila) {
                if (isset($anteriores[$fila->tipo_prestacion])) { $fila->fill($anteriores[$fila->tipo_prestacion])->save(); }
                else { $fila->delete(); }
            }
            $ajuste->fill(['estado'=>'Anulado','modificado_por'=>Auth::user()->email])->save();
            $proceso->estado = 'Anulado'; $proceso->modificado_por = Auth::user()->email; $proceso->save();
            return 'ok';
        });
    }

    public function validar_documento_existente($header)
    {
        $this->cargar();
        $key = ['core_empresa_id'=>PeriodoPrestaciones::empresa(),'core_tipo_transaccion_id'=>$header->core_tipo_transaccion_id,
            'core_tipo_doc_app_id'=>$header->core_tipo_doc_app_id,'consecutivo'=>$header->consecutivo];
        $mov = ContabMovimiento::where($key);
        $reg = ContabDocRegistro::where('contab_doc_encabezado_id', $header->id)->where('estado', 'Activo');
        $cxp = CxpMovimiento::where($key);
        $creditos = (clone $mov)->where('tipo_transaccion', 'crear_cxp');
        $esperado = 0; $cantidad = 0;
        $anteriores = json_decode($this->ajuste->datos_anteriores, true);
        foreach (json_decode($this->ajuste->datos_nuevos, true) as $tipo=>$fila) {
            $base = isset($anteriores[$tipo]) && $anteriores[$tipo]['estado'] === 'Contabilizado' ? $anteriores[$tipo]['valor_consolidado_mes'] : 0;
            $diferencia = abs(round($fila['valor_consolidado_mes'] - $base, 0));
            $esperado += $diferencia;
            if ($diferencia > 0) { $cantidad += 2; }
        }
        $oficiales = ComplementosProvision::normalizar(ComplementosProvision::oficiales($this->contratoId, $this->fecha_final_promedios));
        $db = (float)(clone $mov)->sum('valor_debito');
        $cr = (float)(clone $mov)->sum('valor_credito');
        if ($header->estado !== 'Activo' || $header->documento_soporte !== 'PROV-NOM-COMP-'.$this->ajuste->id
            || $this->ajuste->estado !== 'Contabilizado'
            || $oficiales != json_decode($this->ajuste->datos_nuevos, true)
            || abs($esperado - $header->valor_total) > 0.001 || (clone $mov)->count() !== $cantidad
            || abs($db + $cr) > 0.001 || abs($db - $header->valor_total) > 0.001
            || (clone $reg)->count() !== (clone $mov)->count()
            || abs((clone $reg)->sum('valor_debito') - $db) > 0.001 || abs((clone $reg)->sum('valor_credito') + $cr) > 0.001
            || (clone $cxp)->count() !== (clone $creditos)->count()
            || abs((clone $cxp)->sum('valor_documento') + (clone $creditos)->sum('valor_credito')) > 0.001) {
            throw new \RuntimeException('El comprobante del complemento no coincide con sus movimientos o auxiliares. Requiere revisión.');
        }
    }
}
