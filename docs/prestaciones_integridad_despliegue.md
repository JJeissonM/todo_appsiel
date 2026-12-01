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
- Se reconoce `liquidacion_contrato` como terminación cuando existe soporte estructurado en `nom_prestaciones_liquidadas`. Si un documento migrado carece de ese soporte, la generación se detiene con el contrato/documento que requiere homologación. No se crea un cierre supuesto.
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
2. Revisar el soporte estructurado de la liquidación migrada de junio y los conceptos manuales de pagos. La generación informará qué contrato/documento impide continuar.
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
