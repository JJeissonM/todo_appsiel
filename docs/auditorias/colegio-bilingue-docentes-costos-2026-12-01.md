# Colegio Bilingüe: equivalencias y reclasificación de DOCENTES a costos

Ejecutado el **1 de diciembre de 2026** en producción, base `u883985631_colegiobilingu`, empresa 1. Estado final: **COMMITTED y verificado mediante una conexión nueva de solo lectura**.

## Resultado

- Se crearon **165 equivalencias contables** para DOCENTES, grupo 2: las 161 de ADMINISTRACIÓN y cuatro reglas generales de conceptos que completan su configuración efectiva. Para el concepto 112 se priorizó la regla específica de ADMINISTRACIÓN frente a la general, igual que el sistema.
- Se crearon los **cuatro parámetros de prestaciones sociales** de DOCENTES, con las mismas bases y opciones de ADMINISTRACIÓN, débito a costos y crédito a los pasivos correspondientes.
- Se reclasificaron **2.017 movimientos de 2026**, por **$1.328.902.997,57**, de clase 5 a clase 6, vinculados a **146 contratos** del grupo DOCENTES. Se actualizaron también **1.372 líneas de documento** relacionadas.
- Se creó `61600518 — OTROS COSTOS DE PERSONAL DOCENTE`, ID 453, para reembolsos y auxilios genéricos que no tienen una cuenta específica en el catálogo. Se tomó su clasificación de la cuenta existente `61600508`, clase 6, grupo contable 128.

La nómina aporta 645 movimientos, por $1.042.292.778,57; las provisiones aportan 1.372 movimientos, por $286.610.219. Los cambios alcanzan 14 documentos. Los valores monetarios originales, fechas, terceros, documentos, contratos y consolidados permanecen iguales. Las cuentas de pasivo de los movimientos existentes tampoco se modificaron.

## Reclasificación realizada

| Cuenta anterior | Cuenta de costos | Concepto | Movimientos | Importe COP |
| --- | --- | --- | ---: | ---: |
| 510506 | 61600501 | Sueldos docentes | 339 | 979.188.131,00 |
| 510506 | 61600516 | Incapacidades docentes | 16 | 7.507.294,00 |
| 510515 | 61600503 | Horas extras | 1 | 246.428,57 |
| 510527 | 61600502 | Transporte docentes | 225 | 49.503.475,00 |
| 510530 | 61600504 | Provisión cesantías | 343 | 113.539.812,00 |
| 510533 | 61600505 | Provisión intereses de cesantías | 343 | 5.554.187,00 |
| 510536 | 61600506 | Provisión prima | 343 | 113.539.812,00 |
| 510539 | 61600507 | Provisión vacaciones | 343 | 53.976.408,00 |
| 519595 | 61600518 | Reembolsos y otros costos de personal | 64 | 5.847.450,00 |
| **Total** | | | **2.017** | **1.328.902.997,57** |

El movimiento de horas extras conserva su precisión original, $246.428,57142857. El cuadro presenta importes redondeados a dos decimales; no se redondearon los valores guardados en producción.

Los parámetros de prestaciones, IDs 9 a 12, quedaron así:

| Prestación | Cuenta débito | Cuenta crédito |
| --- | --- | --- |
| Vacaciones | 61600507 | 261020 |
| Prima de servicios | 61600506 | 261015 |
| Cesantías | 61600504 | 261005 |
| Intereses de cesantías | 61600505 | 261010 |

Las equivalencias de liquidaciones que ya usaban pasivos, descuentos, ingresos u otras clases conservaron sus cuentas. Para equivalencias de gastos se utilizaron las cuentas existentes de sueldos, transporte, extras, incapacidades, becas, indemnizaciones y pasantes según el concepto; los gastos genéricos se asignaron a `61600518`.

## Identificación de los contratos y límites del alcance

El respaldo contiene 1.206 contratos históricos asignados al grupo 2. Se revisaron 7.180 registros de nómina de 2026 y 21.207 movimientos contables del año.

Para nómina se relacionó el movimiento con el documento de nómina, el tercero, la cuenta de ADMINISTRACIÓN y el importe del concepto. Para documentos importados de biaBLE, cuya numeración difiere de la nómina migrada, se utilizó el mismo mes, tercero, cuenta e importe. Tres movimientos requirieron correspondencia por la cuenta o suma de registros; sus registros de soporte se guardaron en el plan.

Las provisiones de enero a mayo se vincularon al contrato explícito en `detalle_operacion` y se verificó su grupo actual. Esto permitió distinguir contratos de ADMINISTRACIÓN y DOCENTES pertenecientes a una misma persona.

Se conservaron 43 movimientos de nómina y 112 de provisiones cuyos terceros también tienen contratos docentes, pero que corresponden a contratos de ADMINISTRACIÓN. Se conservaron asimismo 14 movimientos de compras o pagos ajenos a nómina asociados a terceros con contratos docentes. La condición de proveedor y la condición de empleado se trataron según el documento de origen; la sola identidad del tercero no se utilizó para convertir una compra en costo de personal. El detalle de las exclusiones consta en el plan privado.

La reclasificación no recalcula prestaciones ni concilia diferencias de acumulados de mayo descritas en el informe de regularización anterior.

## Integridad, prueba y verificación

Se respaldó el estado anterior completo de movimientos de 2026, registros y documentos de nómina, documentos y líneas contables, contratos, grupos, cuentas, equivalencias, parámetros y consolidados. Las tablas modificadas son InnoDB. Se utilizó una transacción con bloqueo de las filas afectadas y una marca de auditoría: `Reclasificacion docentes 2026 20261201`.

La prueba transaccional terminó con `ROLLBACK`; la carga definitiva terminó con `COMMIT`. La comparación completa comprobó que solo cambiaron las cuentas y los campos de auditoría de las filas incluidas en el plan. Los importes y saldos por documento permanecieron exactamente iguales.

Dos inconsistencias se resolvieron durante la ejecución:

1. Las equivalencias originales contienen 161 referencias auxiliares a `core_tercero_id=0`, incompatibles con la llave foránea vigente. En las copias se utilizó el tercero de la empresa, ID 2121, conservando el criterio `empleado` o `entidad_relacionada`. Las reglas con `tercero_especifico` conservaron su tercero. La primera prueba con la referencia cero se revirtió.
2. La verificación independiente detectó que el plan inicial había omitido la cuenta crédito de los nuevos parámetros, que la base había completado con cero. Se corrigieron los cuatro parámetros en una segunda transacción confirmada, utilizando las cuentas crédito de ADMINISTRACIÓN. Se conservaron la preimagen y la constancia de esa corrección. Los scripts quedaron reforzados con modo SQL estricto, exigencia de cuenta crédito y comparación completa de los nuevos parámetros.

La verificación final, desde una conexión nueva de solo lectura, confirmó:

- 165 equivalencias docentes únicas y ninguna cuenta de clase 5 en ellas.
- Cuatro parámetros docentes coincidentes con el plan final, con débito clase 6 y crédito de ADMINISTRACIÓN.
- Los 2.017 movimientos y las 1.372 líneas de documento exactamente en las cuentas previstas.
- Coincidencia de cuenta, tercero e importes entre las líneas enlazadas y sus movimientos.
- Cero movimientos nativos pendientes con correspondencia exacta a un concepto y contrato docente en una cuenta de gasto de ADMINISTRACIÓN.
- Ninguna provisión histórica con contrato explícito del grupo 2 en las cuatro cuentas de gasto reclasificadas.
- Configuración anterior de ADMINISTRACIÓN, nómina, contratos, consolidados y saldos de todos los documentos sin cambios.

## Soportes

Directorio privado: `/home/ing_adalberto/.local/state/appsiel/docentes-reclasificacion-20261201/`.

- `antes.json` y `despues.json`: estado anterior y estado final obtenido desde otra conexión.
- `plan.json`: plan inicial ejecutado; `plan_final.json`: estado esperado con las cuentas crédito completadas.
- `movimientos_reclasificar.csv` y `equivalencias_docentes.csv`: cuentas de origen y destino y registros de soporte.
- `simulacion.json`, `resultado_ejecucion.json`, `correccion_parametros.json`, `resultado_correccion_parametros.json` y `verificacion.json`: constancias de las operaciones y de la validación final.
- `manifest_sha256.json`: huellas de los soportes. Los archivos contienen información de nómina y permanecen fuera del repositorio.

SHA-256 del plan inicial: `50470f4dea34eb823c4ffe267ea6fdade581261b4c2b06251c34e5c002f8bbd8`.

SHA-256 del plan final: `82683cc6f1e1ffd14678663fb78f270617301ad57b51a5f9512164f9111b45b0`.

Los scripts de preparación y ejecución están en `appsiel/database/scripts/preparar_reclasificacion_docentes_2026.py` y `appsiel/database/scripts/reclasificar_docentes_costos_2026.php`. Una repetición de la carga inicial se rechaza porque el estado de cuentas y la configuración de DOCENTES ya cambiaron.
