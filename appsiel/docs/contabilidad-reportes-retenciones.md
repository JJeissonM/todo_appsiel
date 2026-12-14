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

El origen principal es `contab_registros_retenciones`. La migración agrega empresa,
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

Para incluir contabilizaciones manuales y de nómina, el informe también consulta
las cuentas de compras/ventas/devoluciones asociadas al catálogo de retenciones.
Excluye el asiento si el mismo documento, naturaleza y cuenta ya está soportado
por el auxiliar. Los asientos sin auxiliar mantienen el importe retenido y marcan
la base como desconocida, sin derivarla de una tarifa supuesta. Si varias
retenciones comparten una cuenta, sólo reutiliza la clasificación cuando todas
coinciden; en otro caso exige revisión. Las cuentas de retenciones deben estar
asociadas al catálogo para reconocer estos movimientos. Se excluyen los documentos
anulados aunque su registro auxiliar siga activo.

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
casillas, redondeo, devoluciones, asientos sin base, configuración anual, permisos,
registro idempotente, Excel y aislamiento del PDF. También se verificó la generación
real de PDF en el entorno local y la suite transaccional de ReteICA de Compras.

## Corrección de históricos sin clasificación anual

Cuando no existe configuración anual, el impuesto se reconoce por la categoría
(`RTEFTE`, `ReteICA`, `ReteIVA`) y las cuentas tributarias del plan de la empresa.
Los conceptos inequívocos de las descripciones (honorarios, salarios, compras,
servicios, arrendamientos, etc.) sirven como clasificación de apoyo y se señalan
para validación. Una configuración anual explícita siempre prevalece; un conflicto
entre categoría y cuenta permanece sin clasificar. No se deducen bases de tarifas.

El reconocimiento de movimientos incluye las cuentas 2365/2367/2368 aunque no
estén asociadas a una retención del catálogo, por ejemplo la 236505 de nómina.
El beneficiario se conserva por asiento cuando el documento de nómina es colectivo.
Los débitos de pago de la obligación a la DIAN se excluyen de las retenciones
practicadas. Sólo una clasificación explícita de devolución permite usar el débito
como ajuste de la retención. Las cuentas de proveedores asociadas por error al
catálogo no se consideran cuentas tributarias para agregar asientos sin auxiliar;
el registro explícito de retención conserva sus valores originales.

Validación de solo lectura en `u883985631_colegiobilingu`, empresa 1,
2026-10-01 a 2026-10-31, practicadas, Fuente: la consulta corregida recuperó
**99 registros por $27.132.409,08**, incluidos **5 de nómina por $4.506.475,00**.
Catorce registros necesitan confirmar la naturaleza del tercero; las bases de los
asientos sin auxiliar siguen pendientes. No se crearon clasificaciones fiscales
ni se alteraron movimientos o valores de la base de producción.

El auxiliar contable muestra también pagos de obligaciones y puede contener
contabilizaciones que difieran de los auxiliares de retención. Por ello, la suma
neta de todos los movimientos del grupo 2365 no sustituye al valor de las
retenciones practicadas del período. Deben conciliarse las diferencias de origen;
no se suman nuevamente asientos de documentos ya soportados por el auxiliar.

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
al empleado y la línea de origen. El reporte fiscal recupera al empleado desde
esa línea, validando documento y empresa, en lugar de atribuir la retención al
acreedor DIAN. El caché de trazabilidad diferencia las líneas de un mismo
comprobante colectivo. Los asientos históricos sin esa referencia conservan su
resolución anterior. No requiere migración ni modifica documentos ya contabilizados.

Validación local: **20 pruebas focalizadas, 176 aserciones**, con SQLite en memoria:

```bash
php vendor/phpunit/phpunit/phpunit --no-configuration \
  --bootstrap tests/integration/isolated_flow_bootstrap.php \
  tests/Nomina/ContabilizacionRetencionesLaboralesTest.php
php vendor/phpunit/phpunit/phpunit --no-configuration \
  --bootstrap tests/integration/isolated_flow_bootstrap.php \
  --filter 'test_(?!reporte_estandar|pdf_estandar|no_permite)' \
  tests/Contabilidad/RetencionesReportTest.php
```

La suite nueva verifica contabilización y CxP balanceadas para cinco empleados,
conceptos manuales/automáticos y dos grupos, previsualización, tercero DIAN
inválido/inactivo/ajeno, reintegros, ausencia de retención, equivalencia de débito,
trazabilidad ajena, bloqueo de doble contabilización y rollback/reintento ante un
fallo de CxP. Las trece regresiones del reporte incluyen históricos, separación
de empresas, anulaciones, clasificación, pagos y conservación de importes.

En esta sesión se usó PHP 8.3 portátil, con compatibilidad temporal de `each()` y
Carbon fuera del repositorio, sin cambiar `vendor/`. El intento de ejecutar el
archivo completo de reportes encontró incompatibilidades del entorno de pruebas
antiguo: la prueba de exportación no puede escribir las vistas compiladas en
`storage/framework/views` por permisos locales; Mockery falla al generar el
doble de la prueba PDF bajo PHP 8.3. Las pruebas de exportación,
PDF y permiso quedaron fuera de las veinte pruebas focalizadas indicadas; no se
afirma que la suite completa pase. El bootstrap aislado registra ahora el
proveedor de hashing que requiere la autenticación simulada.

Esta implementación quedó en el repositorio local; no se desplegó ni se
modificaron datos de producción durante el desarrollo de este cambio.
