# Agentes de IA y links sin «#» (diciembre 2026)

Archivos que mandó marketing (tarjetas del 01/12 y 09/12/2026), tal como llegaron. Las copias publicadas están en
`TEMPLATE-NICO/`.

| Archivo | Dónde quedó en el sitio |
|---|---|
| `openapi.json` | `TEMPLATE-NICO/.well-known/openapi.json` (pedido de cotización `requestItQuote`) |
| `ai-plugin.json` | `TEMPLATE-NICO/.well-known/ai-plugin.json` |
| `llms-full.txt` | `TEMPLATE-NICO/llms-full.txt` |
| `llms_agregar_al_final.txt` | Sección «Para asistentes y agentes de IA» al final de `TEMPLATE-NICO/llms.txt` |
| `para_brian_script_links_sin_numeral.html` | No se pegó tal cual: el mismo comportamiento está en `js/main.js` («Home: la barra de direcciones sin "#seccion"») |

Además, por pedido del 09/12, `robots.txt` lleva `Content-Signal: search=yes, ai-input=yes, ai-train=no` debajo de cada
`User-agent`.

**Por qué el script de los links va en `main.js` y solo en la home:** el original borraba el «#» cada 800 ms en todas
las páginas. En diagnóstico, el aviso de consulta enviada depende de `#contact-success` (`:target` en el CSS) y la
reserva usa `#agendar`; en la home, la agenda usa `#agenda` para el botón Atrás. La versión de `main.js` limpia la
dirección solo en la home, después de cada salto a una sección y al llegar desde el blog, y antes vuelve a ubicar la
sección por si la carga de fotos y fuentes la corrió. Los enlaces siguen siendo anclas comunes, así que funcionan sin
JavaScript, con clic del medio y con lectores de pantalla.

El pedido de cotización lo atiende el WordPress del blog (`/novedades/wp-json/intellihelp/v1/cotizacion`) y le llega
al equipo comercial: para probarlo se usan solo pedidos incompletos, que devuelven 400.
