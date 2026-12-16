<?php

namespace App\Nomina\Services;

use App\Http\Controllers\Nomina\ConsolidadoPrestacionesController;
use App\Nomina\ComplementoProvision;
use App\Nomina\ConsolidadoPrestacionesSociales;
use App\Nomina\NomContrato;
use App\Nomina\NomDocRegistro;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

/** Cálculo separado: el saldo oficial solo cambia al contabilizar el complemento. */
class ComplementosProvision
{
    public static function exigirTabla()
    {
        if (!Schema::hasTable('nom_provisiones_complementos')) {
            throw new \RuntimeException('Aplique la migración de complementos de provisiones antes de usar este proceso.');
        }
    }

    public static function contratos($ids)
    {
        if (!is_array($ids) || !$ids) { throw new \InvalidArgumentException('Seleccione al menos un contrato para el complemento.'); }
        foreach ($ids as $id) {
            if (!is_scalar($id) || !ctype_digit((string)$id) || (int)$id < 1) {
                throw new \InvalidArgumentException('La selección de contratos no es válida.');
            }
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);
        $contratos = NomContrato::with('tercero')->whereIn('id', $ids)->get();
        if ($contratos->count() !== count($ids)) { throw new \InvalidArgumentException('Algún contrato seleccionado no existe.'); }
        foreach ($contratos as $contrato) {
            if (!$contrato->tercero || (int)$contrato->tercero->core_empresa_id !== PeriodoPrestaciones::empresa()) {
                throw new \InvalidArgumentException('La selección contiene contratos de otra empresa.');
            }
            if ($contrato->clase_contrato === 'labor_contratada') {
                throw new \InvalidArgumentException('Contrato #'.$contrato->id.': Labor contratada no causa prestaciones.');
            }
        }
        return $ids;
    }

    public static function consulta($contrato, $fecha)
    {
        return ComplementoProvision::where('core_empresa_id', PeriodoPrestaciones::empresa())
            ->where('nom_contrato_id', $contrato)->whereBetween('fecha_fin_mes', PeriodoPrestaciones::limites($fecha));
    }

    public static function oficiales($contrato, $fecha)
    {
        return ConsolidadoPrestacionesSociales::where('nom_contrato_id', $contrato)
            ->whereBetween('fecha_fin_mes', PeriodoPrestaciones::limites($fecha))->get();
    }

    public static function normalizar($filas)
    {
        $resultado = [];
        foreach ($filas as $fila) {
            $datos = [];
            foreach ((new ConsolidadoPrestacionesSociales)->getFillable() as $campo) {
                $valor = is_array($fila) ? (isset($fila[$campo]) ? $fila[$campo] : null) : $fila->$campo;
                if (strpos($campo, 'valor_') === 0) { $valor = round((float)$valor, 0); }
                if (strpos($campo, 'dias_') === 0) { $valor = round((float)$valor, 6); }
                $datos[$campo] = $valor;
            }
            $resultado[$datos['tipo_prestacion']] = $datos;
        }
        ksort($resultado);
        return $resultado;
    }

    public static function validarCuatro(array $filas)
    {
        if (array_keys($filas) !== ['cesantias','intereses_cesantias','prima_legal','vacaciones']) {
            throw new \RuntimeException('El complemento requiere exactamente las cuatro prestaciones del contrato.');
        }
    }

    public static function generar($fecha, array $ids, $guardar, $motivo)
    {
        static::exigirTabla();
        $fecha = PeriodoPrestaciones::cierre($fecha);
        $ids = static::contratos($ids);
        if ($guardar && (!is_string($motivo) || trim($motivo) === '' || strlen($motivo) > 500)) {
            throw new \InvalidArgumentException('Describa el motivo del complemento (máximo 500 caracteres).');
        }
        return PeriodoPrestaciones::ejecutar(function () use ($fecha, $ids, $guardar, $motivo) {
            $ids = static::contratos($ids);
            $resultado = [];
            foreach ($ids as $id) {
                $ultima = static::oficiales($id, $fecha)->max('fecha_fin_mes');
                $posterior = ConsolidadoPrestacionesSociales::where('nom_contrato_id', $id)->where('fecha_fin_mes', '>', $fecha)->max('fecha_fin_mes');
                $pendiente = ComplementoProvision::where('core_empresa_id', PeriodoPrestaciones::empresa())
                    ->where('nom_contrato_id', $id)->where('estado', 'Pendiente')->max('fecha_fin_mes');
                $hasta = max($fecha, (string)$ultima, (string)$posterior, (string)$pendiente);
                $cursor = new \DateTime(PeriodoPrestaciones::limites($fecha)[0]);
                $anteriores = null;
                while ($cursor->format('Y-m-01') <= substr($hasta, 0, 7).'-01') {
                    $mes = PeriodoPrestaciones::cierre($cursor->format('Y-m-t'));
                    $limites = PeriodoPrestaciones::limites($mes);
                    if ($anteriores === null) {
                        $prev = PeriodoPrestaciones::anterior($mes);
                        $ajustePrevio = static::consulta($id, $prev[1])->where('estado', 'Pendiente')->first();
                        $anteriores = $ajustePrevio ? json_decode($ajustePrevio->datos_nuevos, true) : null;
                    }
                    $tieneNomina = NomDocRegistro::where('nom_contrato_id', $id)->where('core_empresa_id', PeriodoPrestaciones::empresa())
                        ->whereBetween('fecha', $limites)->exists();
                    if (!$tieneNomina && !$anteriores && !static::oficiales($id, PeriodoPrestaciones::anterior($mes)[1])->count()) {
                        throw new \RuntimeException('Contrato #'.$id.': no hay nómina ni saldo anterior para '.$mes.'.');
                    }
                    $oficiales = static::oficiales($id, $mes);
                    foreach ($oficiales as $oficial) {
                        if (!in_array($oficial->estado, ['Activo','Contabilizado'], true)) {
                            throw new \RuntimeException('El contrato #'.$id.' tiene saldos protegidos en '.$mes.'.');
                        }
                    }
                    if ($oficiales->count() && $oficiales->count() !== 4) {
                        throw new \RuntimeException('Contrato #'.$id.': el consolidado existente está incompleto o duplicado. Concilie antes de ajustar.');
                    }
                    $calculadas = (new ConsolidadoPrestacionesController)->calcular_complemento($mes, $id, $anteriores);
                    foreach ($calculadas as $calculada) {
                        if ($calculada->estado !== 'Activo') { throw new \RuntimeException((string)$calculada->estado); }
                    }
                    $nuevos = static::normalizar($calculadas);
                    static::validarCuatro($nuevos);
                    foreach ($nuevos as &$nuevo) { $nuevo['estado'] = 'Contabilizado'; }
                    unset($nuevo);
                    $originales = static::normalizar($oficiales);
                    $ajuste = static::consulta($id, $mes)->where('estado', 'Pendiente')->first();
                    if ($ajuste && static::normalizar(json_decode($ajuste->datos_anteriores, true)) != $originales) {
                        throw new \RuntimeException('El consolidado cambió después de preparar el complemento. Revise el contrato #'.$id.'.');
                    }
                    if ($nuevos != $originales || $ajuste) {
                        if ($guardar) {
                            if (!$ajuste) {
                                $ajuste = new ComplementoProvision(['core_empresa_id'=>PeriodoPrestaciones::empresa(),
                                    'nom_contrato_id'=>$id,'fecha_fin_mes'=>$mes,'estado'=>'Pendiente',
                                    'datos_anteriores'=>json_encode($originales),'creado_por'=>Auth::user()->email]);
                            }
                            $ajuste->fill(['datos_nuevos'=>json_encode($nuevos),'motivo'=>trim($motivo),'modificado_por'=>Auth::user()->email]);
                            if ($ajuste->isDirty()) { $ajuste->save(); }
                        }
                        foreach ($calculadas as $fila) {
                            $fila->estado = 'Complemento pendiente';
                            $fila->observacion .= ' Se contabilizará únicamente la diferencia. El saldo oficial se conserva hasta contabilizar.';
                        }
                    } else {
                        foreach ($calculadas as $fila) { $fila->estado = 'Sin cambios'; }
                    }
                    $resultado = array_merge($resultado, $calculadas);
                    $anteriores = $nuevos;
                    $cursor->modify('+1 month');
                }
            }
            return $resultado;
        });
    }
}
