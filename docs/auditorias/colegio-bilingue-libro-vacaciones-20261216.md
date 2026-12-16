# Auditoría del libro de vacaciones — 16 de diciembre de 2026

El flujo revisado **necesita correcciones de integridad y controles laborales antes de considerarse confiable de extremo a extremo**. La existencia del libro y los últimos ajustes no permiten afirmar cumplimiento integral de la normativa colombiana.

Se revisó el código local, incluidos los ajustes recientes de período previsto, y se consultó `u883985631_colegiobilingu` en transacciones de solo lectura finalizadas con ROLLBACK. No se confirmó que el servidor tenga la misma versión del checkout. No se modificaron datos de producción ni lógica de negocio durante esta auditoría. Los cambios locales anteriores se conservaron.

## Estado comprobado en producción

- 29 registros en `nom_libro_vacaciones`: 3 vinculados a documentos y 26 sin documento con referencia de período causado previsto. Estas referencias futuras no se deben tratar como pagos realizados.
- No se encontraron duplicados de `novedad_tnl_id` positivo, contratos inexistentes, novedades inexistentes, documentos positivos inexistentes ni días negativos en el libro al momento de la consulta.
- **`nom_dias_festivos` está completamente vacía**. Los grupos 1 y 2 tienen sábado no hábil y 15 días de vacaciones parametrizados.
- Hay **622 líneas con devengo positivo superior a un peso del concepto 28, VACACIONES, sin registro del libro para ese mismo contrato y documento**, entre 2021 y 2026. No se contaron documentos anulados. La consulta identifica falta de correspondencia en el libro digital; no prueba ausencia de un libro físico u otros soportes. No equivale a 622 personas o períodos diferentes.

| Año | Líneas sin correspondencia | Contratos en ese año | Documentos en ese año |
| --- | ---: | ---: | ---: |
| 2021 | 95 | 93 | 13 |
| 2022 | 114 | 109 | 13 |
| 2023 | 108 | 104 | 10 |
| 2024 | 111 | 105 | 11 |
| 2025 | 108 | 106 | 13 |
| 2026 | 86 | 83 | 7 |

Los contratos y documentos por año no se deben sumar como si fueran identificadores distintos en todo el intervalo.

## Transacciones que afectan el libro

| Flujo | Operación actual | Evaluación |
| --- | --- | --- |
| Referencia de próximos períodos | Columnas `periodo_causado_previsto_*`, sin pago ni días históricos nuevos | Evita inventar pagos. Falta integrarla a un ciclo de estados y controles de solapamiento. |
| Crear programación | `ProgramacionVacacion::store_adicional`, líneas 214–245: reutiliza referencia o inserta libro y actualiza la TNL | No hay unidad transaccional ni bloqueo de la reserva en los caminos revisados. |
| Editar programación | `ProgramacionVacacion::update_adicional`, líneas 302–323: modifica fechas, días y libro | No impide modificar una programación ya liquidada/amortizada. |
| Liquidar vacaciones disfrutadas | `Vacaciones::calcular`, líneas 107–159 y `actualizar_libro_vacaciones`, líneas 540–565 | Graba el pago completo una vez e inicia la amortización de tiempo. Varias escrituras sin transacción común. |
| Continuar amortización en otra nómina | `TiempoNoLaborado::calcular`, líneas 55–118 y 175–222 | Usa saldo de días y un valor simbólico; **no repite el pago completo ni reescribe el libro**. Este comportamiento se comprobó. |
| Compensar por terminación | `Vacaciones::calcular`, líneas 77–105 y `actualizar_libro_vacaciones`, líneas 542–558 | Inserta libro, pero deja `dias_compensados=0` pese a tratarse de compensación. |
| Retirar liquidación de vacaciones | `Vacaciones::retirar`, líneas 604–692 | Resetea o elimina el libro, sin proteger expresamente las amortizaciones posteriores. |
| Retirar tiempo amortizado | `TiempoNoLaborado::retirar`, líneas 438–506 | Revierte tiempo, no pago. Debe coordinarse con el retiro del documento que originó el pago. |
| Eliminar programación | `ProgramacionVacacion::validar_eliminacion` y `Sistema/CrudController::eliminar_registro` | Puede borrar la TNL y dejar el libro huérfano. |
| Alta/edición directa del libro | CRUD genérico y `LibroVacacion::$fillable` | El modelo no define validaciones propias de período, pago, estado, empresa y correspondencia con nómina. |
| Reporte histórico de pendientes | `Nomina/ReporteController::get_dias_pendientes`, líneas 791–807 | Resta pagos sin aplicar fecha de corte al historial pagado. |

## Hallazgos y prioridad

### P0. Calendario sin festivos

`CalculoFechaVacaciones::esDiaNoHabil` consulta `nom_dias_festivos`; con la tabla vacía cuenta como hábiles los festivos que no caen en fin de semana. Reproducción con el método real: 15 días desde **21/12/2026** terminan **08/01/2027** sin festivos. Incluyendo **25/12/2026, 01/01/2027 y 11/01/2027**, terminan **13/01/2027**. Esto explica la diferencia de la programación existente de Ávila. La Ley 51 de 1983, incorporada en el artículo 177 del CST, regula los festivos y su traslado; las vacaciones ordinarias se cuentan en días hábiles. [CST, artículos 177 y 186](https://normativa.colpensiones.gov.co/colpensiones/docs/codigo_sustantivo_trabajo_pr006.htm).

Corregir el calendario y validar su cobertura anual antes de recalcular programaciones. No se ajustó automáticamente ninguna fecha o cantidad de días.

### P1. Historia pagada incompleta en el libro digital

El saldo se calcula desde el ingreso del contrato y resta `sum(dias_pagados)` del libro. Los pagos migrados sin correspondencia pueden reaparecer como pendientes. Las referencias de los 26 próximos períodos solo fijan la imputación de esa liquidación: **no reconstruyen el historial pagado ni corrigen por sí mismas el saldo de una terminación**. Conciliar por contrato, documento, concepto y soporte de días; no convertir horas o importes migrados en días sin verificar cómo fueron registrados.

### P1. Programación y liquidación sin atomicidad suficiente

El CRUD guarda el registro principal antes del adicional. Este guarda libro y programación por separado. El controlador de prestaciones guarda TNL, conceptos, libro y JSON sin una transacción común en los caminos revisados. Se reprodujo un fallo al guardar la programación después de insertar el libro: el libro permanece guardado. Una comprobación previa sin bloqueo ni clave única tampoco evita carreras concurrentes.

Centralizar las escrituras por evento en un servicio transaccional, bloquear contrato/programación, volver a validar dentro del bloqueo y usar claves de idempotencia. La falta de duplicados actuales no descarta esta vulnerabilidad.

### P1. Edición posterior a la liquidación

Se reprodujo `update_adicional` sobre una programación con 11 días amortizados y libro asociado a documento: cambió de 15 a 20 días pagados y conservó el importe anterior. Las validaciones previas de edición tampoco rechazan ese estado. El libro queda con cantidades que no corresponden a lo liquidado. La edición directa del libro tiene una exposición equivalente.

Bloquear cambios materiales en registros liquidados o exigir una reversión/reliquidación coordinada con trazabilidad, no sobrescribir silenciosamente días y fechas.

### P1. Retiro del pago inicial con amortizaciones posteriores

Reproducción del flujo real: diciembre liquida el pago y amortiza 11 días; enero amortiza los otros 8 con valor simbólico. Al retirar el pago de diciembre desde `Vacaciones::retirar`, el libro queda sin documento, período pagado ni valor, mientras el registro de enero y sus 8 días amortizados siguen vigentes.

Debe exigirse retiro en orden inverso o revertir todas las dependencias dentro de la misma operación. **No se confirmó duplicación del pago completo en la continuación normal de enero**; esa hipótesis preliminar se descartó al seguir `TiempoNoLaborado`.

### P1. Reportes históricos contaminados por pagos posteriores

El reporte resta todos los días con período pagado definido, sin filtrar el documento por fecha de corte. Se reprodujo que un pago de diciembre reduce en 15 días un reporte de noviembre y lo vuelve negativo. Debe utilizar la fecha efectiva del evento/documento y estados válidos. Este defecto es distinto de un saldo negativo legítimo por vacaciones anticipadas.

### P1. Períodos automáticos y compensación

La conversión fija `dias_habiles × 24.33` no representa correctamente todos los períodos. Se comprobó que, si se reconocen 15 días y 5 se compensan, el cálculo automático usa los 10 disfrutados para avanzar el período; deja sin representar los 5 días también consumidos. Además, desde 01/01/2024, 15 días producen final **30/12/2024**, no 31/12/2024, por el año bisiesto y truncamiento a entero.

Separar tiempo causado, días reconocidos, días disfrutados y compensados; distribuir el consumo entre períodos con fechas verificables. La referencia manual reciente evita esa fórmula en los casos cargados, pero solo valida fechas y orden: no comprueba saldo, duplicidad, solapamientos ni soporte del anticipo.

### P1. Exclusiones por tipo de cotizante o etiqueta contractual

El controlador omite automáticamente cotizante 51 y clase `por_turnos`. El código de seguridad social o el hecho de trabajar por turnos no demuestra ausencia de vínculo laboral ni del derecho a vacaciones. La regulación de trabajo parcial preserva los derechos laborales aplicables. [Decreto 2616 de 2013, protección de derechos mínimos, compilado en Decreto 1072](https://cancilleria.gov.co/normograma/compilacion/docs/decreto_2616_2013.htm).

La exclusión `labor_contratada` debe sustentarse en su significado real en este colegio: una contratación independiente no es equivalente a un contrato laboral por obra o labor. No se concluye que alguna persona concreta esté indebidamente clasificada solo a partir de la etiqueta. Revisar también el régimen efectivo de docentes, no inferirlo exclusivamente del nombre del grupo.

### P2. Clasificación, eliminación y trazabilidad

En terminación se graban días pagados positivos, pero tanto compensados como disfrutados quedan en cero. Se reprodujo el caso: 15 pagados, 0 compensados y 0 disfrutados. Esto impide interpretar correctamente el tipo de movimiento en el libro.

Al eliminar una TNL sin amortización ni registros de nómina, la validación permite borrarla; el CRUD no elimina ni conserva formalmente su libro. Se reprodujo un libro con novedad inexistente. Los retiros de terminación eliminan físicamente el registro del libro. No se encontró una bitácora específica de antes/después, motivo y autorización en los métodos revisados. Usar anulación trazable y definir estados de referencia, programado, liquidado, disfrutado, interrumpido y anulado.

### P2. Registro legal y parámetros salariales

El listado y la exportación de `LibroVacacion` no incluyen fecha de ingreso, aunque se obtiene indirectamente del contrato. No distinguen claramente referencias futuras y pagos; las fechas `0000-00-00` son convenciones técnicas, no fechas laborales. Debe existir una salida completa y verificable del registro especial.

La base de disfrute utiliza sueldo actual y promedios configurables; no asegura en todos los caminos el salario histórico de inicio del descanso. La base de terminación usa el mismo método de disfrute, en lugar de garantizar expresamente la base de compensación. Revisar los grupos y conceptos incluidos antes de concluir si un importe concreto es incorrecto.

## Contraste normativo

Se considera empleo privado, coherente con la naturaleza del colegio; no se trasladaron automáticamente reglas de empleados públicos.

| Referencia | Regla que debe poder soportar el proceso | Estado observado |
| --- | --- | --- |
| CST 186 | Quince días hábiles por año como régimen general | Parámetro 15 correcto; festivos incompletos impiden garantizar el conteo. |
| CST 187 | Registro de ingreso, inicio, fin y remuneración; aviso previo de 15 días | Campos parcialmente disponibles; faltan salida completa y evidencia de notificación. |
| CST 188 | Reanudación de descanso interrumpido justificadamente | No se identificó ciclo específico de interrupción/reanudación en el libro. |
| CST 189 | Compensación hasta la mitad durante el vínculo, con solicitud y acuerdo escrito | Hay límite numérico; no se exige soporte escrito en el flujo revisado. |
| CST 190 | Descanso anual mínimo y límites de acumulación | No hay controles específicos por períodos y acumulación. |
| CST 102 | Regla especial de profesores de enseñanza privada | Debe validarse por vínculo y función, no por rótulo de calendario escolar. |

Fuente de estas reglas: [Código Sustantivo del Trabajo, compilación oficial del ICFES](https://normograma.icfes.gov.co/Compilacion/docs/codigo_sustantivo_trabajo.htm). La ausencia de un control o adjunto en el software no prueba por sí misma que el empleador no haya cumplido por otro medio.

Para disfrute, el artículo 192 exige considerar la remuneración ordinaria al inicio y el promedio anual si el salario es variable, con sus exclusiones legales. [CST 192, compilación oficial](https://normativa.colpensiones.gov.co/colpensiones/docs/codigo_sustantivo_trabajo_pr006.htm). En terminación, la compensación proporcional se encuentra reconocida por la [Ley 995 de 2005](https://www.funcionpublica.gov.co/eva/gestornormativo/norma.php?i=18192); no se aplica allí el límite de mitad propio de la compensación durante el vínculo.

Un saldo negativo por anticipo no demuestra un error. Debe identificarse el período al que se imputa, conservar soporte y evitar conceder dos veces el mismo derecho; tampoco debe transformarse automáticamente en descuento al trabajador al terminar el contrato. Como orientación administrativa concreta, el apartado 7 de la [Circular 96 de 2026 del Ministerio del Trabajo](https://normativa.colpensiones.gov.co/compilacion/docs/circular_mintra_0096_2026.htm), expedida para la situación de desastre allí descrita, plantea documentar el período futuro imputado. No se trata esa circular como una modificación general de la ley ni como autorización de descuentos automáticos.

## Eficiencia e integridad del esquema

Con 29 filas no se observó un problema de volumen ni se realizó prueba de carga. No corresponde afirmar que el sistema sea lento. Sí hay oportunidades claras:

- Evitar una consulta de festivos por cada día del cálculo: cargar un rango y usar un conjunto de fechas, con validación de cobertura anual.
- Obtener el último período válido con una consulta específica en lugar de cargar todo el historial.
- Añadir índices apropiados por contrato/período y novedad, y unicidad de negocio para los eventos que lo permitan, después de normalizar 0/NULL y duplicados. Actualmente no hay unicidad por novedad ni claves foráneas del libro.
- Unificar cálculo de saldos del liquidador y del reporte: hoy usan reglas diferentes y ambos carecen de una historia pagada completa.
- Separar evidencia de causación/pago del consumo/amortización por documento. Un solo puntero al documento de pago puede mantenerse, pero las continuaciones y reversiones deben tener dependencias trazables.

## Reproducciones y alcance de la evidencia

Se ejecutaron **8 reproducciones con 30 aserciones** usando Eloquent/SQLite y métodos reales, sin `.env` ni conexión de producción durante las pruebas. Cubren calendario vacío, continuación de tiempo y retiro inicial, edición liquidada, eliminación huérfana, clasificación de terminación, persistencia parcial ante fallo, corte histórico y conversión de período. Las bases salariales y el acumulado inicial se fijaron en dobles para aislar los flujos de persistencia; no se verificaron con esas reproducciones todas las fórmulas de salario.

Estas pruebas **confirman los defectos actuales**, no son una certificación de que sus resultados sean correctos. Evidencia y código reproducible privados: `/home/ing_adalberto/.local/state/appsiel/auditoria-libro-vacaciones-20261216/`. No se añadieron pruebas que normalicen los defectos a la suite de regresión del repositorio.

## Orden de corrección propuesto

1. Completar y verificar festivos; recalcular las programaciones pendientes antes de liquidar.
2. Conciliar pagos históricos contra el libro y definir los saldos de apertura por contrato, conservando soportes.
3. Proteger creación, edición, liquidación y retiro con transacciones, bloqueos y dependencias entre documentos.
4. Corregir clasificación de compensación, períodos automáticos y reportes a fecha de corte; revisar exclusiones y bases salariales.
5. Completar registro legal, consentimiento/notificación, interrupciones, acumulación, anticipos y trazabilidad de cambios.

El ajuste anterior de período previsto se conserva como una mejora limitada de imputación; no subsana estos hallazgos ni certifica por sí mismo cumplimiento laboral.


## Implementación local posterior a la auditoría — 16/12/2026

Esta sección describe las correcciones locales. Los hallazgos anteriores documentan el estado previo; no se modificaron datos de producción durante esta implementación.

### Cambios incluidos

- Calendario nacional calculado por año, con Pascua y traslados de Ley 51, complementado por los festivos personalizados. Una consulta por año, sin depender de que la tabla tenga festivos nacionales. El ejemplo del 21/12/2026 termina el 13/01/2027.
- Transacción exterior en el CRUD de programación/libro y los procesos principales de liquidación y retiro; bloqueo de contratos y documento. Los adicionales y el retiro de vacaciones también se protegen cuando se invocan directamente. El cálculo de tiempo continuado conserva su comportamiento de amortización sin repetir el pago.
- Programaciones pagadas, con nómina o amortizadas no se editan. Se rechazan descansos superpuestos. El libro directo solo permite referencias, con importes y días históricos en cero; los pagos se generan desde nómina.
- El retiro del pago exige retirar primero los otros documentos de amortización. El retiro de tiempo rechaza amortizaciones posteriores. Eliminar una programación pendiente elimina su libro dependiente o conserva una referencia explícita desligándola de la novedad.
- Consulta común de pagos por fecha efectiva del documento, ignorando documentos anulados, referencias y programaciones sin pago. El reporte y el liquidador comparten causación y días pagados. El historial del liquidador consulta únicamente el último período pagado válido.
- El período automático incluye disfrutados y compensados; los períodos anuales cubren el año bisiesto. Se conservan las fechas previstas explícitas y se rechaza el solapamiento con períodos pagados.
- La terminación clasifica los días como compensados, usa la base de compensación y no convierte anticipos negativos en descuento. Se conserva el dato del anticipo en la respuesta y se informa en la vista.
- La base de sueldo para disfrute consulta el salario histórico al inicio del descanso. La clasificación de cotizante 51 o trabajo por turnos deja de excluir automáticamente las prestaciones; se conserva la exclusión solicitada por el colegio para `labor_contratada`.
- Campos en programación para aviso, referencia de solicitud/acuerdo escrito de compensación y soporte de anticipo; validación previa al pago. Se exige aviso de 15 días y soporte de compensación cuando corresponde. Las referencias son identificadores o ubicaciones de soportes: el código no verifica por sí mismo firmas ni contenido documental.
- El listado/exportación incorpora ingreso y diferencia referencia, programación y liquidación; la exportación añade período previsto y soportes. Las búsquedas se agrupan bajo la empresa activa.
- Migración con unicidad por novedad, índices y bitácora de creación, modificación y eliminación con usuario y estados anterior/posterior. La eliminación operativa de una fila no elimina su evidencia de auditoría. Se normaliza novedad cero a NULL y se detiene la migración si encuentra novedades positivas duplicadas.
- La previsualización de prestaciones no almacena JSON ni actualiza los totales del documento.

### Actualización y operación

1. Publicar el código y ejecutar la migración `2026_12_16_000007_protect_libro_vacaciones.php` con el procedimiento habitual del servidor. Primero debe estar aplicada `000006`, que añade los períodos previstos. Esta implementación no ejecutó ninguna migración en producción. El `down` conserva estructura y evidencia laboral deliberadamente.
2. Revisar y guardar las programaciones pendientes para recalcular su calendario y registrar los soportes reales. El liquidador rechaza una programación con calendario anterior; no cambia silenciosamente vacaciones pagadas.
3. Ejecutar el diagnóstico de solo lectura, usando el **ID numérico real de la empresa**:

   ```bash
   php artisan nomina:conciliar-libro-vacaciones EMPRESA_ID --corte=2026-12-31
   ```

   Emite columnas separadas por punto y coma y termina con código 2 si encuentra pagos pendientes de conciliación, 0 si no encuentra, 1 ante argumentos inválidos. La consulta usa los conceptos de vacaciones parametrizados por grupo; un concepto histórico distinto requiere revisión adicional. No reconstruye días desde horas o dinero. La compensación por terminación se bloquea, incluso en previsualización, si el contrato tiene pagos identificados sin libro.
4. Conciliar los pagos históricos y sus períodos contra los soportes antes de compensar saldos en terminación. Las 26 referencias cargadas previamente se conservan; no representan una conciliación histórica terminada.

### Validación y límites

Resultado final: **145 pruebas y 2.631 aserciones correctas**, además de revisión de sintaxis de 21 archivos PHP y `git diff --check` sin errores. Suite aislada sobre SQLite, sin `.env` ni acceso a producción: pruebas de calendario y compensación, período previsto, integridad del libro, provisiones, primas, docentes, salarios históricos, parametrización, PILA, secuencias y retiro personalizado. Se agregan regresiones de rollback del CRUD completo y del adicional, auditoría, calendario vacío, retiro inverso, anticipos negativos, corte histórico, compensación en terminación, historia incompleta, unicidad y descansos duplicados. No constituye una prueba de carga ni una prueba de concurrencia sobre MySQL/InnoDB.

Las correcciones no equivalen a certificación integral de cumplimiento. Sigue siendo necesario verificar la documentación histórica, la clasificación laboral efectiva, las agrupaciones salariales y su promedio anual para salarios variables. No se implementa en este cambio un módulo nuevo de interrupción/reanudación ni de autorización de acumulación: el control de seis días continuos y límites de dos/cuatro años requiere revisar períodos y disfrute efectivamente soportados, especialmente mientras la historia digital siga incompleta. No se asume que esos requisitos se cumplen por existir un pago o una referencia. La programación continúa admitiendo días enteros; no se habilitan medias jornadas en este cambio.


## Complementos de provisiones por contrato — 16/12/2026

Se incorpora un modo explícito de complemento tanto en generación de consolidados como en contabilización de provisiones. Atiende contratos faltantes y diferencias de contratos ya contabilizados, con comprobantes adicionales; conserva los movimientos originales, incluidos los migrados.

Antes de usarlo, aplicar `appsiel/database/migrations/2026_12_16_000008_create_nom_provisiones_complementos.php`. La tabla nueva es transaccional y conserva por revisión la empresa, contrato, mes, motivo, usuario, cálculo anterior/nuevo y proceso contable. No se ejecutó esta migración ni se modificó producción desde esta sesión.

Flujo:

1. En **Generar consolidados**, seleccionar **Complemento por empleados**, contratos y motivo; previsualizar y luego almacenar. Se calculan las cuatro prestaciones. Si ya existen meses posteriores para esos contratos, se preparan también sus saldos corregidos en orden. No se afecta a otros contratos.
2. La preparación almacena revisiones pendientes en `nom_provisiones_complementos`; el consolidado oficial conserva sus importes hasta contabilizar. La generación y su previsualización no insertan movimientos contables.
3. En **Contabilización de provisiones**, seleccionar el mismo modo, contratos y mes. Previsualizar las diferencias y contabilizar mes a mes, desde el más antiguo pendiente. Se genera un comprobante por contrato, identificado como `PROV-NOM-COMP-ID`, con proceso `provision_prestaciones_complemento`. Se mantiene la unicidad del proceso general mensual.
4. Al terminar cada contabilización se aplican los nuevos saldos oficiales y se marca la revisión. Repetir sin cambios devuelve el comprobante existente. Un cambio posterior de nómina requiere generar una nueva revisión; nunca suma otra vez el mismo gasto completo.

Las diferencias negativas invierten débito/crédito. Si hay CxP de provisiones pendientes para la prestación/tercero, el proceso exige conciliarlas antes de disminuir la provisión, sin alterar silenciosamente dichos auxiliares. Un cambio solo de pagos o saldos puede producir diferencia contable cero: conserva una nota sin movimientos con la trazabilidad del ajuste y aplica el saldo oficial.

La contabilización vuelve a validar nómina, parámetros, saldo anterior y cálculo oficial, y detiene la operación si cambiaron después de preparar el complemento. Las selecciones se validan por contrato y empresa; incluyen contratos retirados. Se exige completar primero los complementos anteriores del contrato. El proceso general no ignora complementos pendientes.

El retiro usa la columna independiente y el documento seleccionado. Para complementos, valida dependencias posteriores, la revisión más reciente, saldos y ausencia de abonos; anula únicamente su comprobante y restaura el cálculo anterior. El retiro general no elimina un mes con complementos pendientes o contabilizados. La preparación de complementos no habilita el botón que retira todos los consolidados del mes.

Pruebas con Eloquent y SQLite cubren faltantes, comprobante original de valor cero, diferencias, repetición, propagación mensual, empresa ajena, cambios de origen/nómina, rollback de escrituras y secuencia, CxP, inversión de partidas, cambios de saldo sin gasto y retiro. Se reproduce con un índice parcial la unicidad mensual equivalente a la columna generada de MySQL; no constituye una prueba concurrente en MySQL de producción.
