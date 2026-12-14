# Colegio Bilingüe: conciliación de retenciones de noviembre de 2026

Revisión del 14 de diciembre de 2026 en `u883985631_colegiobilingu`, empresa 1, fechas del 1 al 30 de noviembre de 2026 inclusive. Consultas directas a producción en transacciones `START TRANSACTION READ ONLY`, cerradas mediante `ROLLBACK`. Sin cambios de datos, configuración, esquema ni código de aplicación.

## Conciliación comprobada

Los créditos se presentan como valores positivos para facilitar la comparación; `contab_movimientos.valor_credito` los almacena negativos.

| Componente | Valor |
| --- | ---: |
| CxP DIAN, 61 movimientos pendientes, sin abonos | $19.982.181,73 |
| Retenciones laborales NM 373, cinco empleados | $4.506.475,00 |
| Retenciones respaldadas por auxiliar de compras y nómina | **$24.488.656,73** |
| Crédito de proveedor CC 22981 en 236525 | $1.100.000,00 |
| Crédito de proveedor CC 23037 en 236525 | $532.040,00 |
| Créditos contables del grupo 68 | **$26.120.696,73** |

La suma de los 62 registros activos de retenciones de compras Fuente es exactamente $19.982.181,73. Los 62 créditos a nombre de DIAN suman el mismo importe. La comparación agrupada por empresa, transacción, tipo documental y consecutivo no encontró diferencias entre estos créditos y sus CxP; algunas líneas se agrupan en una misma CxP.

El reporte de retenciones se reconstruye así:

| Componente | Valor |
| --- | ---: |
| Auxiliar de retenciones de compras | $19.982.181,73 |
| Asientos de nómina agregados | $4.506.475,00 |
| Crédito de proveedor CC 22981 interpretado como retención | $1.100.000,00 |
| Nueve retenciones de compras agregadas otra vez como asientos | $934.095,55 |
| Total del reporte antes de aproximación a miles | **$26.522.752,28** |
| Total mostrado aproximado a miles | **$26.523.000** |

Por tanto, la diferencia exacta reporte menos créditos es **$402.055,55 = $934.095,55 − $532.040,00**. El redondeo del reporte agrega $247,72; la presentación del auxiliar a pesos agrega $0,27. El redondeo no explica el descuadre.

$24.488.656,73 es el importe conciliado entre los auxiliares de retenciones y las deducciones de nómina revisados. No equivale a una validación tributaria de bases, tarifas o clasificación fiscal de cada operación.

## Doble conteo en el reporte

`AsientosRetenciones::obtener()` excluye un asiento cuando encuentra un registro de retención del mismo documento cuya cuenta coincide con la cuenta configurada **actualmente** en `contab_retenciones.cta_compras_id` o `cta_compras_devol_id`.

La retención 47, COMPRA DE MERCANCIA, apunta actualmente a la cuenta id 166, código 236540. En nueve documentos los movimientos están en la cuenta id 167, código 23654001. El auxiliar ya contiene las retenciones, pero el `NOT EXISTS` no reconoce la coincidencia y agrega de nuevo los créditos:

| Documento | Registro de retención | Movimiento contable | Valor duplicado |
| --- | ---: | ---: | ---: |
| CC 23046 | 310 | 34524 | $46.049,55 |
| CC 23036 | 293 | 25208 | $145.000,00 |
| CC 23039 | 296 | 25217 | $45.000,00 |
| CC 23041 | 300 | 25509 | $261.625,00 |
| CC 23050 | 316 | 34538 | $147.500,00 |
| CC 23063 | 326 | 34578 | $54.171,00 |
| CC 23059 | 323 | 34567 | $52.500,00 |
| CC 23064 | 328 | 34584 | $75.000,00 |
| CC 23067 | 334 | 34659 | $107.250,00 |
| Total | | | **$934.095,55** |

No se inspeccionó un historial de cambios de configuración: se comprobó la diferencia entre las cuentas actuales del catálogo y las cuentas persistidas en los movimientos. Cambiar globalmente la cuenta de la retención 47 no resuelve la identificación histórica: existen también créditos genuinos en 236540. La corrección debe reconocer la trazabilidad de la misma retención sin ocultar otros créditos del documento ni duplicar movimientos por cambios de cuenta.

## Deudas con proveedores registradas en retenciones

Los proveedores de estos dos documentos pertenecen actualmente a la clase 29, `236525 - SERVICIOS`, cuya cuenta por pagar es id 162, código 236525. Los encabezados tienen `cta_x_pagar_id = NULL`; el código local resuelve la cuenta desde la clase de proveedor.

- **CC 22981**, encabezado 824: gasto por clases de baloncesto de $1.100.000. Movimiento 25081 acredita 236525 al proveedor, tercero 2228. No tiene registro auxiliar de retención. La CxP 1896 por $1.100.000 está pagada. CE 18391 debita la misma cuenta al proveedor por ese importe. El reporte interpreta el crédito del documento como una retención de servicios al no tener auxiliar que lo excluya.
- **CC 23037**, encabezado 880: gasto de transporte de $566.000. Movimiento 25211 acredita $532.040 a 236525 al proveedor, tercero 2151. Movimiento 25212 acredita $33.960 a DIAN: esta es la retención soportada por el registro 295, con base $566.000 y tarifa almacenada del 6 %. La CxP 1970 del proveedor está pagada; CE 18400 debita 236525 por $532.040. La CxP 1971 de DIAN está pendiente por $33.960. El reporte incluye solamente el auxiliar de $33.960 y omite ambos asientos por coincidencia de documento y cuenta; el auxiliar contable muestra ambos créditos.

La clasificación actual explica cómo se selecciona la cuenta en el código revisado; no se inspeccionaron logs ni el código desplegado para reconstruir la ejecución original. Para corregir los datos deben revisarse tanto la causación como el pago, porque los importes de los proveedores ya tienen contrapartida de débito. Cambiar únicamente los créditos dejaría saldos trasladados entre cuentas.

## Retenciones de empleados sin CxP DIAN

Documento **NM 373**, encabezado 2304, fecha 30 de noviembre, estado `Contabilizado`. Los cinco registros de nómina del concepto 69 coinciden con los créditos de 236505:

| Tercero empleado | Movimiento contable | Retención |
| ---: | ---: | ---: |
| 383 | 35505 | $630.000,00 |
| 414 | 35558 | $2.117.725,00 |
| 427 | 35593 | $420.000,00 |
| 476 | 35639 | $393.750,00 |
| 2110 | 35779 | $945.000,00 |
| Total | | **$4.506.475,00** |

No existe CxP a DIAN (tercero 2162, identificación 800197268) para NM 373.

La equivalencia 58 del concepto 69, grupo de empleados 1, está configurada con `tipo_causacion = causacion`, `tercero_movimiento = empleado`, `core_tercero_id = 0`, cuenta 159 y movimiento crédito. Es consistente con los asientos observados: el servicio toma el empleado y solo crea CxP cuando el tipo es `crear_cxp`. Las equivalencias 59, 496 y 497 de los conceptos 69/70 para los grupos 1/2 presentan también causación al empleado; deben revisarse para períodos futuros. El concepto 52 es un reintegro por mayor retención y requiere tratamiento separado.

Para generar la obligación de las deducciones a nombre de DIAN, la configuración disponible admite `tercero_especifico`, tercero 2162, y `crear_cxp`. Cambiarla no corrige NM 373 ya contabilizada. La reparación histórica debe evitar duplicar el crédito existente y conservar el detalle por empleado en nómina y en el reporte fiscal. El reporte actual recupera el beneficiario de nómina desde el tercero del asiento, por lo que trasladarlo a DIAN exige revisar también esa trazabilidad.

## Alcance y siguientes correcciones

1. Corregir la conciliación de asientos con auxiliares para reconocer las nueve retenciones históricas sin depender exclusivamente de la cuenta actual del catálogo.
2. Revisar la clase de proveedores 29 y reclasificar las causaciones y pagos identificados a la cuenta de proveedores que corresponda.
3. Configurar las deducciones laborales para generar CxP DIAN y preparar la reparación de NM 373 conservando el beneficiario retenido y el balance contable.
4. Repetir la comparación por documento y los totales después de cualquier intervención.

La investigación usa el código local para explicar el comportamiento y consultas directas para acreditar los datos de producción. No se ejecutaron los endpoints HTTP autenticados ni se comparó el código desplegado con el repositorio. No se aplicaron las correcciones propuestas.

## Intervención posterior autorizada: creación de CxP DIAN

El 14 de diciembre de 2026, después de la revisión anterior, el usuario autorizó expresamente: «si crea los registros de cxp». Se crearon únicamente las cinco obligaciones faltantes de NM 373 a nombre de DIAN, tercero 2162. Estado: **COMMITTED**, confirmado desde una conexión independiente en transacción de solo lectura.

| CxP creada | Empleado de origen | Valor documento y saldo pendiente |
| ---: | ---: | ---: |
| 4232 | 383 | $630.000,00 |
| 4233 | 414 | $2.117.725,00 |
| 4234 | 427 | $420.000,00 |
| 4235 | 476 | $393.750,00 |
| 4236 | 2110 | $945.000,00 |
| Total | | **$4.506.475,00** |

Los cinco registros tienen estado `Pendiente`, valor pagado cero, fecha y vencimiento 2026-11-30, siguiendo las fechas del documento de nómina y el comportamiento del servicio de contabilización. Este vencimiento reproduce el del documento; no se calculó un plazo tributario. Cada detalle identifica el empleado, registro de nómina y movimiento contable de origen.

Antes de insertar se bloquearon el encabezado, los cinco movimientos de retención y las CxP del documento; se verificaron los valores contra los registros de nómina, la identidad de DIAN, la ausencia de CxP DIAN previas, el motor transaccional y la ausencia de triggers en CxP. Se comprobó dentro de la transacción y desde una nueva conexión que las CxP preexistentes y los cinco créditos contables permanecen iguales. También se comprobó dentro de la transacción que el número y totales de movimientos contables del documento permanecen iguales.

Esta intervención no trasladó los créditos contables del empleado a DIAN, no cambió equivalencias contables ni corrigió los otros problemas del reporte. Las CxP salariales pagadas se conservaron. Los datos anteriores, registros insertados y verificación están en `/home/ing_adalberto/.local/state/appsiel-audits/cxp-dian-nm373-20261214-074434/`, con acceso privado del usuario local. El script ejecutado es `/tmp/retenciones-audit/crear_cxp_dian_nm373.py`; rechaza insertar si ya existen CxP DIAN para ese documento.

## Nueva conciliación después de crear las CxP y restringir el origen del reporte

Reconsulta de producción del 14 de diciembre de 2026, empresa 1, fechas 2026-11-01 a 2026-11-30 inclusive, practicadas, Fuente. Todas las consultas se ejecutaron en transacciones de solo lectura cerradas con `ROLLBACK`. Se comparó el origen de datos del reporte con las CxP; no se ejecutó el endpoint HTTP ni se verificó la versión desplegada.

| Origen | Registros | Importe |
| --- | ---: | ---: |
| Retenciones Fuente activas en `contab_registros_retenciones` | 62, de 61 documentos de compras | $19.982.181,73 |
| CxP DIAN de compras | 61 | $19.982.181,73 |
| CxP DIAN de NM 373, IDs 4232–4236 | 5 | $4.506.475,00 |
| Total CxP DIAN de noviembre | 66 | $24.488.656,73 |
| Diferencia CxP menos origen del reporte Fuente | | **$4.506.475,00** |

Todas las CxP DIAN consultadas siguen pendientes, sin pagos. Los 62 registros de retención activos de Fuente tienen encabezados de compras existentes, de la empresa 1 y no anulados. No existe configuración fiscal anual de retenciones para la empresa 1 en 2026; se comprobó la clasificación Fuente por las cuentas del grupo 68.

La comparación agrupada por empresa, transacción, tipo documental y consecutivo, incluyendo documentos presentes en cualquiera de las dos fuentes, arrojó **una sola diferencia: NM 373**, transacción 14, tipo documental 21. Sus cinco CxP suman $4.506.475 y no hay ningún registro en `contab_registros_retenciones` para ese comprobante, ni siquiera sin fecha o con otro estado.

Con el criterio solicitado de incluir exclusivamente registros de `contab_registros_retenciones`, las retenciones laborales no aparecen en el reporte hasta que tengan su registro auxiliar. No hay diferencias monetarias por documento entre el auxiliar Fuente de compras y sus CxP DIAN. El distinto número de registros (62 frente a 61) se explica por la agrupación de líneas dentro de los documentos.

Esta revisión no insertó registros auxiliares ni modificó CxP, movimientos contables o configuración.

## Regularización autorizada de los auxiliares laborales de noviembre

El usuario autorizó crear en producción los registros de retención de empleados de noviembre en `contab_registros_retenciones`. Se ejecutó el 14 de diciembre de 2026 en `u883985631_colegiobilingu`, empresa 1. Estado: **COMMITTED y confirmado desde una conexión independiente**.

Se creó el concepto de catálogo **53**, `NOM_RETEFTE`, «Retenciones laborales», categoría RTEFTE id 3, cuenta de compras/devoluciones 159 (236505). Es un catálogo para retenciones laborales de tarifa variable; su tasa cero no representa una exención. No existía un concepto de retención asociado a esa cuenta.

| Auxiliar creado | Línea de nómina | Tercero retenido | Valor |
| ---: | ---: | ---: | ---: |
| 439 | 539012 | 414 | $2.117.725,00 |
| 440 | 539038 | 427 | $420.000,00 |
| 441 | 539088 | 2110 | $945.000,00 |
| 442 | 539093 | 383 | $630.000,00 |
| 443 | 539165 | 476 | $393.750,00 |
| Total | | | **$4.506.475,00** |

Todos son retenciones practicadas activas, fecha 2026-11-30, con documento `nom_doc_encabezados`, id 2304 (NM 373), y naturaleza del retenido `natural`. El retenido es el empleado, no DIAN. El detalle JSON identifica la línea, concepto de nómina, asiento contable y CxP que soportan cada valor.

La nómina y las cuotas originales no contienen una base depurada ni una tarifa documentada; no hay parámetros históricos de Retefuente para esos cinco contratos. Se conservaron los importes reales y se marcaron base y tarifa pendientes en el detalle. Los campos numéricos obligatorios se guardaron en cero como soporte de almacenamiento, sin considerarlos bases o tarifas fiscales verificadas. El código local del reporte muestra estos datos como «Pendiente» y conserva la observación.

La operación bloqueó encabezado, líneas de nómina, movimientos y cuenta; comprobó la ausencia de auxiliares previos, los cinco descuentos, sus asientos y CxP, la identidad de los retenidos, el motor transaccional y la ausencia de triggers en las tablas de escritura. No alteró registros de nómina, CxP ni asientos. Se verificó su conservación antes de confirmar y desde una conexión nueva.

Después de la operación hay **67 auxiliares Fuente activos por $24.488.656,73**, frente a **66 CxP DIAN por $24.488.656,73** para noviembre. La comparación agrupada por transacción, tipo documental y consecutivo, incluyendo documentos presentes en cualquiera de las dos fuentes, arroja **cero diferencias mayores a un centavo**. La diferencia de cantidades corresponde a agrupación de líneas.

Respaldo privado y resultados: `/home/ing_adalberto/.local/state/appsiel-audits/retenciones-nm373-20261214-081353/`. Script ejecutado: `/tmp/retenciones-audit/crear_auxiliar_nm373.py`. El script rechaza volver a insertar si existen auxiliares del documento. No se ejecutó un retiro ni una recontabilización de NM 373 en producción; la integración de creación/retiro quedó implementada y probada localmente, pendiente de despliegue.
