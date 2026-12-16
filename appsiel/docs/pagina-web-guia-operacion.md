# Página Web — Guía de operación

Esta guía explica cómo administrar el contenido público del sitio desde Appsiel.
Está dirigida a administradores, responsables de contenido y personal de recepción
que consulta reservas recibidas por la web.

Para instalación, migraciones y soporte técnico, consulta
[Gestor de contenidos y reservas hoteleras](cms-hotel-reservas-online.md).

## 1. Acceso y conceptos básicos

1. Inicia sesión en Appsiel.
2. Abre la aplicación **Página Web**.
3. Entra en **Estructura → Páginas y secciones** para trabajar sobre el contenido.
4. Utiliza **Administrar Páginas** para consultar las direcciones públicas y editar
   los datos generales de cada página.

El menú **Estructura** agrupa Páginas y secciones, Navegación y Pie de página.
El menú **Hoteles** agrupa Sitios web hoteleros, Formularios de reservas y Reservas
recibidas por web. Los accesos independientes Administrar contenidos web y Catálogo
de secciones están ocultos; sus permisos y funcionalidades se conservan.

La administración requiere un usuario autorizado. Los roles SuperAdmin,
Administrador y WebMaster tienen acceso previsto; si utilizas otro rol, solicita al
administrador el permiso `pagina_web.manage`.

| Concepto | Para qué sirve |
| --- | --- |
| Página | Una dirección del sitio, como Inicio, Contacto o Reservas. |
| Sección o bloque | Una pieza de contenido dentro de una página: galería, servicios, HTML personalizado o formulario de reservas. |
| Catálogo de secciones | Define qué tipos de bloque están disponibles para agregar. |
| Plantilla | Define la presentación general de una página: Clásica o Hotel. |
| Página principal | La página que se muestra al entrar a la dirección raíz del sitio. |

Una página puede contener varios bloques. Cambiar el catálogo no equivale a editar
el contenido de un bloque ya agregado.

## 2. Flujo habitual de trabajo

1. Crear una página inactiva o seleccionar una existente.
2. Agregar sus secciones.
3. Editar el contenido de cada sección.
4. Ordenar las secciones.
5. Activar la página cuando el contenido esté listo.
6. Abrir su dirección pública y comprobar el resultado sin sesión administrativa.

**Los cambios guardados en una página activa se reflejan en el sitio público.**
Actualmente no hay un paso adicional de aprobación ni un historial editorial de
versiones. Para preparar contenido sin mostrarlo, trabaja con la página inactiva.

## 3. Crear una página

1. En **Páginas y secciones**, pulsa **+ Agregar página**.
2. Completa los datos del formulario.
3. Para preparar contenido nuevo, selecciona estado **Inactiva** y página principal
   **Default**.
4. Guarda y vuelve al selector de páginas para agregar sus secciones.

| Campo | Qué ingresar |
| --- | --- |
| Título | El nombre de la página, por ejemplo, “Habitaciones”. |
| Descripción | Una descripción breve de la página. |
| Descripción para buscadores | Un resumen del contenido que ayude a identificar la página en buscadores y al compartirla. |
| Plantilla | **Clásica** para conservar la presentación tradicional; **Hotel** para el sitio hotelero. |
| Keywords | Palabras clave relacionadas con el contenido, si se utilizan. |
| Google Analytics | El identificador proporcionado por el responsable de analítica, si corresponde. |
| Favicon | El icono opcional de la pestaña del navegador. Se admiten imágenes PNG, JPG/JPEG, GIF, WEBP o ICO, de hasta 1 MB. |
| Página Principal | **Principal** si debe ser la portada; **Default** para las demás páginas. |
| Estado | **Activa** para mostrarla o **Inactiva** para retirarla del acceso público. |

La dirección se genera al crear la página. Editar posteriormente su título conserva
esa dirección, para mantener los enlaces existentes.

## 4. Editar una página existente

1. Abre **Administrar Páginas**.
2. Localiza la página y utiliza su acción de edición.
3. Modifica los datos generales y guarda.
4. Abre el enlace público que aparece en la administración y revisa el resultado.

Para editar textos, imágenes o formularios dentro de la página, vuelve a
**Páginas y secciones**, selecciona la página y edita su bloque correspondiente.

### Cambiar la portada

1. Edita la página que será la nueva portada.
2. Selecciona **Página Principal → Principal**.
3. Asegúrate de que esté **Activa** y guarda.
4. Abre la dirección raíz del sitio y comprueba el contenido.

Al guardar una nueva portada, la anterior deja de estar marcada como principal.
No marques una página inactiva como portada.

## 5. Agregar y configurar secciones

1. En **Páginas y secciones**, selecciona la página.
2. Pulsa **+ Agregar sección**.
3. Selecciona el tipo de sección en el catálogo y pulsa **Añadir**.
4. Regresa a la lista de bloques de la página.
5. Pulsa **Editar sección**, identificado con el icono de edición.
6. Completa el contenido solicitado por ese componente y guarda.

Agregar el bloque es el primer paso; algunos componentes necesitan que completes
su configuración antes de mostrar contenido público.

Ejemplos de uso:

| Tipo de sección | Uso habitual |
| --- | --- |
| Slider | Presentación de imágenes o mensajes destacados. |
| Quienes somos | Información institucional o del negocio. |
| Galería | Fotografías organizadas mediante el componente de galería. |
| Servicios | Presentación de servicios. |
| Artículos | Publicación de contenido editorial. |
| Preguntas Frecuentes | Respuestas a consultas habituales. |
| Html personalizado | Contenido y estructura propios de una página. |
| Reservas hoteleras Online | Consulta de disponibilidad y registro de reservas del hotel. |

El sitio hotelero se instala con bloques nativos del CMS. No necesitas editar HTML ni CSS para su operación habitual:

| Página | Secciones que debes editar |
| --- | --- |
| Inicio | Quienes somos para la presentación; Servicios para habitaciones, beneficios y enlaces de reserva. |
| Habitaciones | Servicios y sus ítems: título, descripción, icono o imagen y enlace. |
| Servicios | Servicios y sus ítems. |
| Nosotros | Quienes somos: título, descripción, reseña e imagen. |
| Contacto | Contáctenos: nombre, dirección, teléfono, ciudad y correo. |
| Reservas | Reservas hoteleras Online. |
| Políticas de reserva | Preguntas Frecuentes y sus preguntas/respuestas. |

Abre **Estructura → Páginas y secciones**, elige la página, localiza el bloque y abre su configuración. Los ítems de **Servicios** se administran dentro de su propio bloque. La oferta de habitaciones se copia al instalar; revisa esos ítems si cambia la operación hotelera.

Para cambiar los colores, abre **Configuraciones generales** desde el panel de Página Web. El color primario se aplica a textos principales y botones, el secundario a acentos y el terciario a superficies destacadas, incluida la referencia de reserva. La confirmación utiliza la misma configuración.

La navegación y el pie tienen colores propios en **Estructura → Navegación** y **Estructura → Pie de página**. El pie también ofrece **Sin color** en los fondos y el texto: guarda valores nulos, usa transparencia para los fondos vacíos y hereda el texto del sitio. Puedes desmarcarlo para volver a elegir un color. En Navegación, marca **Sin color** para guardar ese color como nulo. Con un solo color de fondo se muestra un fondo sólido; sin ambos, transparente. El texto sin color hereda el del sitio. Desmarca la opción para volver a elegir un color. El campo **Tamaño de letra del menú (px)** permite elegir un valor entero entre 10 y 48. Afecta únicamente los enlaces del menú y sus submenús, tanto en la vista previa como en el sitio público. Déjalo vacío para recuperar el tamaño predeterminado; no cambia el tamaño del nombre del hotel ni del contenido. Allí también se editan el logo, los enlaces, sus títulos y los textos del pie. La marca utiliza el nombre del sitio hotelero y, si no hay logo, sus iniciales. Cada sección que ofrece fondo permite configurarlo desde su editor; si no define un fondo, hereda el diseño del sitio.

### Ordenar los bloques

1. Selecciona la página y localiza el número de orden del bloque.
2. Haz doble clic sobre el número.
3. Ingresa la nueva posición.
4. Pulsa Enter o sal del campo para guardar.
5. Comprueba el orden de la lista y de la página pública.

El sistema ajusta las posiciones de los demás bloques de la misma página.

### Eliminar un bloque

Utiliza **Borrar sección**, identificado con el icono de papelera, y confirma la
operación. Se elimina el bloque de esa página junto con su configuración asociada.
Si necesitas recuperar ese contenido, tendrás que recrearlo o solicitar la
restauración de un respaldo.

Retirar un formulario de reservas no elimina las reservas hoteleras ya registradas.

## 6. Administrar el catálogo de secciones

Abre **Desarrollador → Secciones Página Web** para administrar el catálogo de secciones.

Desde este catálogo se administran el nombre, la descripción, la vista previa, el
componente, el orden de presentación y su habilitación.

- **Nombre:** puede cambiarse sin cambiar el componente asociado.
- **Componente:** selecciona una implementación disponible. Para un tipo nuevo que
  no aparece en la lista se requiere desarrollo.
- **Orden:** organiza las opciones que aparecen al agregar una sección.
- **Activa:** permite utilizar y mostrar ese tipo de componente.

**Desactivar un tipo de sección afecta todos los bloques que lo utilizan.**
No lo utilices para retirar únicamente una página del sitio; en ese caso, cambia el
estado de esa página.

No se puede eliminar una sección del catálogo mientras tenga bloques asociados.
Cuando la eliminación esté disponible, el sistema solicita confirmación antes de
borrar el registro.

## 7. Publicar, revisar y retirar contenido

Antes de activar una página, comprueba:

- Título, descripción y textos completos.
- Imágenes y enlaces correctos.
- Orden de las secciones.
- Datos de contacto y condiciones vigentes.
- Presentación desde un teléfono y un computador.

Después de activarla, abre su dirección pública en una ventana privada o sin sesión.
En la plantilla **Hotel**, administra sus enlaces desde **Estructura → Navegación** y **Estructura → Pie de página**. Al crear, retirar o despublicar una página, revisa también esos enlaces. El seeder solo crea los enlaces iniciales si la navegación aún está vacía.

Para retirar una página, cambia su estado a **Inactiva**. Su dirección dejará de
mostrarla al visitante y responderá como página no encontrada.

Para eliminar una página, primero retira sus bloques. Si es la portada, selecciona
otra página principal antes de eliminarla.

## 8. Operación del sitio hotelero

Esta sección aplica cuando Gestión Hotelera y las reservas web están habilitadas.

### Configurar el hotel para reservas

1. Abre **Hoteles → Sitios web hoteleros**.
2. Edita el registro del hotel.
3. Revisa nombre, código público, horas de check-in/check-out, máximo de noches y
   condiciones de reserva.
4. Habilita las reservas web cuando la configuración esté lista.
5. Guarda.

Las horas iniciales instaladas son **15:00 para llegada** y **12:00 para salida**.
Ajústalas a la operación real del hotel.

La disponibilidad y capacidad se consultan sobre las habitaciones del módulo
**Gestión Hotelera**. Corrige allí los datos operativos de las habitaciones.
Los textos de la landing y de Habitaciones se editan por separado en el CMS; si
cambia la oferta del hotel, revisa también esos textos.

### Configurar el formulario de la página

1. Selecciona la página **Reservas** en **Páginas y secciones**.
2. Agrega **Reservas hoteleras Online**, si aún no tiene ese bloque.
3. Abre **Editar sección**.
4. Selecciona el sitio hotelero y completa el título y la introducción del formulario.
5. Guarda y activa la página.

También puedes revisar esta relación desde **Hoteles → Formularios de reservas**.
Para que el formulario esté disponible deben estar habilitados el módulo hotelero,
la aplicación Página Web, el sitio hotelero, la página, el bloque y el tipo de sección.

### Recorrido del visitante

1. Abre la página de reservas.
2. Ingresa llegada, salida y cantidad de huéspedes.
3. Pulsa **Consultar disponibilidad**.
4. Selecciona una habitación disponible.
5. Completa nombre, correo, teléfono y observaciones opcionales.
6. Acepta las condiciones y pulsa **Confirmar reserva sin pago**.
7. Conserva la referencia que aparece en la confirmación.

Las nuevas reservas reciben una referencia única de 5 caracteres (letras mayúsculas y números), por ejemplo `A7K2M`. Las referencias anteriores siguen siendo válidas. El comprobante requiere la sesión desde la que se hizo la reserva.

La reserva queda **ACTIVA** y ocupa disponibilidad para el intervalo seleccionado.
No es una solicitud pendiente de aprobación. La página no realiza cobros: la tarifa
y las condiciones comerciales se coordinan directamente con el hotel.

Si otra persona ocupa la habitación antes de confirmar, el sistema solicita volver
a consultar disponibilidad. Reenviar el mismo formulario no crea otra reserva.

La confirmación web es privada de la sesión que reservó. El hotel también intenta
enviar una confirmación por correo. Si falla el envío, la reserva permanece registrada.

### Trabajo de recepción

1. Abre **Hoteles → Reservas recibidas por web** en Página Web.
2. Busca la referencia o los datos de contacto del visitante.
3. Consulta la reserva hotelera vinculada.
4. Continúa su gestión desde **Gestión Hotelera → Reservas hoteleras**.
5. Coordina tarifa, llegada, cambios o cancelación con el huésped.
6. Antes del registro de alojamiento y de los procesos que lo requieran, completa
   y verifica el documento de identidad del contacto provisional.

Cada reserva web crea un contacto provisional independiente con identificación
numérica temporal. Si el huésped ya existe, solicita al responsable de datos que
revise la duplicidad siguiendo el procedimiento del hotel; no reemplaces identidades
sin verificar a quién corresponde cada registro.

La lista **Reservas recibidas por web** es de consulta. La anulación se realiza en
el módulo hotelero; eliminar una página o un bloque no anula una reserva.

### Estado de la confirmación por correo

| Estado | Significado y acción |
| --- | --- |
| `PENDING` | El envío está pendiente. Verifica la reserva y solicita revisión si permanece así. |
| `SENT` | El transporte de correo procesó el envío. Si no se recibe, verificar la dirección y la carpeta de correo no deseado. |
| `FAILED` | El envío falló. La reserva sigue registrada; solicita un reintento al responsable técnico. |
| `SKIPPED` | Se omitió la confirmación porque la reserva vinculada ya no estaba activa o no estaba disponible. |

El responsable técnico dispone de un comando de reintento, documentado en la
[guía técnica](cms-hotel-reservas-online.md#confirmaciones-por-correo).

### Pausar las reservas web

Deshabilita **Reservas web habilitadas** en el registro de **Sitios web hoteleros**.
Esto cierra el formulario y sus operaciones públicas sin anular las reservas
existentes. Mantén un canal de contacto para atender a quienes ya reservaron.

## 9. Problemas frecuentes

| Situación | Qué revisar |
| --- | --- |
| No puedo entrar a la administración. | Sesión iniciada, rol y permiso de gestión del CMS. |
| No aparece un tipo de sección. | Que esté activo en el catálogo y tenga un componente reconocido; para personalizaciones antiguas, contactar a soporte. |
| Agregué una sección, pero no veo contenido. | Abrir su edición y completar la configuración; revisar también el estado de la página y del tipo de sección. |
| Una página devuelve “no encontrada”. | Dirección correcta, estado activo y aplicación Página Web habilitada. |
| Cambié el título y la dirección sigue igual. | Es el comportamiento previsto para conservar enlaces existentes. |
| No puedo eliminar una página. | Retirar sus bloques y, si es portada, seleccionar otra página principal. |
| No aparecen habitaciones disponibles. | Fechas, horarios de llegada, cantidad de huéspedes, capacidad, estados de habitaciones y reservas/estadías que se cruzan. |
| El formulario venció o cambiaron las condiciones. | Recargar la página, consultar disponibilidad y completar nuevamente el formulario. |
| No llegó el correo de reserva. | Buscar primero la reserva y su estado de correo; no crear otra reserva para intentar recibir el mensaje. |

## 10. Sitios que ya estaban funcionando

Para la operación diaria de un sitio existente:

- Conserva su plantilla **Clásica**, salvo que exista una decisión de cambiarla.
- Mantén sus direcciones y verifica los enlaces después de editar.
- Solicita respaldo antes de retirar contenido que deba conservarse.
- Encarga las actualizaciones técnicas a soporte y pruébalas sobre una copia del sitio.

**El instalador hotelero y la limpieza de contenido antiguo no forman parte del
flujo diario del CMS.** No ejecutes `HotelWebsiteSeeder`, actives
`HOTEL_WEBSITE_RESET` ni vacíes tablas para editar o actualizar un sitio existente.
