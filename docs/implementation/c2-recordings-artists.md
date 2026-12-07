# C2 — Grabaciones y perfiles artísticos

Estado al 7 de diciembre de 2026 (America/Bogota): implementado y validado
localmente en feat/catalog-recordings-artists e integrado mediante [PR #18](https://github.com/san7imo/ascanio-plataform/pull/18), main a6d82f2. CI PHP 8.3/8.4 y auditoría aprobados antes del merge. Este documento conserva el corte funcional de C2; [C3](c3-releases.md) tiene entrega separada.
Base: main d8e5fec, C1 integrado mediante PR #17. Alcance: C2; no releases,
derechos/splits, distribución, contratos, archivos de audio o publicación.

## Aceptación

- Recording es una grabación/master, distinta de Work. Borrador con título,
  nombre de versión, duración en milisegundos, ISRC y explicit opcionales.
  No inventar identificadores ni exigir obra, release, audio o registro previo.
- Relación N:M Recording–Work declarada; no ownership. Modificar esos vínculos
  requiere lectura tenant-wide de obras. Un editor sin esa capacidad conserva
  los vínculos existentes sin recibir sus IDs, títulos o conteos privados.
- Créditos de grabación a TenantParties locales, con nombre capturado y perfil
  artístico opcional. Roles de grabación y composición tienen contexto de BD.
- ArtistProfile solo/group/project, nombre, alias y bio opcional; integrantes
  locales múltiples. Los borradores incompletos se permiten. Un integrante no
  es una membership de acceso, representante legal ni una cuenta de User.
- Editar conserva revisiones inmutables y rechaza versiones obsoletas con lock.
  Fechas UTC con visualización en zona del workspace. No propagar ediciones de
  contraparte/perfil a nombres ya capturados ni a revisiones anteriores.
- Grants/invitaciones añaden FKs reales Recording/ArtistProfile al CHECK de
  objetivo único y FK de objetivo de invitación. Resumen, créditos/integrantes
  explícitos y editor de membership activa con capacidad y alcance válidos.
- Un grant de perfil no concede grabaciones donde aparezca ese nombre o ID;
  un grant de grabación no concede obras/perfiles vinculados ni fichas privadas.
  Los portales compartidos solo consultan el objetivo/proyección autorizados.
- Emisor/destinatario vigentes, MFA al compartir, tokens hash/expiración/consumo
  único, revocación, correo cifrado después de commit y contexto limpio.
- PostgreSQL prueba A/B en CRUD/listas/búsquedas/conteos/referencias; scopes,
  proyecciones, autoridad revocada, inmutabilidad, FKs, upgrade y concurrencia.
  Regresión completa C1/G1, Pint/lint/formato/tipos/build/auditorías. Solo datos
  sintéticos; O0/O1 y cargas reales permanecen pendientes.

## Decisiones locales de implementación

Los vínculos son declaraciones sin porcentajes ni efecto jurídico. La asociación
con un perfil en un crédito requiere lectura tenant-wide de perfiles; sin ella,
el editor omite esa referencia y el servidor conserva el vínculo ya acreditado.
Compartir créditos permite ver nombres/roles y nombres artísticos capturados,
no los IDs, bio, roster, contactos o registros relacionados. El historial de
custodia omite referencias a otros agregados y no se comparte por grants.

## Comportamiento entregado

Las rutas del custodio son `/workspaces/{workspace}/recordings` y
`/workspaces/{workspace}/artists`, con alta, búsqueda/lista paginada, detalle,
edición, historial y compartir. Se ofrecen desde WorkspaceNav. Los portales
`/shared-recordings` y `/shared-artists` están separados del workspace y del
portal de obras; no crean membership ni permiten editar desde el portal externo.
Todos usan el mismo login Fortify. Los formularios y mensajes son españoles.

Recording guarda título, versión nominal, duración opcional entera en ms,
ISRC declarado opcional y explicit desconocido/sí/no. La interfaz acepta segundos
y muestra minutos/segundos/milisegundos. No valida registro o titularidad por
tener un identificador. ArtistProfile admite solista, grupo o proyecto, nombre,
alias, bio opcional y cero o varios integrantes en borrador. Los integrantes
son TenantParties del mismo espacio; no se vinculan User/Party por coincidencia.

Los créditos admiten intérprete, productor, remixer e ingeniero, con contraparte
local y perfil artístico opcional. Los nombres quedan capturados; una edición
de metadata conserva esos nombres, incluso si la contraparte/perfil cambia
después. Una referencia nueva captura su nombre actual. No se reescribe historia.
Las opciones del formulario están limitadas a 200 más las referencias ya usadas;
sin lectura de Parties solo se conservan contrapartes ya acreditadas.

SaveRecording y SaveArtistProfile poseen las mutaciones transaccionales. Lock y
versión optimista rechazan ediciones obsoletas. Las revisiones son append-only.
CatalogAccess aplica el mismo alcance a binding, listas, búsquedas y conteos;
las policies exigen contexto, capacidad y scope. CatalogKind contiene solo dos
tipos fijos definidos en servidor; el cliente no elige tabla ni tipo arbitrario.

Editar una grabación no concede lectura de obras o perfiles. La edición de
vínculos requiere lectura tenant-wide del tipo relacionado. Al faltar esa
capacidad, el backend conserva los vínculos existentes y no devuelve sus IDs
o títulos privados; el formulario los omite. Cambiar un crédito conserva su
perfil oculto solo para la misma pareja contraparte/rol, sin aceptar IDs forjados.
El historial del custodio requiere lectura tenant-wide y elimina IDs relacionados.

### Proyecciones y colaboración

| Proyección | Grabación | Perfil artístico |
|---|---|---|
| Resumen | Título, versión, duración, ISRC declarado, explicit y estado | Nombre, tipo, alias y estado |
| Créditos/integrantes | Añade nombres y roles acreditados y nombre artístico capturado | Añade nombres de integrantes declarados |
| Editor | Requiere membership activa y rol con capacidad/scope para editar ese recurso | Mismo requisito; incluye bio en la proyección editor |

Los grants externos no exponen IDs de contrapartes/perfiles/obras, contactos,
historial ni registros relacionados. Un perfil compartido no abre las grabaciones
donde interviene; compartir una grabación no abre sus obras o perfiles. La bio
no pertenece a resumen ni a divulgación de integrantes. Se comparten borradores
actuales, no versiones contractuales congeladas; la invitación lo explica.

Compartir exige MFA, capacidad y autoridad delegable actuales. IdentityAccess
reutiliza tokens hash, expiración, consumo atómico, revocación, destinatario
verificado y correo cifrado después del commit. El job revalida generación y
autoridad y limpia contexto. Un grant editor pierde vigencia con su membership;
los grants independientes de lectura siguen su propia autoridad/procedencia.
No se abre catálogo por representación, nombre artístico o coincidencia de ID.

La auditoría registra actor/tenant/recurso, acción, versión, revisión y proyección;
no incluye bio completa, tokens o credenciales en changes. Se corrigió además
la selección del título en la paginación de obras compartidas de C1: el scope
preseleccionaba columnas del grant. La regresión verifica el título autorizado.

## Migración y operación

2026_12_07_000001 crea siete tablas privadas: recordings, recording_works,
recording_contributors, recording_revisions, artist_profiles,
artist_profile_parties y artist_profile_revisions. Padres/pivotes/revisiones
tienen tenant_id, FKs compuestas e índices; los triggers rechazan UPDATE,
DELETE y TRUNCATE de revisiones. contributor_roles incorpora contexto work o
recording; los créditos usan FK compuesta y CHECK para impedir mezclar roles.
La consulta y formulario de C1 mantienen sus cuatro roles de composición.

Invitaciones/grants incorporan recording_id y artist_profile_id con FKs reales,
CHECK de exactamente un objetivo entre DocumentVersion, Work, Recording y
ArtistProfile, correspondencia con la invitación y checks de propósito,
capacidad y proyección. El guard de procedencia inmutable protege esas columnas.
No se reescribe ninguna migración anterior ni se crean tablas de Release/Rights.

Se agregan ocho capacidades view/create/update/share únicamente al bundle owner
protegido. Se registra access.recordings_artists.upgraded; no se cambian roles
ordinarios ni access_version existentes. La prueba de upgrade conserva snapshots
y grants de Work anteriores. Down solo admite esquema prístino sin datos,
historia/procedencia o propuestas: para una base usada corresponde avanzar con
otra migración. Un futuro entorno autorizado requiere pausa de escritores y
workers y los [grants runtime explícitos](../operations/postgresql-runtime-role.md).

La migración se aplicó únicamente a la demo local ascanio, con guard de entorno,
loopback/base/puerto y sin reset de usuarios/workspaces/datos. Se conserva la
cuenta demo, obras y contrapartes; se añadieron un grupo de dos integrantes y una
grabación sintéticos. La edición deja dos obras vinculadas y dos revisiones.
DOCUMENT_UPLOADS_ENABLED sigue false. No hubo conexiones ni cambios en Kroma.

## Verificación ejecutada

7 de diciembre de 2026, PHP 8.4, PostgreSQL y Redis locales:

- `composer run ci:check`: aprobado, **247 pruebas / 4408 aserciones**. Incluye
  Pint, lint, formato, tipos, compatibilidad de tooling y auditorías Composer/npm
  sin avisos. No se añadieron dependencias ni cambios de lockfiles.
- 26 casos específicos/ampliados de C2: **620 aserciones**, incluidos upgrade y
  concurrencia Recording/ArtistProfile. La suite total comprueba además LOGIN
  runtime restringido y regresión de C1, Documents, Parties, Foundation e invitaciones.
- `PHP_BINARY=php8.4 npm run build`: aprobado.
- `php8.4 vendor/bin/pint --test`: aprobado sobre todos los archivos tras
  corregir tres espacios en las pruebas señalados por la primera ejecución de CI.
- PostgreSQL comprueba A/B, FKs/contexto de rol, referencias forjadas, revisión
  inmutable, edición obsoleta, nombres capturados, búsquedas/conteos, proyecciones,
  pérdida de autoridad, aceptación/revocación y ausencia de acceso transitivo.
- [Informe de navegador](../references/c2/review.json): 14 vistas a 1440/390 px,
  sin overflow horizontal ni excepciones JS. Alta de grupo y grabación, edición
  con vínculos/créditos conservados, historial por teclado, búsquedas vacías,
  gate MFA, portales separados y raíz pública sin props privadas. Tres muestras
  de viewport y hashes se conservan en el [inventario](../references/c2/README.md).

El navegador de QA bloqueó fonts.bunny.net solo en su perfil exclusivo por
latencia; las capturas muestran fallback y no prueban esa fuente externa. No
se alteró el runtime para ocultarlo. MFA siguió exigido; no se activó en la demo
ni se envió correo real. Colaboración se verifica mediante fixtures PostgreSQL,
no SMTP de producción. No se afirma auditoría WCAG completa ni operación Kroma.

C2 está integrado; el siguiente paquete es C3: Release y
ocurrencias ordenadas reutilizables de Recording. O0/O1, archivos reales,
despliegue, Rights, firma, CWR, PUB2/PUB3 y publicación siguen pendientes.
