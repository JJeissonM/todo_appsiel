# Consolidados y provisiones: correcciones y despliegue

Preparado el 1 de diciembre de 2026 para que el usuario realice los commits, el despliegue y los procesos en el sistema. **No se desplegó código, no se instalaron índices y no se ejecutaron procesos en producción.**

## Comportamiento corregido

- Generación, contabilización y retiros utilizan una transacción y un bloqueo común de la empresa. Si falla cualquier escritura se revierte el lote, incluidos el proceso y el consecutivo. La reserva de número continúa usando `DocumentSequenceService`.
- La contabilización valida las cuatro prestaciones de cada contrato, estados, cuentas activas de la empresa, valores no negativos y balance antes de guardar. No omite partidas con error. Al terminar contrasta encabezado, movimientos, líneas y CxP; solo entonces confirma la transacción.
- Repetir un mes contabilizado devuelve el documento existente y verifica sus totales. Un documento previo incompleto produce un error y no se duplica. Los meses sin causación guardan un control de total cero sin generar movimientos ni CxP.
- Se crean las líneas de `contab_doc_registros`, con vínculo desde cada movimiento, y el encabezado incluye `valor_total`. Se conserva la generación de CxP del proceso existente.
- El retiro de una contabilización nueva elimina sus movimientos y CxP sin abonos, anula el encabezado y sus líneas, y devuelve sus consolidados a `Activo`. Las líneas anuladas permanecen como soporte. Se exige retirar primero las contabilizaciones posteriores.
- El retiro ordinario rechaza documentos migrados o de regularización. Los documentos nuevos se identifican por `documento_soporte = PROV-NOM-SISTEMA-AAAA-MM`. Los saldos iniciales y consolidados contabilizados tampoco se eliminan ni se reabren mediante generación.
- El mes se consulta completo independientemente de que se haya almacenado el día 30 o 31. El cierre nuevo usa día 30, o último día de febrero; también incluye nóminas registradas el día 31. La consulta anterior reconoce febrero bisiesto.
- Se impide continuar silenciosamente sin acumulado anterior cuando corresponde. Los contratos sin nómina arrastran sus consolidados previos sin generar una nueva provisión. No se modifica un mes con consolidados posteriores.
- Se rechazan ingresos posteriores a la nómina y los intervalos invertidos. Se limita el tiempo al fin de contrato y se usa el salario vigente al corte mediante `salario_para_fecha()`. Si no hay historial salarial, ese método conserva su fallback al sueldo del contrato: no reconstruye salarios faltantes de biaBLE.
- Los promedios quedan limitados al contrato. Los pagos consideran el concepto configurado y los conceptos con el modo de liquidación correspondiente; no se suman dos veces por aparecer en ambos grupos.
- Se reconoce `liquidacion_contrato` como terminación cuando existe soporte estructurado en `nom_prestaciones_liquidadas`. Si falta el JSON, se admiten pagos identificados por modos de prestación en los registros del documento migrado, del mismo contrato y empresa, con terminación contractual en ese mes. Cada prestación requiere importe neto positivo y queda trazada al documento. Si no hay evidencia verificable, se mantiene el bloqueo; no se crea un JSON ficticio.
- Los retiros ahora requieren POST y token CSRF. Se actualizaron las dos pantallas y el manejo de solicitudes fallidas. Se corrigieron también la tabla y los filtros de empresa del listado/exportación de procesos contabilizados.

## Migración aislada

Archivo: `appsiel/database/migrations/prestaciones/2026_12_01_000001_protect_payroll_provision_periods.php`.

Instala columnas generadas e índices únicos por contrato/prestación/mes y empresa/mes de provisión. Los otros tipos de proceso no quedan limitados a un documento mensual. No cambia importes, cuentas, fechas ni estados anteriores; rechaza duplicados existentes y comprueba que las tablas de escritura sean InnoDB.

Se ubicó en un subdirectorio para poder instalar únicamente este cambio con Laravel 5.2, sin ejecutar otras migraciones pendientes. En esta versión `--path` recibe un **directorio**, no un archivo.

Probar primero en una copia aislada y respaldar la base antes del despliegue. Subir conjuntamente controladores, servicios, modelos, rutas, vistas, pruebas y migración. Desde `appsiel/`, durante la ventana de mantenimiento:

```bash
php artisan down
php artisan migrate --path=database/migrations/prestaciones --force
php artisan route:clear
php artisan view:clear
php artisan up
```

Si la migración falla, revisar la causa antes de reabrir los procesos. No se ejecutó esta migración en MariaDB durante esta sesión, ni se hizo una prueba concurrente con InnoDB; las pruebas de persistencia utilizaron SQLite en memoria. La base revisada usa MariaDB 11.8.9, compatible con las columnas generadas utilizadas.

## Conceptos manuales migrados

Un concepto manual sin modo de prestación no puede clasificarse con certeza por su nombre. Se añadió una configuración opcional, `nomina.conceptos_pago_adicionales_prestaciones`, con valor predeterminado `{}` si no existe. Acepta un JSON con listas de IDs por prestación, por ejemplo:

```php
'conceptos_pago_adicionales_prestaciones' => '{"vacaciones":[ID_VALIDADO],"prima_legal":[],"cesantias":[],"intereses_cesantias":[]}',
```

Agregar la entrada a la configuración de nómina del colegio solo después de verificar los conceptos contra sus soportes; reemplazar `ID_VALIDADO` por un número real. No se modificó el archivo local de configuración ni se asignaron IDs de otro cliente. Una configuración inválida se rechaza antes de confirmar la generación.

## Antes de ejecutar junio–noviembre

El código no corrige datos históricos ni fuerza una conciliación. Se mantienen pendientes los puntos del [informe de estabilidad](auditorias/colegio-bilingue-estabilidad-prestaciones-2026-12-01.md):

1. Resolver con soporte las fechas de los contratos 18602, 19168 y 19411: tienen nómina de junio y fecha actual de ingreso en agosto. No cambiar las fechas por aproximación ni reutilizar otro contrato sin revisar su historia.
2. Revisar los conceptos manuales de pagos y las fechas de terminación. La ausencia del JSON en una liquidación migrada ya no bloquea por sí sola si los registros del documento identifican las prestaciones pagadas y la terminación corresponde al mes. Los casos sin evidencia verificable siguen mostrando el contrato/documento que requiere revisión.
3. Conciliar el acumulado de mayo con el pasivo contable y revisar sus once acumulados negativos. Esta actualización no crea ajustes para eliminar diferencias.
4. Validar los parámetros de cada grupo, el tercero del encabezado (`contabilidad.tercero_default_cierre_ejercicio`) y los valores calculados contra nómina. El historial salarial puede ser incompleto y este cambio no certifica equivalencia entre las fórmulas nativas y todos los criterios históricos de biaBLE.
5. En el sistema, avanzar cronológicamente: previsualizar junio, guardar consolidados, previsualizar y guardar contabilización; verificar importes y estados antes de repetir julio, agosto, septiembre, octubre y noviembre. Ante un bloqueo, resolver el dato indicado; no retirar mayo para intentar saltarlo.

## Pruebas

Resultado: **72 pruebas y 320 aserciones aprobadas**, sobre las suites de integridad nuevas, cierre de consolidados, prestaciones docentes, salario histórico, parametrización, fechas de vacaciones y reserva/transacciones de consecutivos.

Las pruebas nuevas incluyen errores intermedios y cancelación de CxP por un observador, rollback completo, reintento, retiro/recontabilización, documento previo incompleto, cierre sin causación, protección de migrados, separación de empresas, clasificación de pagos, nómina del día 31 y rechazo de GET/POST sin CSRF.

Comando reproducible con un PHP compatible con las dependencias antiguas del proyecto:

```bash
php vendor/phpunit/phpunit/phpunit --no-configuration \
  --bootstrap tests/integration/isolated_flow_bootstrap.php \
  --filter 'CierreConsolidadosPrestacionesTest|PrestacionesDocentesTest|SalarioHistoricoContratoTest|ParametrizacionPrestacionesSocialesTest|IntegridadProvisionesTest|CalculoFechaVacacionesTest|DocumentSequenceServiceTest|DocumentSequenceModuleTransactionTest' tests
```

El bootstrap aislado no carga `.env` y conecta exclusivamente a SQLite en memoria. En esta sesión se utilizó PHP 8.3 portátil con adaptaciones temporales, fuera del repositorio, para `each()` de PHPUnit 4 y el tratamiento de `DateTime::getLastErrors()` de Carbon antiguo. No se modificaron `vendor/` ni las dependencias del proyecto. Debe repetirse la validación con el runtime del servidor antes del despliegue.

## Interfaz de contabilización y retiro: prestaciones y PILA

Ambas pantallas usan un formulario de contabilización en la columna izquierda y otro de retiro en la derecha. En móvil se apilan. Cada formulario valida y envía exclusivamente sus campos, con token CSRF propio. El retiro selecciona un registro contabilizado concreto, requiere confirmación y no depende de la fecha, tipo de documento u opción de previsualización de la izquierda.

El servidor verifica el ID seleccionado, empresa, tipo de proceso, estado y existencia de encabezado activo. No acepta campos de contabilización en la solicitud de retiro. Los dos retiros son POST; se conserva la fecha opcional de la ruta anterior, pero debe coincidir con el documento elegido. El selector se actualiza al contabilizar o retirar. Mientras una solicitud está pendiente se bloquean ambas acciones para evitar cruces.

En PILA se añadió transacción/bloqueo para las solicitudes de escritura del controlador, rechazo de lotes con errores o sin aportes y validación del balance. Su encabezado guarda el total; el retiro anula el encabezado real y sus líneas, y rechaza CxP con pagos. No se cambiaron las fórmulas de aportes.

Validación ampliada: **84 pruebas, 368 aserciones**, incluyendo PILA, validación independiente de ambas acciones, selección por empresa/proceso, rutas POST con y sin fecha, CSRF y HTML renderizado de los dos formularios. No se hizo una inspección visual en navegador ni se ejecutaron acciones en producción.

Este cambio de interfaz no requiere una migración adicional. Después de subir conjuntamente vistas, rutas, controladores, modelos y servicios, limpiar las cachés de rutas y vistas desde `appsiel/`:

```bash
php artisan route:clear
php artisan view:clear
```


## Corrección del bloqueo del contrato 19041, documento 2192

Se verificó en producción mediante consultas de solo lectura: el documento migrado 2192 tiene estado `Contabilizada`, tipo `liquidacion_contrato` y pagos del contrato 19041 del 15 de junio. El contrato termina el 3 de junio de 2026. Sus registros identifican cesantías por $1.646.595, prima por $1.646.595, intereses por $116.908 y vacaciones por $1.250.000. No hay registros de este documento en `nom_prestaciones_liquidadas`.

La validación anterior exigía ese JSON de forma absoluta y bloqueaba aun cuando la nómina migrada sí contenía soporte identificable. Se corrigió para usar esos registros como evidencia de cierre de cada prestación, con la misma regla de cierre ya aplicada a las terminaciones nativas y una observación que identifica el documento migrado y el valor liquidado en nómina. No se altera el pago de origen ni se crea una homologación permanente.

El reconocimiento alternativo exige documento de tipo `liquidacion_contrato` no anulado, contrato y empresa coincidentes, pagos dentro del mes, modos inequívocos (7 vacaciones, 14 prima, 17 cesantías pagadas, 16 intereses) e importe neto positivo por prestación. No usa sueldo, descuentos ni consignaciones anuales como prueba de cierre. Un soporte JSON existente sigue siendo autoritativo; si es inválido se exige corregirlo en lugar de sustituirlo mediante inferencia.

Las pruebas reproducen los importes del caso, pagos separados en varias líneas, ausencia de JSON, conservación de nómina y mayo, pagos de solo una prestación y rechazo de fechas de terminación incompatibles. Esta corrección es exclusivamente de código; no se escribieron datos en producción ni se ejecutaron los procesos mensuales. Los bloqueos independientes sobre los tres contratos con ingreso en agosto permanecen vigentes.

## Cierre semestral de prima y saldos negativos

En junio y diciembre la prima cierra al día comercial 30 (también al consultar diciembre 31). Se conserva el importe liquidado en los registros de nómina no anulados. La provisión neta del mes se calcula como `prima liquidada del mes − saldo anterior`; la diferencia respecto de la provisión ordinaria queda explícita en la observación del consolidado y el saldo y los días acumulados de prima quedan en cero. Julio y enero inician un nuevo acumulado. Esto concilia contra la liquidación registrada; no verifica por sí solo el desembolso bancario ni la corrección de la liquidación.

Ejemplo de la imagen: $1.666.667 anteriores y $2.456.184 liquidados requieren $789.517 de provisión neta en junio. Frente a los $604.091 ordinarios, el ajuste es $185.426. No se cambia el pago ni se elimina directamente el saldo negativo. La tabla muestra la observación y resalta otros acumulados negativos.

Si no hay pago identificable y existe saldo por cerrar, el proceso se detiene y conserva la obligación. Los acumulados negativos de prestaciones distintas de vacaciones impiden guardar o contabilizar el lote. Vacaciones admite acumulados negativos por anticipos, según el ajuste descrito más adelante. Si la provisión neta semestral resulta negativa por exceso de provisiones anteriores, el asiento debita el pasivo y acredita la cuenta de gasto/costo configurada, sin crear CxP negativas. Si existen CxP anteriores de provisión de prima pendientes para ese tercero, la reversión se bloquea hasta conciliar ese auxiliar. No se modifican automáticamente CxP históricas.

Para aplicar: subir el nuevo servicio `CierreSemestralPrima` junto con el controlador, servicio contable y vista modificados. No requiere migración. Previsualizar junio y regenerarlo antes de contabilizar; las primas de junio existentes en estado `Activo` se actualizan sin duplicarlas. Los saldos iniciales y meses contabilizados siguen protegidos. Si junio ya fue contabilizado o existen meses posteriores, se debe revisar el cierre y las dependencias antes de corregirlo; no se reabre automáticamente.

Validación local: **94 pruebas, 468 aserciones** con base SQLite aislada, incluyendo los importes de la imagen, junio/diciembre, recálculo de junio activo, inicio de julio desde cero, rechazo de pagos anulados o ausentes, reversión contable balanceada, reintento, retiro y bloqueo por CxP pendientes. No se desplegó ni se ejecutaron procesos en producción.

## Exclusión de la clase Labor contratada

Los contratos con `nom_contratos.clase_contrato = labor_contratada` se excluyen del cálculo de las cuatro prestaciones antes de revisar parametrización, soportes de terminación y cierre semestral. La exclusión se aplica tanto a contratos con nómina en el mes como a los incorporados por saldos del mes anterior. También se excluyen de la validación previa y del recorrido de liquidación de prestaciones en documentos de nómina.

La generación no borra ni convierte en cero los consolidados históricos de esta clase. Si ya existen consolidados activos, el servicio contable rechaza su previsualización y contabilización con un mensaje específico para que se revisen antes de producir un asiento. No se retiran ni alteran automáticamente movimientos migrados o contabilizados.

Validación ampliada: **98 pruebas, 489 aserciones**. Incluye Labor contratada con y sin nómina, arrastre de saldo inicial intacto, previsualización y almacenamiento sin nuevas prestaciones, lote mixto con contrato normal, ausencia de exigencia de parámetros y rechazo de contabilización de consolidados preexistentes. Cambio exclusivamente local, sin despliegue ni escrituras en producción.


## Vacaciones anticipadas: acumulado negativo permitido

Se corrigió la restricción general de acumulados negativos: un anticipo de vacaciones puede superar lo causado y dejar saldo negativo, que debe conservarse y compensarse con causaciones posteriores. El consolidado sigue calculando `anterior − pagado + provisión mensual`; no fuerza cero ni convierte el negativo en positivo. Esta excepción aplica exclusivamente al acumulado de vacaciones y permite guardar y contabilizar el mes.

La provisión mensual de vacaciones conserva sus controles: no puede ser negativa. La contabilización registra exclusivamente esa provisión mensual, con su débito al gasto/costo y crédito al pasivo configurados. No repite el pago de vacaciones ya registrado en nómina ni contabiliza el acumulado como un nuevo movimiento. El saldo inicial de mayo y los pagos históricos no se modifican. El manejo o reclasificación del anticipo en el auxiliar contable requiere la conciliación de sus documentos de origen; este cambio no crea esa reclasificación.

La vista muestra los acumulados negativos de vacaciones en amarillo, con observación para revisar el soporte de anticipos y la compensación posterior; las otras prestaciones negativas mantienen el bloqueo. Permitir el saldo no certifica que todos los negativos importados sean anticipos válidos. La conciliación de los diez casos de mayo y las diferencias entre contabilidad y consolidados sigue pendiente, pero el signo negativo de vacaciones deja de ser por sí solo un impedimento para continuar los procesos.

Subir el controlador de consolidados, el servicio contable y la vista modificados. No requiere migración ni cambios en datos de producción. Se verifica en pruebas aisladas el caso -$840.278 más $109.375 igual a -$730.903, su causación contable y arrastre a julio, un pago anticipado mayor al saldo causado, conservación de mayo y nómina, rechazo de provisión mensual negativa y mantenimiento del bloqueo para acumulados negativos de otras prestaciones.

Validación de este ajuste: **102 pruebas, 2.447 aserciones** correctas con base aislada, comprobación de sintaxis PHP y `git diff --check`. No se ejecutaron acciones en producción.


## Resumen de la previsualización contable

Provisiones y PILA muestran una tabla resumen antes del detalle de registros: prestación o tipo de aporte, débito y crédito, más total general. La vista compartida `resumen_contabilizacion_mensual.blade.php` agrupa las mismas partidas del detalle, incluyendo las reversiones con sus débitos y créditos efectivos. Son totales de partidas contables, no provisiones netas ni valores totales liquidados de PILA.

Cuando hay errores, el resumen conserva los importes de la previsualización, identifica los conceptos afectados y muestra cuántas líneas tienen error. La nota aclara que se debe corregir el lote antes de contabilizar. No se modificaron cálculos ni persistencia. Subir conjuntamente la vista compartida nueva y las dos vistas de resultados modificadas.

Validación de las vistas: **3 pruebas, 41 aserciones**. Se renderizaron ambos resultados y se verificaron agrupación, reversiones, coincidencia de totales con el detalle, ubicación del resumen, errores, escape HTML, lote vacío y conservación de los formularios separados. Sin despliegue ni acciones en producción.


## Períodos causados previstos: libro de vacaciones, 16 de diciembre de 2026

Se cargaron en producción `u883985631_colegiobilingu` las referencias de los 26 empleados de la imagen suministrada por el usuario: **24 registros nuevos y 2 actualizados** en `nom_libro_vacaciones`. Se hizo simulación con ROLLBACK, carga con COMMIT y verificación de los 26 registros desde una conexión nueva. El [detalle por empleado](auditorias/soportes/colegio-bilingue-periodos-vacaciones-20261216.csv) identifica contratos, IDs del libro y períodos.

No se usó `periodo_pagado_desde/hasta` para estas referencias: se añadieron `periodo_causado_previsto_desde/hasta`, de tipo DATE y admitiendo NULL, para no presentar las próximas vacaciones como si ya estuvieran liquidadas. Los registros nuevos tienen documento 0, novedad NULL, período pagado `0000-00-00`, días y valor cero. En los dos registros pendientes ya programados se añadieron únicamente las referencias y se conservó el resto. No se modificaron contratos, nómina, movimientos contables ni programaciones.

El usuario confirmó las identidades de José Alfredo Guevara (1065567478), Yonnata Polo (1065571502) y Jorge Iván Romero (1065628896), que diferían de las identificaciones de la imagen. Para María Doris Villazón corrigió expresamente el período a **15/04/2026–14/04/2027**. Para los rótulos de calendario escolar autorizó usar las fechas del contrato correspondiente: en Rodríguez y Romero son las del contrato histórico 2025–2026, asociadas como referencia a su contrato activo; en Jiménez, Vanegas Luis Camilo y Zambrano se tomaron las del contrato 2026–2027. Las fechas explícitas restantes se conservaron sin cambiar los contratos.

**Código pendiente de subir por el usuario:** `LibroVacacion.php`, `ProgramacionVacacion.php`, `ModosLiquidacion/PrestacionesSociales/Vacaciones.php` y la migración `2026_12_16_000006_add_periodo_causado_previsto_to_nom_libro_vacaciones.php`. El modelo reutiliza la referencia al crear la programación para el mismo contrato e inicio de disfrute, sin duplicarla. El liquidador aplica ambas fechas previstas al resumen y las escribe como período pagado solo cuando efectivamente se liquida. Sin referencia, conserva el cálculo automático. Rechaza fechas previstas incompletas, inválidas o invertidas. No convierte estos registros en pagos históricos ni altera los importes de vacaciones.

La ampliación del esquema ya está aplicada en esta base; la migración detecta las columnas existentes y no vuelve a crearlas. En otras bases debe ejecutarse la migración. El código anterior de producción no lee las referencias nuevas: **subir el ajuste antes de crear las programaciones restantes o liquidar**. Los nuevos registros del libro no son por sí solos programaciones TNL.

Se conservó una diferencia de disfrute fuera del alcance de esta carga: Ávila Aroca María Doris ya estaba programada hasta el **08/01/2027**, mientras la imagen indica **13/01/2027**. Solo se fijó su período causado 17/08/2026–03/06/2027; no se cambiaron sus días o programación.

Validación local: **107 pruebas, 2.507 aserciones** correctas, sintaxis PHP y `git diff --check`. Adicionalmente se contrastaron los 26 registros leídos de producción con el método real del código local, sin liquidar nómina ni conectarse a producción durante esa prueba. Soportes privados, preimagen, plan, simulación y confirmación: `/home/ing_adalberto/.local/state/appsiel/libro-vacaciones-20261216/`. No se hicieron commits ni se desplegó código.
