# Prima de servicios: vacaciones pagadas por anticipado

La configuración de nómina incorpora **Imputar vacaciones a la prima según su período de disfrute** (`prima_vacaciones_por_disfrute`). Su valor predeterminado es **Sí**, incluso si todavía no existe la clave en el archivo de configuración del cliente. **No** conserva el cálculo anterior por fecha del registro de nómina.

El cambio aplica a la liquidación de prima de servicios con bases de promedio. No requiere migración de base de datos. No reescribe nóminas, libros, provisiones ni movimientos contables existentes. Tampoco cambia las cantidades de días amortizados de las programaciones: la normalización del día 31 se aplica a la base monetaria de la prima.

Con la opción activada:

- Los conceptos de vacaciones y días no hábiles seleccionados en la agrupación se imputan a las fechas de disfrute del libro, por contrato, documento y novedad. Los anticipos pagados antes del semestre se recuperan en el período correspondiente.
- Los días de descanso se mantienen como tiempo computable de la prestación. Para la remuneración de su base se usan meses de 30 días: el día 31 no añade otro salario diario y febrero completo se normaliza a 30.
- Las amortizaciones de tiempo con valor simbólico no generan otro pago en la base. Se excluyen documentos anulados, pagos posteriores al corte y compensaciones de vacaciones en liquidaciones de contrato.
- En la base sueldo más promedio se excluyen ambos conceptos de vacaciones del componente adicional, porque el sueldo ya remunera el descanso.
- En pagos mixtos, la porción compensada se separa usando el salario histórico del pago, igual que en la estrategia de liquidación de vacaciones. El remanente corresponde a los días disfrutados.
- Los pagos de vacaciones sin libro o fechas válidas, o con días que no coinciden con el calendario configurado, requieren conciliación del soporte. No se presume que el pago pertenece íntegramente al mes del documento.

Los reajustes que usen conceptos distintos de los dos conceptos de vacaciones parametrizados conservan la imputación por fecha del registro. Si un cliente cambia la configuración del sábado hábil o de festivos respecto a una programación histórica, debe conciliar su libro antes de volver a calcular la prima.

## Validación

Las pruebas SQLite reproducen un salario de $1.750.905, vacaciones del 21/12/2026 al 13/01/2027, pago de vacaciones de $1.400.725 y auxilio semestral registrado de $1.411.538. La previsualización anterior de $1.061.172 pasa a **$993.081**, con diferencias menores de un peso en la base por el redondeo independiente de los conceptos. Incluyen la estrategia completa de prima, anticipos del semestre anterior, componentes separados, febrero, signos negativos, pagos mixtos, soportes inválidos y compatibilidad con la opción No.

Después del despliegue, revisar la previsualización de la prima antes de almacenarla. Los documentos ya liquidados conservan la validación existente contra duplicados.
