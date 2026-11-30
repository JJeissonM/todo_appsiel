@extends('layouts.principal')

<?php use App\Http\Controllers\Core\ConfiguracionController; ?>

@section('content')
	{{ Form::bsMigaPan($miga_pan) }}
	<hr>

	@include('layouts.mensajes')
	<div class="row">
		<div class="col-md-10 col-md-offset-1">
			<?php 
					echo Lava::render('PieChart', 'torta_matriculas', 'torta_matriculas');
					echo Lava::render('PieChart', 'torta_pensiones', 'torta_pensiones');
				?>
			<h2><b>Estado de cuentas pendientes por mes</b></h2>

			<div class="row">
				<div class="col-md-6">
					<br><br>

					<div class="row" style="padding:5px;">
						{{ Form::bsSelect('periodo_lectivo_id', $periodo_lectivo_id, 'Año lectivo', $periodos_lectivos, []) }}
			        </div>

					<div class="row" style="padding:5px;">
						{{ Form::bsSelect('curso_id', $curso_id, 'Curso', $cursos, []) }}
			        </div>

					<div class="row" style="padding:5px; text-align: center;">
						<a href="#" class="btn btn-info btn-bg" id="btn_actualizar">Actualizar</a>
			        </div>
				</div>
			</div>

			<div class="row" style="margin-top: 15px; margin-bottom: 15px;">
				<div class="col-md-4">
					<div class="well text-center"><b>Total matrículas</b><br><span style="font-size:20px;">${{ number_format($total_matriculas, 0, ',', '.') }}</span></div>
				</div>
				<div class="col-md-4">
					<div class="well text-center"><b>Total pensiones</b><br><span style="font-size:20px;">${{ number_format($total_pensiones, 0, ',', '.') }}</span></div>
				</div>
				<div class="col-md-4">
					<div class="well text-center"><b>Total general</b><br><span style="font-size:20px;">${{ number_format($total_general, 0, ',', '.') }}</span></div>
				</div>
			</div>

			<div class="row">
				<div class="col-md-6">
					<h3>Matrículas</h3>
					<div id="torta_matriculas"></div>
					
					<div class="table-responsive">
						<h2>Cartera de Matrículas</h2>
						<table class="table table-bordered table-striped">
							{{ Form::bsTableHeader(['Mes','Valor','Acción']) }}
							<tbody>
								
									<?php foreach ($cartera_matriculas as $num_mes => $valor) {
										$query = http_build_query([
											'id' => Input::get('id'),
											'id_modelo' => Input::get('id_modelo', 0),
											'curso_id' => $curso_id,
											'periodo_lectivo_id' => $periodo_lectivo_id
										]);
							            $url = 'tesoreria/imprimir_cartera/'.config('matriculas.inv_producto_id_default_matricula').'/mes/'.$num_mes.'?'.$query;
							            echo "<tr>
							            <td>".ConfiguracionController::nombre_mes($num_mes)."</td>
							             <td class='text-right'>$".number_format($valor, 0, ',', '.')."</td>";
							             if($valor > 0){
							             	echo "<td><a class='btn btn-info btn-xs btn-detail' href='".url($url)."'><i class='fa fa-btn fa-print'></i>&nbsp;Imprimir cartera</a></td></tr>";
							             }else{
							             	echo "<td>&nbsp;</td></tr>";
							             }
							        } ?>
							</tbody>
							<tfoot>
								<tr><th>Total</th><th class="text-right">${{ number_format($total_matriculas, 0, ',', '.') }}</th><th>&nbsp;</th></tr>
							</tfoot>
						</table>
					</div>
				</div>

				<div class="col-md-6">
					<h3>Pensiones</h3>
					<div id="torta_pensiones"></div>
					
					<div class="table-responsive">
						<h2>Cartera de Pensiones</h2>
						<table class="table table-bordered table-striped">
							{{ Form::bsTableHeader(['Mes','Valor','Acción']) }}
							<tbody>
								
									<?php foreach ($cartera_pensiones as $num_mes => $valor) {
										$query = http_build_query([
											'id' => Input::get('id'),
											'id_modelo' => Input::get('id_modelo', 0),
											'curso_id' => $curso_id,
											'periodo_lectivo_id' => $periodo_lectivo_id
										]);
							            $url = 'tesoreria/imprimir_cartera/'.config('matriculas.inv_producto_id_default_pension').'/mes/'.$num_mes.'?'.$query;
							            echo "<tr>
							            <td>".ConfiguracionController::nombre_mes($num_mes)."</td>
							             <td class='text-right'>$".number_format($valor, 0, ',', '.')."</td>";
							             if($valor > 0){
							             	echo "<td><a class='btn btn-info btn-xs btn-detail' href='".url($url)."'><i class='fa fa-btn fa-print'></i>&nbsp;Imprimir cartera</a></td></tr>";
							             }else{
							             	echo "<td>&nbsp;</td></tr>";
							             }
							        } ?>
							</tbody>
							<tfoot>
								<tr><th>Total</th><th class="text-right">${{ number_format($total_pensiones, 0, ',', '.') }}</th><th>&nbsp;</th></tr>
							</tfoot>
						</table>
					</div>
				</div>
			</div>
		</div>
	</div>
@endsection

@section('scripts')
	<script type="text/javascript">
		$(document).ready(function(){

			var id = getParameterByName('id');

			function actualizar_url_filtros()
			{
				var url = '<?php echo url('/tesoreria/cartera_vencida_estudiantes'); ?>';
				var idModelo = getParameterByName('id_modelo');
				$('#btn_actualizar').attr('href', url + '?id=' + encodeURIComponent(id)
					+ '&id_modelo=' + encodeURIComponent(idModelo)
					+ '&periodo_lectivo_id=' + encodeURIComponent($('#periodo_lectivo_id').val())
					+ '&curso_id=' + encodeURIComponent($('#curso_id').val()));
			}

			$('#periodo_lectivo_id, #curso_id').on('change', actualizar_url_filtros);
			actualizar_url_filtros();

			function getParameterByName(name) {
			    name = name.replace(/[\[]/, "\\[").replace(/[\]]/, "\\]");
			    var regex = new RegExp("[\\?&]" + name + "=([^&#]*)"),
			    results = regex.exec(location.search);
			    return results === null ? "" : decodeURIComponent(results[1].replace(/\+/g, " "));
			}

		});

	</script>
@endsection

