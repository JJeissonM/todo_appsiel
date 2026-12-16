# Gestor de contenidos y reservas hoteleras

Para el trabajo diario de administradores y recepción, consulta la
[Guía de operación de Página Web](pagina-web-guia-operacion.md).

## Alcance

Página Web continúa siendo el CMS de Appsiel. El catálogo de tipos de bloque vive en
`pw_seccion`, con código estable, nombre editable, vista previa, orden y habilitación.
`SectionCatalog` contiene únicamente el registro permitido de implementaciones PHP;
ningún nombre de clase enviado desde la BD se ejecuta. Renombrar una sección no cambia
su componente. El catálogo no depende de `config('web.secciones')`.

Se agregan modelos al CRUD genérico y entradas al menú de Página Web:

- Catálogo de secciones (`App\web\Seccion`).
- Sitios web hoteleros (`App\PaginaWeb\HotelSite`).
- Formularios de reservas (`App\PaginaWeb\HotelBookingSection`).
- Reservas recibidas por web (`App\PaginaWeb\PublicHotelReservation`, consulta).

`CmsInstallationService` registra metadatos exclusivos del CMS y permisos de forma
repetible. `pagina_web.manage` se asigna a SuperAdmin, Administrador y WebMaster.
Las rutas públicas existentes de tienda, artículos y formularios conservan sus
excepciones explícitas. Los bloques se agregan y reordenan con bloqueo de la página y posiciones únicas.
Al eliminarlos se retira también su configuración, sin borrar reservas operativas.
Los controles agregados al middleware web actúan únicamente
sobre las rutas del CMS y sus modelos; también cierran la creación anónima del CRUD
interno de HotelReservation cuando el ID de modelo solo viene en el cuerpo del POST.

## Instalación

Requiere las tablas actuales del CMS y el módulo hotelero instalado y habilitado
(`HOTEL_MODULE_ENABLED=true`). Las cuatro migraciones `2026_12_15_*` incorporan
esquema, índices, catálogo, CRUDs y seguimiento de correos. No es necesario modificar
los datos de ventas, tesorería, facturación, huéspedes o reservas existentes.

En un despliegue normal, ejecutar las migraciones con el procedimiento del proyecto,
regenerar autoload y luego instalar el contenido:

```sh
composer dump-autoload --no-scripts
php artisan db:seed --class=HotelWebsiteSeeder --force
```

Para aplicar exclusivamente las migraciones de esta entrega a una BD que tiene otras
migraciones pendientes, desde `appsiel/`:

```sh
mkdir -p storage/app/cms-migrations
cp database/migrations/2026_12_15_*.php storage/app/cms-migrations/
php artisan migrate --path=storage/app/cms-migrations --force
```

El seeder selecciona la empresa con habitaciones de menor ID, o la indicada por
`HOTEL_WEBSITE_EMPRESA_ID`. Instala siete páginas con contenido editable por bloques:
Inicio, Habitaciones, Servicios, Nosotros, Contacto, Reservas y Políticas de reserva.
La plantilla `hotel` usa CSS propio sin cambiar las plantillas de otras aplicaciones.
La portada se instala como `/`; las páginas conservan sus slugs al editar su título.
Los enlaces de navegación se obtienen de las páginas hoteleras activas.
Los favicons se guardan en almacenamiento escribible y se sirven por la ruta
`cms-media/{archivo}` con nombre generado y MIME explícito. El sitio
instalado corresponde a un hotel por instancia del CMS. Los bloques y páginas
existentes no se sobrescriben al repetir el seeder.

Para reemplazar contenido antiguo, **solo** en entorno `local` y BD `casaverona`:

```sh
HOTEL_WEBSITE_RESET=true HOTEL_WEBSITE_EMPRESA_ID=1 php artisan db:seed --class=HotelWebsiteSeeder --force
```

El reinicio respalda todas las tablas `pw_*` en un JSON privado bajo
`storage/app/cms-backups/`, excluido de Git. Elimina el contenido antiguo con DELETE,
sin desactivar claves foráneas. Conserva el catálogo de secciones, fuentes, iconos,
configuraciones de sitios hoteleros, pedidos web y trazabilidad de reservas web.
La eliminación y reinstalación de páginas se ejecutan en una transacción.
El respaldo incluye una regla de denegación de acceso HTTP para Apache. No se
eliminan datos `hotel_*`, clientes, terceros ni documentos de otras aplicaciones.

## Reserva pública

Agregar el bloque **Reservas hoteleras Online** a una página, abrir su configuración
y elegir el sitio hotelero. Desde su CRUD se administran nombre, código público,
horas de llegada/salida, máximo de noches, condiciones y habilitación.

- `GET /hotel-online/{codigo}/disponibilidad`: fechas y cantidad de huéspedes.
- `POST /hotel-online/{codigo}/reservar`: formulario con CSRF y token de sesión.
- `GET /hotel-online/{codigo}/confirmacion/{referencia}`: comprobante privado de la sesión.

La API requiere módulo hotelero, aplicación web, sitio, página, bloque y tipo de
sección habilitados. Aplica límites de peticiones, campo trampa, validación de fechas,
capacidad y consentimiento. El token vincula sitio y versión de condiciones; si las
condiciones cambian se requiere cargar nuevamente el formulario. Los campos internos
no se toman del navegador: empresa, estado, cliente y autor se determinan en servidor.
El comprobante no publica datos de contacto ni permite consultar otras reservas.

`PublicHotelBookingService` crea una reserva **ACTIVA** en `hotel_reservations` y
registra origen, contacto, referencia y consentimiento en `pw_hotel_bookings`.
La transacción revierte todos los registros si falla disponibilidad o persistencia.
Los reintentos del mismo formulario devuelven la reserva ya creada.

La habitación se bloquea durante la validación final y el guardado. El mismo protocolo
se aplica a `HotelReservation::save()` para el CRUD interno, y coincide con el bloqueo
de habitación del check-in existente. Las consultas finales usan lecturas con bloqueo
para no reutilizar una instantánea anterior de MySQL. Se permiten intervalos contiguos.
La fecha de salida utiliza la hora de check-out, sin sumar un día adicional.

Cada reserva web crea un contacto provisional independiente; nunca sobrescribe ni
asocia automáticamente clientes existentes a partir de identidad anónima. Se usa una
identificación numérica temporal con prefijo `99` y autor `hotel-online`. Recepción
**debe reemplazar/completar el documento de identidad** antes de los procesos que lo
requieran. No se genera factura, anticipo ni movimiento de inventario al reservar.

En esta versión la tarifa se coordina directamente con el hotel. El formulario y las
condiciones lo indican expresamente. No hay cálculo de temporadas, pagos ni pasarela.
Las horas 15:00/12:00 y los textos instalados son valores iniciales editables. Las
capacidades se toman de las habitaciones reales; no se asumen servicios ni fotografías
que no hayan sido proporcionados por el hotel.

## Confirmaciones por correo

Después del commit, `BookingNotificationService` utiliza el transporte de correo
existente de Appsiel. El envío fallido deja la reserva activa y el estado de correo
`FAILED`; el visitante conserva su referencia. Los envíos correctos quedan en `SENT`
y los reintentos no vuelven a enviar. Las reservas que ya no están activas se omiten.
Configurar/verificar SMTP para entrega real; el driver `log` solo escribe el mensaje.

El operador puede reintentar los pendientes sin recrear reservas:

```sh
php artisan cms:retry-booking-emails --limit=25
```

Este desarrollo no activa cron, tareas programadas ni envía correos al ejecutar el
seeder. Las pruebas simulan el transporte y no envían mensajes reales.

## Verificación

```sh
vendor/bin/phpunit tests/WebsiteCmsHotelBookingTest.php
vendor/bin/phpunit tests/WebsiteBookingConcurrencyTest.php
vendor/bin/phpunit tests/HotelReservationServiceTest.php
```

Las pruebas del CMS usan transacciones con rollback. La prueba de concurrencia usa
dos procesos y una habitación temporal: compiten una reserva pública y una interna,
se comprueba un único ganador y se eliminan los datos temporales en `finally`.
Requiere la BD MySQL local/de pruebas con el sitio instalado y `proc_open`.

En la revisión ampliada de hotel/CMS se encontró un fallo previo en
`HotelAdvancePaymentTransferTest::test_reversion_del_cruce_directo_restaura_los_dos_terceros`
(CxC/DocCruceController: no encuentra el movimiento a reversar). Se reprodujo cargando
las clases originales de HotelReservation y HotelReservationService de HEAD. No se
modificó ese flujo financiero como parte de esta entrega.
