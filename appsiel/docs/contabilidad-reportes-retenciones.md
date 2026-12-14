# Reportes contables de retenciones

## Acceso y operación

Contabilidad → Reportes → **Retenciones: Fuente, ICA e IVA**. El formulario usa
`vista_reporte` y publica a `POST contab_reporte_retenciones`. La migración registra
el reporte sin depender de un ID fijo, sus campos y dos permisos:
`contab_reporte_retenciones` y `contab_configurar_retenciones`. Los administradores
reciben los permisos; los demás usuarios los reciben mediante la administración de roles.

1. El reporte reconoce categorías y cuentas contables identificables de los datos
   históricos. En **Clasificación fiscal por año**, confirme cada retención a Fuente, ICA o IVA y
   a su concepto. Para ICA registre municipio DANE y actividad; use una retención
   por municipio y tarifa. Esta configuración pertenece a la empresa y al año.
2. Seleccione fechas, impuesto, practicadas/sufridas y presentación. Puede filtrar
   tercero, naturaleza jurídica, retención, concepto, municipio y tarifa porcentual.
3. Seleccione **Detalla tercero**: **Sí** conserva el detalle de la presentación
   elegida; **No** muestra únicamente el consolidado fiscal y las casillas, sin
   identificar terceros. Los totales se conservan en ambas opciones.
4. Genere el informe. Excel incluye las tablas visibles mediante `data-excel-export`.
   PDF usa el botón habitual, con orientación horizontal inicial. El contenido del
   PDF está aislado por empresa, usuario y reporte y caduca a las dos horas.
5. Revise las observaciones antes de preparar la declaración. Los registros sin
   clasificación conservan sus valores y no reciben casillas fiscales inventadas.

## Presentaciones y cálculos

- Resumen por mes, impuesto, concepto, persona y jurisdicción, con base y retención.
- Acumulado por tercero y tarifa. ICA muestra porcentaje y equivalente por mil;
  el sistema almacena sus tarifas en porcentaje (0,414 % = 4,14 ‰).
- Detalle por documento con enlaces, certificado y observaciones.
- Casillas del formulario 350: bases y retenciones de personas naturales y jurídicas,
  IVA a responsables y no residentes, devoluciones y totales clasificados 130/134.
  Se acumula cada casilla mensual antes de aproximarla a miles. Las devoluciones
  se presentan con signo negativo en los netos y positivas en casillas 129/133.

Referencia verificada: [Formulario 350 de 2026, DIAN](https://www.dian.gov.co/atencionciudadano/formulariosinstructivos/Formularios/2026/Formulario_350_2026.pdf).
La estructura validada es 2026; otros años conservan los auxiliares y señalan que
las casillas requieren validación. El informe apoya la preparación: no presenta
la declaración ni produce un archivo de carga de la DIAN. Autorretenedores,
Timbre, anexos de pagos al exterior, sanciones y ajustes de períodos anteriores
requieren su tratamiento específico. ReteICA se declara ante la autoridad
territorial; su jurisdicción no se deduce del domicilio del tercero.

Las bases sumadas por retención no equivalen al valor total de compras. Las
retenciones sufridas nunca se imputan como obligaciones practicadas del 350.

## Fuentes, trazabilidad y datos históricos

El origen exclusivo es `contab_registros_retenciones`. La migración agrega empresa,
fecha, tercero, naturaleza del tercero y referencia de documento, sin cambiar
bases ni valores retenidos. Los registros nuevos reciben esos datos al crearse.
La naturaleza histórica recuperada corresponde al catálogo existente al recuperar
la información y debe revisarse si hubo cambios en el tercero.

La reconstrucción usa la línea de compra cuando existe. En los demás casos exige
un único encabezado compatible con transacción, tipo y consecutivo, y empresa si
se conoce. Nunca resuelve una coincidencia entre varias empresas por aproximación.

```bash
php artisan contab:reconstruir-retenciones
```

El comando es repetible y muestra recuperados y pendientes. Los registros que no
puedan asignarse a una empresa/fecha quedan pendientes de conciliación y no se
atribuyen a una compañía arbitraria. Se pueden conciliar documentando los campos
de trazabilidad y ejecutar nuevamente el comando; no hay una atribución masiva
automática por fecha de creación ni fecha del certificado.

El informe incluye únicamente los registros activos de
`contab_registros_retenciones` que cumplan los filtros de empresa, fechas,
naturaleza y demás criterios. Los asientos contables manuales, de compras o de
nómina y las CxP no agregan filas, bases ni importes al informe por sí solos.
La clasificación por cuentas se utiliza para clasificar el registro auxiliar,
no para incorporar movimientos de `contab_movimientos`. Se excluyen los documentos
anulados aunque su registro auxiliar siga activo. Un registro de retención
inactivo, anulado o eliminado no se recupera desde el asiento contable.

## Instalación y comprobación

Migraciones:

- `2026_11_13_000003_add_retention_reporting_trace`
- `2026_11_13_000004_register_retention_reports`
- `2026_11_13_000005_add_retention_report_third_party_detail_filter`

El despliegue utiliza el procedimiento habitual `php artisan migrate --force`.
En el entorno local se aplicaron únicamente las migraciones de este reporte. No se
aplicaron las otras migraciones pendientes de Compras y Ventas.

Pruebas principales: `tests/Contabilidad/RetencionesReportTest.php` y
`tests/Contabilidad/RegistroReporteRetencionesTest.php`. Cubren separación de
empresas, reconstrucción ambigua, períodos, anulaciones, filtros, naturaleza,
casillas, redondeo, devoluciones, exclusión de asientos sin registro, configuración anual, permisos,
registro idempotente, Excel y aislamiento del PDF. También se verificó la generación
real de PDF en el entorno local y la suite transaccional de ReteICA de Compras.

## Corrección de históricos sin clasificación anual

Cuando no existe configuración anual, el impuesto se reconoce por la categoría
(`RTEFTE`, `ReteICA`, `ReteIVA`) y las cuentas tributarias del plan de la empresa.
Los conceptos inequívocos de las descripciones (honorarios, salarios, compras,
servicios, arrendamientos, etc.) sirven como clasificación de apoyo y se señalan
para validación. Una configuración anual explícita siempre prevalece; un conflicto
entre categoría y cuenta permanece sin clasificar. No se deducen bases de tarifas.

Los movimientos en cuentas 2365/2367/2368 no son una fuente complementaria del
reporte. Un cambio histórico de cuenta en el catálogo no vuelve a sumar una
retención: el registro auxiliar se procesa una sola vez. Las validaciones
anteriores que incluían nómina sin auxiliar ya no representan el criterio vigente.

El auxiliar contable muestra también pagos y deudas registradas en esas cuentas;
sus créditos o saldos pueden diferir del reporte. Las diferencias deben
conciliarse con los registros auxiliares de retenciones.

## Retenciones laborales contabilizadas a DIAN

La contabilización de documentos de nómina reconoce las deducciones con código
DIAN `RETENCION_FUENTE`, tanto automáticas como manuales. Para importes distintos
de cero, conserva la cuenta contable de la equivalencia y genera el crédito y su
CxP pendiente al tercero configurado en `contabilidad.tercero_dian_id`, aunque la
equivalencia anterior estuviera configurada como causación al empleado. La regla
se aplica al documento sin reescribir las equivalencias persistidas.

El tercero debe existir, estar activo y pertenecer a la empresa del documento.
Si falta o la equivalencia no es de crédito, la previsualización muestra el error
y se impide contabilizar. Los reintegros de retención registrados como devengos y
las otras deducciones conservan su equivalencia; las líneas de importe cero no
requieren DIAN ni generan obligaciones. No se altera el cálculo del neto salarial.

Cada crédito de retención nuevo guarda el ID de `nom_doc_registros` en
`id_registro_doc_tipo_transaccion`. El detalle del asiento y de la CxP identifica
al empleado y la línea de origen. En la misma transacción se crea un registro
activo de `contab_registros_retenciones` por deducción, con el empleado como
retenido y la nómina como documento de origen. La CxP y el asiento conservan a
DIAN como acreedor. La trazabilidad valida empresa, documento y línea de nómina.

El servicio `RetencionesLaboralesService` utiliza la categoría `RTEFTE` y crea,
si falta, el concepto `NOM_RETEFTE` («Retenciones laborales») para la cuenta de la
equivalencia. Serializa esa creación bloqueando la cuenta, y bloquea el documento
durante su contabilización. Un auxiliar activo previo impide recontabilizar sin
conciliarlo. La tasa cero del concepto de catálogo representa una tarifa
variable/no documentada, no una exención.

La nómina persistida conserva el valor descontado, pero no guarda la base
tributaria depurada ni la tarifa histórica. Por ello no se reconstruyen a partir
del salario o del descuento. Los campos numéricos obligatorios de base y tarifa
se guardan en cero con indicadores explícitos `base_pendiente` y
`tarifa_pendiente` en el detalle JSON, junto a `origen = nomina` y
`nom_doc_registro_id`. El reporte muestra «Pendiente», agrega una observación,
conserva el valor retenido y excluye la base desconocida de las casillas de
bases. Una tarifa pendiente no se selecciona como tarifa fiscal cero. El
indicador de base pendiente se conserva también al agrupar varias retenciones.

El retiro de contabilización verifica abonos de CxP y CxC y valores pagados antes
de borrar movimientos. Dentro de una única transacción retira los movimientos,
anula los auxiliares de retención activos del comprobante y devuelve el documento
a estado `Activo`. Ante un fallo se revierten todos los cambios. Los registros
anulados conservan su trazabilidad; una recontabilización crea nuevos auxiliares
activos sin sumar los anteriores. El alcance utiliza empresa, transacción, tipo
documental y consecutivo, conservando los comprobantes de otras empresas.

No requiere migración. El reporte sigue tomando exclusivamente registros de
`contab_registros_retenciones`.

Validación local: **29 pruebas focalizadas, 282 aserciones**, con SQLite en memoria:

```bash
php vendor/phpunit/phpunit/phpunit --no-configuration \
  --bootstrap tests/integration/isolated_flow_bootstrap.php \
  tests/Nomina/ContabilizacionRetencionesLaboralesTest.php
php vendor/phpunit/phpunit/phpunit --no-configuration \
  --bootstrap tests/integration/isolated_flow_bootstrap.php \
  --filter 'test_(?!pdf_estandar|no_permite)' \
  tests/Contabilidad/RetencionesReportTest.php
```

Se comprobaron creación y clasificación del auxiliar por empleado, catálogo
único por cuenta, CxP, neto salarial, bases/tarifas pendientes y HTML renderizado,
exclusión de movimientos sin auxiliar, abonos que bloquean el retiro, retiro y
recontabilización, separación de empresas y rollback por fallos de creación o
retiro. También se verificaron sintaxis PHP y `git diff --check`.

Se usó PHP 8.3 portátil con compatibilidad temporal para `each()` y Carbon,
y directorios temporales de vistas compiladas, fuera del repositorio. No se
modificó `vendor/`. Las pruebas de PDF y permiso de la suite de reportes no están
incluidas en las 29 pruebas; no se afirma que toda la suite del proyecto pase.

El código quedó local, pendiente de despliegue. La regularización autorizada de
NM 373 sí se aplicó a producción: cinco auxiliares, IDs 439–443, por $4.506.475,
y concepto de catálogo 53. Bases y tarifas pendientes de soporte. Los datos y
la conciliación posterior están documentados en
`docs/auditorias/colegio-bilingue-retenciones-noviembre-2026.md` del repositorio.
