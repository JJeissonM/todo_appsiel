<h3 style="width: 100%; text-align: center;">
    LISTADO DE ACUMULADOS
</h3>
@if(isset($grupo_empleado) && $grupo_empleado)
    <p style="width: 100%; text-align: center;">Grupo de empleados: {{ $grupo_empleado->descripcion }}</p>
@endif
@if( !is_null($agrupacion) )
	<h4 style="width: 100%; text-align: center;">
	    {{ $agrupacion->descripcion }}
	</h4>
@endif
@if( is_null($documento_nomina) )
	<p style="width: 100%; text-align: center;">
	    Desde: {{ $fecha_desde }} - Hasta: {{ $fecha_hasta }}
	</p>
@else
	<p style="width: 100%; text-align: center;">
	    Documento de nómina: {{ $documento_nomina->descripcion }}
	    <br>
	    Fecha: {{ $documento_nomina->fecha }}
	</p>
@endif
<hr>


<?php 
	$lbl_encabezado = '';
	if ( $detalla_empleados )
	{
		$lbl_encabezado = 'Empleado';
	}
?>

<div class="table-responsive">
    <table id="tbDatos" class="table table-striped">
        <thead>
            <tr>
                <th> {{ $lbl_encabezado }} </th>
                @if( $detalla_empleados )
                	<th> Grupo empleado </th>
                	<th> Cargo </th>
                @endif
                @foreach( $conceptos as $concepto )
                	<th> <i title="{{ $concepto->descripcion }}">{{$concepto->abreviatura}}</i> </th>
                @endforeach
                <th> Devengos </th>
                <th> Deducciones </th>
                <th> Neto </th>
            </tr>
        </thead>
        <tbody>
            <?php
                $j = 1;
                $totales_devengos = array_fill(0, count( $conceptos->toArray() ), 0);
                $totales_deducciones = array_fill(0, count( $conceptos->toArray() ), 0);
                $totales_cantidad_horas = array_fill(0, count( $conceptos->toArray() ), 0);

                $fila = '';
                $movimientos_por_empleado_concepto = $movimientos->keyBy(function ($movimiento) {
                    return $movimiento->core_tercero_id . '-' . $movimiento->nom_concepto_id;
                });

            	foreach( $empleados as $empleado )
            	{	                
	                $fila .= '<tr class="fila-'.$j.'">';

			        $k = 0;

	                $fila .= '<td> ' . $empleado->tercero->numero_identificacion . ' - ' . $empleado->tercero->descripcion . '</td>';
	                $fila .= '<td> ' . $empleado->grupo_empleado->descripcion . '</td>';
	                $fila .= '<td> ' . $empleado->cargo->descripcion . '</td>';

	                $total_fila_devengos = 0;
	                $total_fila_deducciones = 0;
	                $total_fila_cantidad_horas = 0;

                    foreach( $conceptos as $concepto )
                    {
                        $llave_movimiento = $empleado->core_tercero_id . '-' . $concepto->id;
                        $movimiento = $movimientos_por_empleado_concepto->get( $llave_movimiento );

                    		$devengo = is_null( $movimiento ) ? 0 : $movimiento->valor_devengo;
                    		$deduccion = is_null( $movimiento ) ? 0 : $movimiento->valor_deduccion;
                    		$cantidad_horas = is_null( $movimiento ) ? 0 : $movimiento->cantidad_horas;

	                	$fila .= '<td> ' . dibuja_contenido_celda( $devengo, $deduccion, $cantidad_horas, $valores_a_mostrar ) . ' </td>';

			                $totales_devengos[$k] += $devengo;
			                $totales_deducciones[$k] += $deduccion;
			                $totales_cantidad_horas[$k] += $cantidad_horas;

			                $total_fila_devengos += $devengo;
			                $total_fila_deducciones += $deduccion;
			                $total_fila_cantidad_horas += $cantidad_horas;

			                $k++;

	                }

	                $fila .= '<td> ' . dibuja_contenido_celda( $total_fila_devengos, 0, $total_fila_cantidad_horas, $valores_a_mostrar ) . '</td>';

	                $fila .= '<td> ' . dibuja_contenido_celda( 0, $total_fila_deducciones, $total_fila_cantidad_horas, $valores_a_mostrar ) . '</td>';

	                $fila .= '<td> ' . dibuja_contenido_celda( $total_fila_devengos, $total_fila_deducciones, $total_fila_cantidad_horas, $valores_a_mostrar ) . '</td>';
	                
	                $fila .= '</tr>';

	                $j++;
	                if ($j==3) {
	                    $j=1;
	                }
	            }
	        ?>

            @if( $detalla_empleados )
            	{!! $fila !!}
	        @endif
            
        </tbody>
        <tfoot>
			<tr style="background: #4a4a4a; color: white;">
				<td>
					Total x concepto
				</td>
				@if( $detalla_empleados )
	            	<td colspan="2">&nbsp;</td>
		        @endif
				<?php
					$total_devengo_concepto = 0;
					$total_deduccion_concepto = 0;
					$total_cantidad_horas_concepto = 0;
				?>
		        	@for ( $i=0; $i < count($totales_devengos) ; $i++)
		        		<td> 
		        			<?php echo dibuja_contenido_celda( $totales_devengos[$i], $totales_deducciones[$i], $totales_cantidad_horas[$i], $valores_a_mostrar ); ?>
		        		</td>

		        		<?php
		        			$total_devengo_concepto += $totales_devengos[$i];
							$total_deduccion_concepto += $totales_deducciones[$i];
							$total_cantidad_horas_concepto += $totales_cantidad_horas[$i];
		        		?>
		        	@endfor
        		<td>
        			<?php echo dibuja_contenido_celda( $total_devengo_concepto, 0, $total_cantidad_horas_concepto, $valores_a_mostrar ); ?>
        		</td>
        		<td>
        			<?php echo dibuja_contenido_celda( 0, $total_deduccion_concepto, $total_cantidad_horas_concepto, $valores_a_mostrar ); ?>
        		</td>
        		<td>
        			<?php echo dibuja_contenido_celda( $total_devengo_concepto, $total_deduccion_concepto, $total_cantidad_horas_concepto, $valores_a_mostrar ); ?>
        		</td>
        	</tr>        	
        </tfoot>
    </table>
</div>

<?php 
	function dibuja_contenido_celda( $devengo, $deduccion, $cantidad_horas, $valores_a_mostrar )
	{
		$valor = '';
		$cantidad = '';

		switch ( $valores_a_mostrar)
		{
			case 'solo_valores':
				$valor = number_format( $devengo - $deduccion, 0, ',', '.');
				break;
			
			case 'valores_y_cantidades':
				$valor = number_format( $devengo - $deduccion, 0, ',', '.');
				$cantidad = ' / ' . number_format( $cantidad_horas, 2, ',', '.');
				break;
			
			case 'solo_cantidades':
				$cantidad = number_format( $cantidad_horas, 2, ',', '.');
				break;
			
			default:
				# code...
				break;
		}
		
		return $valor . $cantidad;
	}

?>
