# Reconocimiento de prestaciones del documento migrado LC 152

Revisión del 1 de diciembre de 2026 en `u883985631_colegiobilingu` mediante consultas de solo lectura. No se ejecutaron procesos ni escrituras en producción.

LC 152 corresponde a `nom_doc_encabezados.id = 2192`, fecha 15 de junio de 2026, tipo `liquidacion_contrato`, estado `Contabilizada`. Contiene 1.018 registros de 80 contratos: 68 del grupo DOCENTES y 12 del grupo ADMINISTRACION. Todos tienen terminación en junio, cronología ingreso/terminación compatible, las cuatro prestaciones en el saldo de mayo y parámetros de las cuatro prestaciones para su grupo. No se detectaron discrepancias de empresa o tercero entre registros y contratos. No tiene soportes JSON en `nom_prestaciones_liquidadas`.

| Prestación | Liquidado en LC 152 | Contratos con valor positivo |
| --- | ---: | ---: |
| Prima | $145.743.316 | 80 |
| Cesantías | $146.330.411 | 80 |
| Intereses de cesantías | $10.095.322 | 80 |
| Vacaciones | $106.250.616 | 73 |

La regla existente de `validar_soportes_terminacion_migrada` recorre los documentos de cada contrato. Reconoce los pagos positivos identificados por modo de liquidación y permite cerrar cada prestación respaldada, sin exigir el JSON ausente de la migración. No está restringida a un empleado ni requiere codificar el ID del documento. Por ello cubre los 80 contratos de LC 152 con los parámetros actuales.

Los contratos 18762, 18862, 18917, 19034, 19161, 19832 y 19947 no tienen pago de vacaciones en LC 152. El documento no autoriza cerrar esa prestación para ellos: se conserva el saldo que corresponda y debe revisarse cualquier soporte adicional. Prima, cesantías e intereses sí tienen valor positivo para todos.

El contrato 18630 no pertenece a LC 152 ni tiene registros de liquidación de prestaciones en 2026 según la revisión anterior. Su bloqueo por falta de pago verificable permanece independiente del reconocimiento de los 80 contratos del documento. No se le asignan pagos de otros empleados.

Se añadió una prueba de integración del documento colectivo con 80 contratos e importes e identidades sintéticos. Verifica cierre por contrato de las prestaciones respaldadas, conservación de vacaciones de los siete casos sin pago, repetición sin duplicados, conservación de la nómina y saldos iniciales, ausencia de JSON y de movimientos contables nuevos y rechazo transaccional de un empleado ajeno al documento sin pago. La prueba no utiliza conexión ni datos personales de producción.

Para aplicar el reconocimiento al consolidado persistido, el usuario debe ejecutar la generación de junio con el código vigente, después de resolver los bloqueos independientes del lote. La revisión y la prueba no equivalen a haber generado o contabilizado junio en producción. Los meses contabilizados y los saldos iniciales siguen protegidos.
