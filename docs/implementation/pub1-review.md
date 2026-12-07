# PUB1.5 — Revisión conjunta de la réplica pública

**Estado actualizado por instrucción del titular (29 de noviembre):** PR #16 integrado en main b8257d3; presentación visual aceptada para esta etapa. [ADR 0003](../adr/0003-public-visual-scope-and-core-priority.md) retira conservar/integrar la compra y difiere PUB2/PUB3/publicación. El siguiente trabajo es C1. Las descripciones siguientes conservan la evidencia histórica del alcance y checks originales.

Revisión: 29 de noviembre de 2026, America/Bogota. Preparada localmente sobre
PUB1.4, head de PR #16 `7706d7c`, base integrada `cf8944e`. Esta entrega amplía
la revisión del PR #16; no equivale a integración en main, aprobación editorial
o publicación. PUB1 continúa abierto hasta integrar y resolver su aceptación;
PUB2/PUB3 y O0/O1 conservan sus dependencias.

## Evidencia y matriz

Referencia acordada: [capturas del 22 de noviembre UTC](../references/ascaniopub/README.md).
No se cambió el objetivo por una nueva captura del sitio de producción.
La [medición conjunta](../references/ascaniopub/pub15-local/review.json) registra
32 casos: las dieciséis páginas a 1440×1000 y 390×844, con movimiento reducido.
El script comprueba HTTP, DOM, recursos y teclado; no acredita equivalencia de
píxeles, certificación WCAG, vigencia jurídica ni funcionamiento de una compra.

| Página local | 1440 / 390: DOM y recursos | Interacción o límite relevante |
|---|---|---|
| / | Conforme | Menú, pie, entrada Fortify y regreso a plantilla pública |
| /distribucion-digital | Conforme | Servicios informativos; sin distribuir música |
| /publishing | Conforme | Contenido de referencia; sin operación de derechos |
| /identidad-visual | Conforme | Galería siguiente/anterior por teclado y movimiento reducido |
| /desarrollo-web | Conforme | Planes informativos; búsqueda externa pendiente de PUB2 |
| /medios-de-comunicacion | Conforme | Servicio informativo |
| /social-media | Conforme | Servicio informativo |
| /tus-primeros-pasos | Conforme | Los 16 paneles abren por teclado, uno a la vez, sin desbordar |
| /contacto | Conforme | Campos vacíos deshabilitados; envío en el sitio existente |
| /shop | Conforme | Orden Z–A real; Escape conserva el foco con el menú cerrado |
| /product/distribucion-vevo | Conforme | Vista previa; configuración/compra actuales externas |
| /product/sincronizacion | Conforme | Vista previa; configuración/compra actuales externas |
| /product/smart-url | Conforme | Precio no especificado; no se inventa un importe |
| /privacy-policy | Conforme | Copia de referencia con revisión editorial pendiente |
| /aviso-legal | Conforme | Allowlist y cambios heredados documentados en PUB1.4 |
| /politica-de-cookies | Conforme | Copia de referencia; configuración de terceros pendiente |

En los 32 casos se comprobó un h1, idioma español, descripción, ausencia de
props privadas, de formularios enviables y de campos de texto habilitados,
sin desbordamiento horizontal ni imágenes cargadas rotas. La comprobación de
imágenes lazy fuera del viewport no sustituye los manifiestos de recursos de
PUB1.1–PUB1.4. Las cargas públicas no solicitaron recursos externos. Se probaron
18 destinos locales con GET, sin seguir los enlaces externos comerciales,
contacto, correo, teléfono o búsqueda; su inventario queda en la medición.

Se revisaron visualmente muestras de portada, publishing, guía, contacto,
listado, VEVO y privacidad. Sus siete capturas de viewport están versionadas
junto a la medición. Las otras capturas generadas permanecen en
`.local/pub15-review/`; no se presentan las capturas iniciales como revisión
visual del cuerpo completo de guía o legales. La evidencia previa de
[PUB1.3](../references/ascaniopub/pub13-local/) y
[PUB1.4](../references/ascaniopub/pub14-local/) conserva esa distinción.

## Correcciones encontradas

- Escape cerraba el menú y movía el foco al botón incluso estando cerrado.
  Ahora solo lo hace cuando el menú está abierto; cerrar el selector de tienda
  no cambia el foco. Enter/Tab/Escape del menú siguen operables.
- El logo de login usaba navegación Inertia hacia la raíz pública. Ahora carga
  el documento completo y tiene nombre accesible de destino. El recorrido
  público → login → público comprueba body, plantilla inicial y favicon.
- Los enlaces del pie tienen una altura mínima de 44 px.
- La prueba alternada de privado/público encontró props de cuenta retenidas en
  el response factory de Inertia dentro de una aplicación reutilizada. Antes
  de compartir datos públicos se limpia ese estado y se conservan las props
  públicas explícitas. No se supone que Kroma utilice procesos persistentes.
  La regresión falló antes de la corrección y pasó después.

La prueba PostgreSQL crea únicamente versiones sintéticas y un grant a v1,
con v2 privada y otro workspace del destinatario. Alterna las dieciséis páginas
con el documento compartido y un workspace ajeno: no serializa cuenta, título
privado o workspace de origen; conserva v1 y rechaza el acceso ajeno. Tras
revocar, volver a la web pública no restaura lista, detalle ni descarga. No
crea memberships ni vincula cuentas por email. O1 y las cargas reales siguen
deshabilitados; la suite configura su adaptador sintético aislado.

## Verificación reproducible

Resultado local ejecutado el 29 de noviembre: `composer run ci:check` aprobado
con PHP 8.4 y PostgreSQL/Redis, **204 pruebas / 3432 aserciones**, Pint, lint,
formato, tipos y tooling. Las auditorías Composer/npm terminaron sin avisos;
el build Vite pasó. El script Chrome pasó sus 32 casos, 18 destinos locales
y seis comprobaciones de interacción. Enlaces Markdown, fences, hashes de
muestras y `git diff --check` revisados. PHP 8.3 se deja a la matriz de CI;
no se presenta como una ejecución local.

Usar Node 22 y PHP 8.3+ con extensiones PostgreSQL/Redis; en este entorno local,
`source scripts/php-env.sh` habilita las extensiones de PHP 8.4. Ejecutar:

```sh
composer run ci:check
PHP_BINARY=php8.4 npm run build
```

El script de navegador no inicia servicios ni modifica datos. Requiere Chrome
con CDP exclusivamente en loopback y una aplicación local aislada:

```sh
APP_ENV=testing DB_DATABASE=ascanio_test DB_URL='' SESSION_DRIVER=file CACHE_STORE=array QUEUE_CONNECTION=sync DOCUMENT_UPLOADS_ENABLED=false php8.4 -S 127.0.0.1:8115 -t public
```

En otra terminal, iniciar Chrome con perfil temporal exclusivo y ejecutar la
revisión. Cerrar ambos procesos propios al terminar; no utilizar producción ni
un perfil personal con sesiones existentes:

```sh
google-chrome --headless=new --no-sandbox --disable-gpu --hide-scrollbars --remote-debugging-address=127.0.0.1 --remote-debugging-port=9245 --user-data-dir=/tmp/ascanio-pub15-chrome about:blank
node scripts/qa-public-site.mjs
```

El script rechaza hosts distintos de 127.0.0.1. Guarda su informe y capturas en
`.local/pub15-review/`; no registra cookies, credenciales ni cuerpos de envío.
Las pruebas de dominio usan exclusivamente `ascanio_test`. No hay migraciones
nuevas ni modificaciones de producción. La actualización de seis paquetes PHP
responde a avisos publicados después de PUB1.4: ver
[mantenimiento P0](../security/dependency-maintenance.md#revisión-del-29-de-noviembre-de-2026).

## Cómo continuar: PUB2, PUB3 y C1

1. Integrar la entrega revisada con checks vigentes y conservar la referencia.
2. PUB2: concretar una tabla de rutas y responsables para raíz Laravel,
   WordPress, productos, carrito, checkout, cuenta, recursos y callbacks.
   Los enlaces actuales al mismo dominio no prueban que sobrevivan un cambio
   de document root. Preparar configuración revisable; no ejecutarla en Kroma.
3. Resolver contacto con destino real y tratamiento de errores; revisar la
   búsqueda de dominio y sus terceros. Mientras tanto conservar acciones
   explícitas hacia el sitio actual y vistas previas sin envío local.
4. Revisar con el titular precios, datos de contacto, textos legales y terceros
   realmente presentes antes de publicar. Definir consentimiento según esos
   servicios, sin incorporar tracking automáticamente.
5. PUB3: SEO/canonical/indexación, rutas heredadas y redirecciones verificadas,
   revisión accesible y visual completa, rendimiento y checklist de rollback.
   No se promueve este muestreo a aprobación de toda PUB3.
6. C1 puede desarrollarse localmente si la operación de PUB2/PUB3 sigue
   pendiente. O0/O1 avanzan en paralelo: cuota real de cuenta/inodos, ruta
   privada persistente, PostgreSQL/Redis/workers y escaneo siguen sin verificar.

No se cambia DNS, vhosts, document roots, WordPress, SMTP, checkout o base de
producción para cerrar esta revisión local.
