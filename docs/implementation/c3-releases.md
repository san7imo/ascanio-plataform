# C3 — Releases y ocurrencias ordenadas

Estado al 7 de diciembre de 2026 (America/Bogota): integrado mediante [PR #19](https://github.com/san7imo/ascanio-plataform/pull/19), main a087f7f, con CI PHP 8.3/8.4 y auditoría aprobados antes del merge. Este documento conserva el corte funcional de C3; [P2](p2-representation-affiliations.md) tiene entrega separada.
Base: main a6d82f2, C2 integrado mediante PR #18 con CI PHP 8.3/8.4 aprobado.

## Alcance y aceptación

- Release es un borrador local de lanzamiento: título obligatorio y tipo, UPC y fecha
  opcionales. No publica ni distribuye música, no requiere UPC, audio o derechos.
- Recording–Release es N:M mediante ocurrencias: una grabación puede figurar
  en varios releases e incluso repetirse en posiciones distintas del mismo.
  Disco/posición son enteros positivos, únicos dentro del release. Borradores
  pueden estar vacíos o tener huecos; no se inventa una secuencia industrial.
- Cada ocurrencia captura título y nombre de versión de la grabación. Reordenar
  conserva la ocurrencia y su nombre capturado; cambiar su grabación captura el
  nuevo nombre. Editar la fuente no modifica la historia del release.
- Solo lectura tenant-wide de grabaciones permite gestionar sus referencias.
  Un editor de metadata sin esa facultad conserva el tracklist sin recibir IDs
  de grabaciones ni poder alterarlo. No se consulta otro tenant para validar IDs.
- Mutaciones transaccionales con lock/versionado optimista; revisiones inmutables.
  Tenant obligatorio y FKs compuestas para release, ocurrencias y revisiones.
- Grant/invitación Release con FK real y CHECK de objetivo único. Resumen,
  divulgación explícita de lista de pistas y editor dependiente de membership.
  Compartir release nunca abre Recording, Work, ArtistProfile, archivos o cuentas.
- Tokens hash, destinatario verificado, consumo único, MFA al compartir, correo
  cifrado tras commit y autoridad actual revalidada; portal separado de releases.
- PostgreSQL comprueba A/B, referencias/orden/versiones, concurrencia, upgrade,
  runtime restringido y proyecciones/revocación. Verificar scripts reales de
  backend/frontend y navegador con fixtures sintéticos; reportar solo ejecutados.

## Límites

Sin distribución, DSP, audio/portadas, documentos, derechos/splits, contratos,
firma, CWR, comercio o publicación pública. O0/O1 y archivos reales pendientes.
No hay acceso por coincidencia de nombre ni propagación a grabaciones vinculadas.
No se cambia una migración compartida ni dependencias. Después de C3 sigue P2;
el cierre total del hito 2 y la operación de producción continúan pendientes.

## Comportamiento entregado

Las rutas `/workspaces/{workspace}/releases` permiten listar/buscar, crear,
consultar, editar y compartir. WorkspaceNav incorpora Lanzamientos y el sidebar
separa `/shared-releases` de los portales de grabaciones, obras y perfiles.
ReleaseEdit permite añadir/quitar ocurrencias, indicar disco/posición o cambiar
el orden con botones accesibles por teclado. No añade pantalla de distribución.

Los tipos opcionales son single, EP, álbum, compilación y otro. UPC es una cadena
opcional declarada, no una validación de titularidad/registro. No hay unicidad
global ni de tenant para ese identificador. La fecha es un día de calendario
opcional, sin publicar por alcanzarlo. Todas las altas comienzan en draft.

SaveRelease posee la mutación y valida también llamadas directas. Bloquea actor,
tenant y release, vuelve a comprobar autoridad, exige versión actual y captura
las grabaciones del mismo espacio. Una auditoría fallida revierte metadata,
lista y revisión. La competencia entre dos editores deja una edición válida y
un rechazo obsoleto. No se resuelve sobreescribiendo la última versión recibida.

Cada ocurrencia tiene UUID estable. Disco 1–999 y posición 1–9999 deben ser
únicos por release/disco; se admiten huecos y hasta 500 filas en un borrador.
Repetir la grabación no repite una identidad musical: son apariciones distintas.
Reordenar conserva título/versión capturados si la grabación sigue siendo la
misma. Sustituir la referencia captura la nueva fuente. La historia no cambia
al renombrar Recording y el detalle distingue el nombre capturado de abrir
la ficha actual de grabación cuando existe permiso independiente.

CatalogAccess y policies comparten el scope de binding, lista, búsqueda y conteo.
CatalogKind añade solo Release como tipo fijo del servidor, con modelo/tabla/FK
concretos. Los clientes no eligen tipos, tenants, propietarios o estados.
ReleaseQueries y ReleaseInput poseen la proyección/opciones/validación específica;
no se convierte Catalog en un repositorio polimórfico de IDs arbitrarios.

Gestionar referencias exige lectura tenant-wide de grabaciones. Las opciones
incluyen hasta 200 grabaciones autorizadas más las ya vinculadas. Sin ese permiso
el editor conserva la lista existente al guardar metadata y no recibe sus IDs;
un payload no vacío forjado se rechaza. Omitir tracks también conserva la lista.
El historial exige lectura tenant-wide de releases y elimina IDs de grabación y
ocurrencia al serializar revisiones.

### Proyecciones y colaboración

| Proyección | Datos que se comparten | Condiciones |
|---|---|---|
| summary | Título, tipo, UPC/fecha declarados, draft y revisión | Sin pistas ni su conteo |
| tracks | Resumen y lista completa: disco, posición, título y versión capturados | Divulgación explícita; sin IDs/links de grabación |
| editor | Metadata y lista del release actual | Membership activa; editar requiere además capacidad y alcance sobre ese release |

Los portales externos son de consulta, incluso con editor. La edición ocurre
desde la membership del custodio y no habilita gestionar grabaciones sin su
permiso independiente. No hay historial ni navegación hacia Recording, Work,
ArtistProfile, archivos, contactos o notas privadas por aceptar un grant Release.
Los borradores compartidos pueden cambiar hasta revocación/vencimiento y la
invitación describe expresamente el contenido recibido antes de aceptar.

Compartir requiere MFA nuevo, autoridad delegable y destinatario exacto. Se
reutiliza consumo atómico/único, token hash, correo cifrado después de commit,
generaciones de reenvío y revalidación del emisor/recipiente. Revocar membership
elimina editor, pero un grant independiente de lectura conserva su propia
vigencia/procedencia. Retirar autoridad del emisor invalida aceptación, listado,
detalle y entrega pendientes. Los workers limpian contexto también en denegación.
La auditoría registra actor/tenant/recurso/versión/proyección y revisión, sin
lista completa, tokens, password, código MFA o correo del invitado en changes.

## Migración y operación

2026_12_07_000002 crea releases, release_recordings y release_revisions, privadas
con tenant_id, FKs compuestas, índices y orden único. PostgreSQL protege versión,
estado y posiciones; los triggers prohíben UPDATE/DELETE/TRUNCATE de revisiones.
Invitaciones/grants añaden release_id real, FK al objetivo de la invitación y
CHECK de exactamente uno entre cinco objetivos existentes; tracks solo es válido
para release. Work/DocumentVersion/Recording/ArtistProfile conservan sus reglas.

El backfill agrega cuatro capacidades únicamente al bundle owner protegido,
registra access.releases.upgraded y conserva roles ordinarios, epochs y grants
anteriores. El upgrade prueba snapshots/accesos C2 intactos. Down solo admite
esquema prístino; datos, procedencia o propuestas de roles exigen migración hacia
adelante. Las pruebas históricas retiran primero esta nueva dependencia para
seguir comprobando los esquemas originales. No se edita migración compartida.

Un futuro entorno autorizado requiere pausa de escritores/workers y los
[grants runtime explícitos](../operations/postgresql-runtime-role.md). La demo
local ascanio recibió la migración con guard local/loopback/base/puerto y sin
reset. Conserva cuentas, workspaces, obras, perfiles y grabaciones, y añade dos
releases sintéticos. DOCUMENT_UPLOADS_ENABLED sigue false. No hubo operaciones
ni conexiones en Kroma, nuevas dependencias o cambios de lockfiles.

## Verificación

La [evidencia de navegador](../references/c3/README.md) conserva informe y tres
muestras de viewport con hashes: ocho vistas a 1440/390 px, dos altas, reutilizar
una grabación, reordenar ocurrencias con IDs/nombres conservados, dos revisiones,
historial por teclado, búsqueda vacía, gate MFA y raíz pública sin props privadas.
Sin overflow horizontal ni excepciones JS. La fuente externa solo se bloqueó en
el navegador de QA por latencia; se muestra fallback. No se acredita WCAG completo,
SMTP ni Kroma y no se activó MFA en la cuenta demo.

Las pruebas PostgreSQL cubren A/B, roles/scopes, proyecciones, ausencia de acceso
transitivo, referencias forjadas, nombres capturados, orden, versión obsoleta,
rollback de auditoría, concurrencia, constraints/historia, consumo/replay/expiry,
MFA nuevo, revocación/autoridad, correo cifrado/revalidado y runtime restringido.
La entrega no cierra P2/O0/O1 ni autoriza Rights o una publicación en producción.

### Checks ejecutados

7 de diciembre de 2026, PHP 8.4, PostgreSQL y Redis locales:

- Regresión completa: **264 pruebas / 4826 aserciones**, incluidas Foundation,
  Parties, Documents, C1/C2 y C3; 71 casos de catálogo/runtime/concurrencia
  aprobados previamente, más dos casos nuevos de MFA/entrega de releases.
- `composer run ci:check`: Pint, lint, formato, tipos, tooling, suite y auditorías
  Composer/npm. Auditorías sin avisos; sin nuevas dependencias ni lockfiles.
- `php8.4 vendor/bin/pint --test`: aprobado. Tras corregir el espacio señalado
  por CI en ReleaseMigrationTest, se comprobó además una lista explícita de
  241 archivos PHP versionados con un archivo de caché nuevo: aprobado.
- `PHP_BINARY=php8.4 npm run build`: aprobado; tipos y frontend comprobados.
- Ocho vistas Chrome y tres muestras de viewport inspeccionadas, con el límite
  tipográfico descrito. Hashes, enlaces/fences Markdown y git diff --check revisados.

PHP 8.3 se comprobó en la matriz remota del PR, no localmente. C3 está integrado.
Después sigue P2 (representación, afiliaciones
y evidencia tipada), sin implementar aún Rights, firma o CWR.
