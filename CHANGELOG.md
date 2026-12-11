# Changelog

Todos los cambios notables de este proyecto se documentan acá.
El formato sigue [Keep a Changelog](https://keepachangelog.com/es-ES/1.0.0/)
y el versionado, [SemVer](https://semver.org/lang/es/).

## [2.2.1] - 2026-12-11

### Changed

- **Diagnóstico sin cargo**: se oculta el recuadro del video de presentación hasta que esté el video. El título y la
  bajada quedan igual y la reserva sube. Para volver a mostrarlo, sacar `hidden` del bloque `.dx-video` y completar
  `data-video-src`.

## [2.2.0] - 2026-12-09

### Added

- **Sitio apto para agentes de IA**: `/.well-known/openapi.json` y `ai-plugin.json` (pedido de
  cotización en nombre de una empresa, que llega al equipo comercial), `llms-full.txt` con la ficha
  completa, la sección "Para asistentes y agentes de IA" en `llms.txt` y `Content-Signal` en cada
  grupo de `robots.txt` (buscar y responder sí, entrenar modelos no).
- **Home sin `#` en la barra de direcciones**: al tocar el menú o al llegar desde el blog la página
  baja a la sección y la dirección queda limpia. Diagnóstico conserva sus anclas.
- **Postulate**: botones Postularme y Ver la búsqueda en cada aviso de HiringRoom, y Ver más / Ver
  menos para leer la búsqueda completa.
- **Verificación invisible contra bots** en la consulta, en lugar de captcha.
- **Avisos de cada consulta a info@** por el relay SMTP de Google.

### Changed

- **Colores**: navbar blanco en todas las secciones (textos gris oscuro, hover negro y la sección
  activa en violeta), botón Agendar reunión violeta, barra de carga lila y acentos violeta en el
  mapa de Latam, socios, casos, Postulate y la reserva de diagnóstico. Enviar consulta, Confirmar
  reunión, Enviá tu CV, Postularme y Ver búsquedas abiertas pasan a violeta.
- **Cita de Carlos Baldelli** con la frase nueva.
- **Ficha de formación en el equipo**, agrupada en materias cursadas y pendientes.
- **Fotos del equipo y la galería** con una versión de 640 px.

### Fixed

- **Postulate**: los enlaces de HiringRoom que llegaban sin protocolo (`//...`) quedaban sin botón;
  la marca "Buscamos ahora" queda centrada.
- **Pruebas**: el emulador del `.htaccess` refleja la caché de la CDN para el HTML y suma los
  archivos para agentes de IA (290 casos).

## [2.1.0] - 2026-11-16

### Added

- **Video institucional de fondo en el inicio**, en 720p y en 1080p para pantallas grandes. En
  celulares y tablets se muestra una imagen fija del mismo video, en vertical para celular.
- **Capturas completas en el README**: primera pantalla, página completa y cada sección, en
  escritorio y en celular, sacadas del sitio publicado (`tools/capturas/web.mjs`).

### Changed

- **Fotos del equipo y galerías** con la edición final de la sesión institucional.
- **Primera pantalla más rápida en celulares**, sin cambios visibles: el JavaScript arranca después
  del primer pintado, carruseles, casos, clientes y brillos se arman al acercarse y las secciones
  de más abajo se calculan recién cuando hacen falta.
- **Imágenes con el tamaño justo**: cada foto se pide según su ancho real en pantalla; la foto
  grupal suma una versión de 1200 px para escritorio.
- **Google Tag Manager se carga al terminar la página**: Analytics, Clarity y los eventos de
  cada botón siguen registrándose igual.

## [2.0.0] - 2026-11-08

Nueva versión del sitio: la home y las páginas en HTML, CSS y JavaScript sin frameworks
(`TEMPLATE-NICO/`) y el blog en WordPress (`WORDPRESS/`).

### Added

- **Home en HTML** sobre el diseño de Nico: hero con fondo de luces (placeholder del video), ¿Qué
  ofrecemos? con Servicios y Soluciones en carruseles, Presencia con mapas de Argentina y Latam que
  recorren todas sus zonas, Equipo, Socios tecnológicos, Clientes por rubro con bandas en movimiento
  y avance automático, Nuestra historia, Casos con transición coordinada y barra de avance, la cita
  de Carlos Baldelli, 13 preguntas frecuentes con su `FAQPage` y el cierre "Agendá una reunión".
- **/diagnostico-sin-cargo/**: bloque de reserva propio con el calendario primero (día y horario,
  tus datos, confirmación) conectado a la agenda del CRM propio, consulta sin turno como
  alternativa, casos y pie mínimo.
- **/gracias-reserva/**: confirmación de la reunión con día, horario, invitación y qué tener a mano.
- **/postulate/**: búsquedas abiertas de HiringRoom con el diseño del sitio (sin formulario propio),
  perfiles que se buscan y motivos para sumarse.
- **/privacidad/** (Ley 25.326) y **página 404** propia.
- **Blog "Novedades"** en WordPress en `/novedades/`, con tema propio que replica el header, el pie
  y la carga del sitio.
- **Animación de carga común** a todas las páginas, con versión quieta para "reducir movimiento".
- **Navbar única** en todas las páginas: barra carbón, logo con "Servicios IT / desde 2010", menú
  en mayúsculas, CTA "Agendá reunión →" y panel propio en celular.
- **Botón único** `.btn` con la misma animación de hover, foco y clic en todo el sitio.
- **`.htaccess` de lanzamiento** para Hostinger: subdominios y aplicaciones del hosting intactos,
  un solo salto a `https://www`, 301 del sitio anterior con UTM, caché por tipo de archivo y 404
  propia; con emulador de 287 casos.
- **Verificación automatizada** (`tools/verificacion/`): páginas a 1440 y 390 px, con y sin
  "reducir movimiento", y emulador del `.htaccess`.
- WhatsApp con mensaje precargado distinto por página, JSON-LD en todas las páginas y archivo de
  verificación de Search Console.

### Changed

- La configuración del CRM en el servidor se busca por variable de entorno o junto a
  `public_html`, sin rutas del hosting escritas en el código.

## [1.0.0] - 2026-10-30

### Added

- Primera versión del sitio nuevo, multipágina en Vite (`WEB/`), con la agenda del CRM y el
  formulario de contacto. Se conserva como referencia y porque aporta Vite (`WEB/node_modules`) y
  la configuración local de la API al entorno de desarrollo.
