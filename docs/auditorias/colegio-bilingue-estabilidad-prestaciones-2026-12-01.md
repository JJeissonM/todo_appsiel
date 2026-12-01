# Revisión de estabilidad de consolidados y contabilización

Fecha: 1 de diciembre de 2026. Base consultada: `u883985631_colegiobilingu`.

## Dictamen y alcance

**Los procesos revisados tienen fallas de integridad que impiden calificarlos como suficientemente robustos para una ejecución histórica masiva en producción.** Pueden guardar asientos incompletos, duplicar un período y dejar estados incompatibles después de un retiro. Son defectos reproducibles del código local; los cinco comprobantes actualmente existentes no presentan esos descuadres.

Se revisaron la generación y retiro de consolidados, la contabilización y retiro de provisiones, los controles de fechas, empresa y duplicidad, y los registros existentes de 2026. Esta revisión no certifica la estabilidad de todos los módulos, disponibilidad, rendimiento ni ausencia de fugas de memoria o de información. No se verificó que el código desplegado sea idéntico al checkout local.

Las consultas a producción se hicieron dentro de una transacción de **solo lectura**, finalizada con `ROLLBACK`. No se ejecutaron procesos, retiros ni modificaciones en producción. Las reproducciones de escritura utilizaron modelos simulados en memoria.

## Estado observado en producción

- Existen 432 consolidados de mayo, de 108 contratos y cuatro prestaciones, en estado `Saldo inicial`. No hay duplicados por contrato, prestación y mes; tampoco faltan contratos o terceros relacionados. No hay consolidados mensuales de enero–abril ni junio–noviembre.
- Existen cinco procesos de contabilización de enero–mayo: NI 1915 a 1919. Los cinco tienen encabezado y movimientos, y sus débitos igualan sus créditos. Total causado: **$455.878.051**, en 4.336 movimientos. Se originaron en la regularización documentada, no en una prueba de estabilidad del flujo nativo.
- Hay **11 acumulados negativos** conservados en mayo: diez de vacaciones que suman **-$4.056.512** y uno de intereses por **-$1.760**. La fórmula aritmética del acumulado es consistente; el significado de esos negativos requiere conciliación.
- Tres contratos con registros de nómina de junio tienen actualmente fecha de ingreso **1 de agosto de 2026**: 18602, 19168 y 19411. La inconsistencia cronológica afecta el recálculo nativo; no se modificaron los contratos.
- Los parámetros de prestaciones revisados referencian cuentas existentes de la empresa. La base tiene una sola empresa registrada; los riesgos de cruce entre empresas descritos abajo no constituyen evidencia de un cruce ocurrido aquí.
- Continúa pendiente la conciliación entre pasivo contable y acumulados de mayo, documentada en [la regularización enero–mayo](colegio-bilingue-provisiones-enero-mayo-2026.md). Un comprobante cuadrado no resuelve por sí solo esa conciliación.

## Hallazgos de prioridad alta

### 1. Contabilización parcial, incluso descuadrada

Referencias: `appsiel/app/Http/Controllers/Nomina/ContabilizacionProvisionController.php:41` y `appsiel/app/Nomina/Services/ContabilizacionProvisionNomina.php:207–271`.

La creación del proceso, encabezado, movimientos, cambio de estado y CxP no está contenida en una única transacción. El servicio omite cada línea marcada con error mediante `continue`, en vez de rechazar el documento completo. Marca el consolidado como `Contabilizado` después de cada línea, antes de terminar ambas partidas y las operaciones posteriores.

Se reprodujo un débito válido de 100 y un crédito inválido: quedó un débito de 100 sin crédito, con el consolidado marcado como contabilizado. También se reprodujo una excepción al guardar la segunda partida: quedaron proceso, encabezado y débito, con el mismo estado incorrecto. La presencia anticipada del proceso puede bloquear el reintento normal.

**Corrección requerida:** validar todo el lote antes de escribir; exigir balance; guardar todas las entidades en una transacción; cambiar el estado solo al final y revertir todo ante cualquier error.

### 2. Duplicación del mismo período por concurrencia o fecha distinta

Referencias: controlador anterior, líneas 23–48; servicio, líneas 276–283; controlador de consolidados, líneas 267–271 y 427–465.

La comprobación de existencia y la escritura son operaciones separadas sin bloqueo del período. La reserva del consecutivo evita repetir el número, pero no evita contabilizar dos veces el mes. En producción faltan índices únicos de negocio tanto en `nom_contabilizaciones_procesos` como en `nom_consolidados_prestaciones_sociales`.

La existencia se consulta por fecha exacta. El 30 y el 31 se tratan como procesos diferentes; además, el acumulado anterior se busca siempre el día 30, o el 28 de febrero. Un cierre guardado el 31 puede desaparecer de la cadena de acumulados y el proceso sustituye el anterior ausente por cero sin advertencia.

Se reprodujo el intercalado de dos solicitudes que pasan el control inicial: se guardaron dos procesos y dos juegos completos de movimientos. También se confirmó que un registro del día 31 no es encontrado al consultar el 30 ni como acumulado anterior bajo la convención del código.

**Corrección requerida:** identidad única por empresa/proceso/año/mes y contrato/prestación/año/mes; bloqueo y verificación dentro de la transacción; convención de fechas uniforme; impedir saltos de meses sin un saldo inicial explícito.

### 3. Retiros que dejan contabilidad y consolidados desconectados

Referencias: servicio, líneas 297–338; controlador de consolidados, líneas 529–535.

El retiro contable elimina movimientos y el registro del proceso, pero deja el encabezado contable real y no devuelve los consolidados a `Activo`. La variable denominada encabezado es realmente un `ContabilizacionProceso`; su cambio a `Anulado` no anula `ContabDocEncabezado`. En la reproducción quedaron cero movimientos, un encabezado y un consolidado `Contabilizado`, sin líneas disponibles para contabilizar nuevamente.

El retiro de consolidados hace un borrado por rango de fechas sin comprobar estado, asiento asociado, saldo inicial ni meses posteriores. Puede eliminar la base de mayo o datos contabilizados sin retirar sus movimientos. El riesgo alcanza registros migrados si coinciden con los filtros; no se ejerció ese retiro en producción.

**Corrección requerida:** retiro o reversión atómica y trazable, tratamiento explícito del encabezado y sus líneas, reapertura coherente y bloqueo de meses dependientes y saldos iniciales protegidos.

### 4. Recálculo histórico dependiente del contrato actual

Referencias: controlador de consolidados, líneas 198–243, 480–506; `appsiel/app/Nomina/ModosLiquidacion/Estrategias/PrestacionSocial.php:60–90,258–276`; `appsiel/app/Nomina/NomContrato.php:177–204`.

El cálculo acepta una fecha de ingreso posterior al corte. La estrategia real devuelve **-30 días** para ingreso del 1 de agosto y corte del 30 de junio. Los tres contratos señalados en producción cumplen esa condición. No se generaron consolidados reales para probar su impacto monetario.

La base de sueldo utiliza `salario_x_dia()` del contrato actual; existe un método de salario por fecha, pero este flujo no lo usa. El cálculo de intereses cambia según el estado actual `Retirado`. Por ello, recalcular el mismo mes después de modificar sueldo o estado puede producir un importe distinto al histórico. El límite por fecha de retiro está comentado en el controlador.

**Corrección requerida:** reconstruir condiciones vigentes al corte, validar cronología, limitar días al intervalo trabajado y conciliar contra nómina histórica antes de guardar. La definición funcional de intereses debe contrastarse con el criterio autorizado y los soportes, sin introducir un cambio de fórmula silencioso.

### 5. Reapertura de consolidados contabilizados sin ajustar su asiento

Referencia: controlador de consolidados, líneas 273–292 y 381–394.

La rama que permite actualizar un cierre por terminación no comprueba si el consolidado ya está contabilizado: reemplaza valores y lo devuelve a `Activo`. El movimiento anterior queda intacto. Esto permite que el soporte cambie mientras su asiento conserva el valor anterior.

**Corrección requerida:** bloquear modificaciones del consolidado contabilizado o exigir reversión y nueva contabilización dentro de un procedimiento controlado.

## Otros controles que requieren corrección

- **Ámbito de empresa:** el servicio selecciona consolidados y procesos sin filtrar por empresa; el retiro de consolidados tampoco lo hace. Se reprodujo la selección de consolidados de otra empresa y el borrado conjunto con modelos simulados. En esta base solo existe la empresa 1, por lo que no se observó ese daño en los datos actuales. Referencias: servicio, líneas 40–43, 278–282 y 299–304; controlador, línea 535.
- **Encabezado incompleto:** la creación nativa no suministra `valor_total`, aunque el campo de producción es obligatorio y sin valor predeterminado. El modo SQL observado no es estricto, de modo que no debe confiarse en un rechazo para evitar un total implícito incorrecto. Se reprodujo la omisión del dato, no una inserción real en producción. Referencia: servicio, líneas 207–225.
- **Retiros mediante GET:** las rutas de retiro cambian datos mediante GET. Deben pasar a solicitudes de escritura con protección CSRF y autorización específica. No se probó explotación ni se afirma acceso sin autenticación. Referencia: `appsiel/app/Http/nomina_routes.php:74,93`.

## Evidencia y límites de validación

Se ejecutaron **diez reproducciones con aserciones**, utilizando los métodos reales y dobles de persistencia: línea inválida omitida; fallo intermedio; retiro sin reapertura; intercalado de dos solicitudes del mismo mes; selección de otra empresa; borrado de consolidados de ambas empresas; diferencia 30/31 en existencia; acumulado anterior del 31 no encontrado; días negativos; omisión de total del encabezado. Todas confirmaron el comportamiento señalado. No son una prueba de integración con el motor de producción ni una prueba de carga.

Soportes privados, fuera del repositorio: `/home/ing_adalberto/.local/state/appsiel/auditoria-procesos-prestaciones-20261201/`:

- `consultar.py` y `produccion.json`: consultas y resultados de lectura, incluidos índices y esquemas.
- `reproducir.php` y `reproducciones.json`: reproducciones aisladas y resultados.
- `manifest_sha256.json`: huellas del código inspeccionado y soportes.

La suite existente de PHPUnit 4.8 no pudo ejecutarse con el PHP 8.3 portátil disponible: utiliza `each()`, función eliminada. No se modificaron dependencias para forzar su ejecución. El archivo de reproducciones sí se ejecutó con PHP 8.3 sin conectar a la base de datos.

## Decisión operativa

El orden cronológico mes a mes es necesario por la dependencia del acumulado anterior, pero **no se recomienda ejecutar todavía junio–noviembre en producción**. Antes deben corregirse los controles anteriores, validar los tres contratos, conciliar el saldo inicial de mayo y probar el ciclo completo en una copia aislada: generar, contabilizar, repetir, provocar error, retirar y volver a contabilizar, contrastando encabezado, líneas, movimientos, CxP y estados.

Esta conclusión actualiza la orientación previa de continuar desde junio: la secuencia sigue siendo correcta, pero la revisión del flujo nativo encontró bloqueos de integridad que deben resolverse primero. No hay base para garantizar que un retiro o recálculo preserve automáticamente todos los movimientos migrados.

## Seguimiento: vacaciones de Ana Margarita Méndez Mejía, contrato 19470

Consultas de solo lectura y contraste con los snapshots privados de biaBLE del 1 de diciembre de 2026. El consolidado de mayo, ID 432, está protegido como `Saldo inicial`: anterior -$944.444, pago del mes $0, provisión $104.166 y acumulado -$840.278. Coincide con la fila de vacaciones de `DIFERIDOS_BIABLE.XLS` y con `NMRESUMEN_VLRS_CONSOLIDADOS`, código 01035, período 202605. No es un cambio de signo introducido por la generación de junio.

El respaldo biaBLE contiene esta cadena de vacaciones de 2026:

| Mes | Anterior | Pago | Causación | Acumulado |
| --- | ---: | ---: | ---: | ---: |
| Enero | -1.361.111 | 0 | 104.167 | -1.256.944 |
| Febrero | -1.256.944 | 0 | 104.166 | -1.152.778 |
| Marzo | -1.152.778 | 0 | 104.167 | -1.048.611 |
| Abril | -1.048.611 | 0 | 104.167 | -944.444 |
| Mayo | -944.444 | 0 | 104.166 | -840.278 |

La vista de junio presentada por el usuario agrega $109.375 sin pago de vacaciones y llega a -$730.903. Aritméticamente es correcto, pero requiere resolver el saldo histórico antes de guardar/contabilizar bajo las validaciones actuales. El importe mensual no negativo por sí solo no concilia el acumulado.

Además, para el tercero 441 la cuenta 261020 tiene un saldo inicial **deudor de $14.611.525** en SI 1 del 31 de diciembre de 2025. Las provisiones contabilizadas de enero–mayo acreditan $520.834 y dejan saldo **deudor de $14.090.691** al cierre de mayo. Ese saldo contable tampoco coincide con el consolidado. La revisión no establece que el negativo sea un anticipo válido ni determina un ajuste contable autorizado: deben conciliarse la apertura de vacaciones, días disfrutados/liquidados y documentos históricos de origen.

No se cambió el consolidado protegido de mayo, no se forzó un saldo cero y no se modificaron movimientos de producción.


## Seguimiento general: diez negativos de vacaciones en mayo

Se revisaron en producción todos los consolidados negativos de vacaciones del cierre de mayo de 2026, en transacción de solo lectura. Se identificaron diez contratos, por **-$4.056.512**. Todos están protegidos como `Saldo inicial`, coinciden con `DIFERIDOS_BIABLE.XLS` y cumplen la fórmula anterior menos pago más provisión. El negativo ya existe en el saldo anterior de mayo; no lo produce el proceso de junio.

El [detalle de conciliación](soportes/colegio-bilingue-vacaciones-negativas-mayo-2026.csv) incluye por contrato el saldo anterior, pago, provisión, acumulado, referencias de ambas fuentes biaBLE y saldos de apertura y mayo de la cuenta 261020. Los saldos contables se expresan con signo deudor positivo; los consolidados expresan la obligación con signo positivo, por lo que no deben compararse sus signos directamente. Las magnitudes tampoco coinciden para ninguno de los diez casos.

| Contrato | Empleado | Vacaciones acumuladas en mayo |
| --- | --- | ---: |
| 19372 | PUMAREJO VALLE MARIA TERESA | $-889.833 |
| 18580 | GUEVARA BARRANCO JOSE ALFREDO | $-850.000 |
| 19470 | MENDEZ MEJIA ANA MARGARITA | $-840.278 |
| 18917 | RODRIGUEZ RODRIGUEZ LUIS ALBERTO | $-320.569 |
| 19947 | AVILA AROCA MARIA DORIS | $-312.812 |
| 19161 | GUTIERREZ QUIÑONEZ MARGARITA CECILIA | $-218.750 |
| 18762 | ROMERO ROMERO JORGE IVAN | $-170.227 |
| 19832 | RAMOS RAMOS JOHAN EMIRO | $-162.225 |
| 18862 | ZAMBRANO CORREA EDUIN DAVID | $-145.909 |
| 19034 | VANEGAS RAMIREZ LUIS CAMILO | $-145.909 |

Nueve acumulados también coinciden con el respaldo SQL de biaBLE. La excepción es el contrato 18580, José Alfredo Guevara Barranco: el Excel conserva -$850.000 y el respaldo SQL muestra -$773.132, diferencia de $76.868. La carga usó el criterio autorizado de conservar el Excel de mayo; no se reemplazó ese saldo por el respaldo SQL.

Siete de estos contratos (18762, 18862, 18917, 19034, 19161, 19832 y 19947) pertenecen a LC 152 y no registran pago de vacaciones en ese documento. Esta relación es consistente con la ausencia de un pago que soporte el cierre, pero no prueba por sí sola anticipos, días pagados en exceso ni errores en las liquidaciones históricas.

La conciliación debe resolver la apertura y el historial de días/pagos de vacaciones y su diferencia con el auxiliar contable. No procede eliminar los negativos, convertirlos en cero o cerrar vacaciones por el solo hecho de pertenecer a LC 152. La restricción general que impedía guardar y contabilizar estos negativos fue corregida después de esta revisión: el acumulado de vacaciones puede ser negativo por anticipos y se permite su arrastre y causación mensual. Véase la sección de vacaciones anticipadas de la guía de despliegue. Esto no da por conciliados los saldos históricos. Esta revisión no modificó nómina, consolidados, saldos iniciales ni movimientos de producción y no cambió el código de cálculo.
