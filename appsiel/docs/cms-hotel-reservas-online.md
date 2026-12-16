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
Los enlaces se instalan como registros de `pw_menunavegacion`; logo, colores y posición se administran en Navegación. El pie usa `pw_footer`, categorías y enlaces, sin textos ni marca fijos para una empresa.
Los favicons se guardan en almacenamiento escribible y se sirven por la ruta
`cms-media/{archivo}` con nombre generado y MIME explícito. El sitio
instalado corresponde a un hotel por instancia del CMS. Los bloques y páginas
existentes no se sobrescriben al repetir el seeder.

### Secciones reutilizables y colores

El instalador usa `about`, `services`, `contact`, `faq` y `hotel_booking`. Los contenidos se guardan en sus tablas existentes (`pw_aboutuses`, `pw_servicios`/`pw_itemservicios`, `pw_contactenos`, `pw_preguntas`/`pw_itempreguntas` y `pw_hotel_booking_sections`). No genera bloques de HTML personalizado ni guarda CSS en la base de datos. Las habitaciones se copian como ítems editables según los tipos y capacidades de la empresa seleccionada.

`HotelCmsComponent` adapta la presentación de estos registros únicamente cuando la página tiene `template=hotel`; delega la edición a los componentes existentes. Las páginas legacy conservan sus renderizadores. El encabezado y el pie globales se presentan una sola vez aunque haya bloques históricos de navegación o pie en la página.

`HotelThemeService` utiliza los tres colores de `pw_configuracion_general`: primario para texto/botones, secundario para acentos y terciario para superficies. Navegación y pie conservan sus colores específicos. Cambiar colores sin enviar fuentes conserva las asociaciones existentes. Los enlaces iniciales son relativos a la instancia, sin dominio ni puerto fijos. El CMS sigue administrando un sitio por instalación.

### Convertir un sitio creado con la versión HTML

Para una instalación hotelera previa, sin vaciar tablas ni recrear sus páginas:

```sh
HOTEL_WEBSITE_UPGRADE_CMS=true php artisan db:seed --class=HotelWebsiteSeeder --force
```

La conversión crea primero un respaldo privado de todas las tablas `pw_*` bajo `storage/app/cms-backups/before-cms-sections-*.json`. Reemplaza únicamente los bloques de las páginas hoteleras conocidas compuestas por HTML (se admiten bloques históricos de navegación/pie). Conserva IDs, slugs, metadatos, publicación, formulario y reservas. Una página que ya combina HTML con otras secciones se conserva para evitar duplicar o reemplazar una composición del gestor; su conversión debe hacerse manualmente usando el respaldo como referencia. Los cambios editoriales anteriores en HTML quedan en el respaldo para trasladarlos a los campos de las secciones.

La ejecución normal, sin `HOTEL_WEBSITE_UPGRADE_CMS`, conserva el contenido existente. Repetir una conversión no duplica los bloques ya convertidos. Se conservan colores, navegación y pie existentes; los valores iniciales solo se crean cuando faltan.

La migración `2026_12_16_000005_allow_null_footer_colors` permite valores nulos en `pw_footer.background`, `background2` y `color`. El editor comparte el control «Sin color» con Navegación. La vista previa tradicional usa fondos transparentes y texto heredado cuando esos colores son nulos; el sitio hotelero usa fondo sólido con un solo color y transparente sin ambos.

Se requiere aplicar también `2026_12_16_000002_allow_global_website_navigation` para permitir una navegación global sin asociarla a un bloque. La migración `2026_12_16_000003_allow_null_navigation_text_color` permite guardar el color de texto nulo. Los fondos opcionales se almacenan como valores JSON nulos; el editor ofrece la opción «Sin color» para cada selector. La migración `2026_12_16_000004_add_navigation_menu_font_size` agrega `menu_font_size` opcional a la navegación: admite entre 10 y 48 píxeles y, al dejarlo nulo, conserva el tamaño original de cada plantilla.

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

## Migraciones en instalaciones sin Página Web

Las migraciones del CMS verifican la existencia de sus tablas antes de alterarlas o registrar menús. Si faltan las tablas base `pw_seccion`, `pw_paginas` o `pw_widget`, se omiten la creación de tablas de reservas web y los metadatos que dependan de ellas. Las modificaciones de navegación, pie y notificaciones también se omiten cuando su tabla no existe. Esto permite actualizar otras aplicaciones sin instalar el CMS.

Si una actualización falló porque faltaba `pw_navegacion` o `pw_footer`, despliega estos archivos corregidos y vuelve a ejecutar `php artisan migrate --force`. No es necesario hacer rollback ni crear tablas vacías para superar ese error. Las migraciones anteriores ya completadas no se repiten.

Una migración omitida por ausencia del módulo queda registrada por Laravel. Si después se instala Página Web en esa instancia, su instalación debe incluir el esquema base y las actualizaciones del CMS; ejecutar nuevamente `migrate` no vuelve a ejecutar por sí solo las migraciones registradas.

Las pruebas de estas migraciones usan una base MySQL temporal independiente y la eliminan al finalizar; requieren permiso para crear bases de datos y nunca alteran las tablas del sitio configurado.
