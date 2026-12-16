<?php

namespace App\Nomina\Services;

class SoportesVacaciones
{
    public static function validacionesHabilitadas()
    {
        $valor = config('nomina.validar_soportes_vacaciones', '1');
        if ($valor === null || $valor === '') { return true; }
        return filter_var($valor, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== false;
    }

    public static function validar($inicio, $aviso, $compensados, $soporteCompensacion)
    {
        if (strlen((string)$soporteCompensacion) > 500) { throw new \InvalidArgumentException('El soporte de compensación no puede superar 500 caracteres.'); }
        if (!static::validacionesHabilitadas()) { return; }
        $fecha = \DateTimeImmutable::createFromFormat('!Y-m-d', (string)$aviso);
        if (!$fecha || $fecha->format('Y-m-d') !== $aviso || $fecha->modify('+15 days')->format('Y-m-d') > $inicio) {
            throw new \InvalidArgumentException('Registre la fecha de aviso de vacaciones con al menos 15 días de antelación.');
        }
        if ($compensados > 0 && trim((string)$soporteCompensacion) === '') {
            throw new \InvalidArgumentException('La compensación requiere referencia a la solicitud escrita del trabajador y al acuerdo.');
        }
    }

    public static function validarAnticipo($diasDisponibles, $diasReconocidos, $soporte)
    {
        if (strlen((string)$soporte) > 500) {
            throw new \InvalidArgumentException('El soporte de anticipo no puede superar 500 caracteres.');
        }
        if (static::validacionesHabilitadas() && $diasDisponibles < $diasReconocidos && trim((string)$soporte) === '') {
            throw new \RuntimeException('Registre el soporte del acuerdo de vacaciones anticipadas antes de liquidar días aún no causados.');
        }
    }

    public static function campos($campos, $libro = null)
    {
        foreach (['fecha_aviso'=>'Fecha de aviso (mínimo 15 días antes)',
            'soporte_compensacion'=>'Soporte de solicitud escrita y acuerdo de compensación',
            'soporte_anticipo'=>'Soporte del acuerdo de vacaciones anticipadas'] as $nombre=>$label) {
            $campos[] = ['id'=>0,'name'=>$nombre,'descripcion'=>$label,'tipo'=>$nombre === 'fecha_aviso' ? 'fecha' : 'bsText',
                'requerido'=>$nombre === 'fecha_aviso' && static::validacionesHabilitadas() ? 1 : 0,'editable'=>1,'unico'=>0,
                'value'=>$libro ? $libro->$nombre : '', 'opciones'=>[], 'atributos'=>['maxlength'=>500]];
        }
        return $campos;
    }
}
