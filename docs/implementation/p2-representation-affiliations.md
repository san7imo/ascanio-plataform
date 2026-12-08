# P2 — Representación, afiliaciones y evidencia

Estado al 7 de diciembre de 2026 (America/Bogota): integrado mediante [PR #20](https://github.com/san7imo/ascanio-plataform/pull/20), main 9b131a9, con CI PHP 8.3/8.4 y auditorías aprobados antes del merge. Este documento conserva el corte funcional de P2; el siguiente paquete es [R1-A](r1-composition-ownership.md).
Base main a087f7f, C3 integrado mediante PR #19 con CI PHP 8.3/8.4 aprobado.

## Aceptación y decisiones de alcance

- Registros privados provisionales de representación y afiliación, en borrador.
  No certifican identidad/facultades, firman por terceros, activan mandatos,
  derechos o acceso. No hay asociación a cuentas por nombre/correo/IPI.
- Relación dirigida: representante y representado son TenantParties locales
  distintas. Tipo management/representation/agency/other, facultad declarada,
  vigencia, territorio y procedencia opcionales. Alcance explícito sobre la
  contraparte representada o un Work/Recording/ArtistProfile/Release concreto,
  mediante FKs tipadas. Sin alcance tenant-wide implícito ni propagación.
- Afiliación: contraparte y organización local distinta; tipo sociedad de gestión,
  publisher, asociación profesional u otro; referencia textual, alcance de
  derechos declarado, territorio, vigencia y procedencia opcionales. No genera
  shares, ownership o registro ante sociedades. PR/MR/SR no se normalizan ni
  interpretan: el alcance es texto explícito pendiente de verificación.
- Se reutiliza la organización provisional de TenantParty; no se crea ahora un
  directorio global de sociedades ni se inventa society_id oficial. Un futuro
  catálogo de referencia requiere vínculo verificado. Esto concreta el campo
  conceptual society_id del README sin cambiar la identidad/tenancy acordadas.
- Capacidades privadas diferenciadas de consulta/alta/edición para cada tipo,
  además de parties.view/view_private y contexto de membership. Sin grants
  externos de representación ni expansión automática de permisos de catálogo.
- Nombres capturados, revisiones append-only, lock y versión optimista. Las fechas
  admiten borradores incompletos; si ambas existen, fin no precede inicio. Nunca
  se infiere que estar dentro del intervalo prueba autoridad legal vigente.
- Cambiar referencias de catálogo exige lectura tenant-wide del tipo concreto.
  Sin ella se conservan vínculos ocultos; tampoco se filtran IDs/nombres por
  formularios o historial. Listas/búsquedas/conteos aplican la misma autorización.
- Parties posee pivotes de evidencia por revisión, con FK real a DocumentVersion
  exacta del mismo tenant. Un enlace nuevo exige lectura de documento y estado
  clean. Las evidencias anteriores se conservan y una versión luego no disponible
  no autoriza descargar. Sin documents.view se omite toda la proyección/contador
  de evidencia y un editor conserva sus vínculos al guardar metadata.
- Cada descarga reautoriza en Documents; un vínculo P2 nunca concede bytes.
  Revisiones y vínculos históricos no se editan ni borran. Auditoría redactada.
- Pruebas PostgreSQL A/B, campos/permisos, FKs, historial, upgrade, concurrencia,
  runtime restringido, evidencia/descargas y regresión existente; navegador
  sintético y checks reales. Reportar solo lo ejecutado.

## Exclusiones

Verificación legal de representación/identidad, claims, facultad de firma,
activación/cesión/administración de derechos, porcentajes, contratos, CWR, comercio,
distribución y publicación. O0/O1 y archivos reales siguen pendientes. Solo los
tests aislados usan documentos/adaptadores sintéticos; no habilitarlos en demo.

## Comportamiento entregado

`/workspaces/{workspace}/party-relationships` y `party-affiliations` ofrecen alta,
lista/búsqueda paginada, detalle, edición e historial. La navegación muestra
Relaciones/Afiliaciones solo con sus capacidades privadas. Son agregados de
Parties; no modifican la ficha P1, identidad global, memberships o grants.

ConnectionKind contiene dos tipos fijos, con modelos/tablas y capacidades
concretos. SavePartyConnection posee validación y mutación transaccional;
policies exigen contexto activo, tenant.view, parties.view/view_private y la
capacidad de esa operación. Un modelo/tipo inconsistente se deniega. El scope
assigned_resources no autoriza estas fichas sin una asignación soportada.
No existe portal externo ni un grant libre de representación.

Las relaciones capturan nombres de representante/representado; las afiliaciones,
nombres de contraparte/organización. Cambiar los nombres de P1 no propaga esos
cambios a los registros ni su historia. Se requiere una referencia local distinta
y la organización de afiliación debe estar declarada como organización al guardar.
No se decide validez jurídica por el tipo o nombre de una ficha provisional.

Los formularios admiten datos incompletos, sin vigencia territorial/económica
inventada. Una referencia textual conserva ceros iniciales; los alcances PR/MR/SR
se transcriben como texto explícito y no alimentan porcentajes/registro. La fecha
final no puede preceder al inicio si ambos existen. Status permanece draft; no
hay transición a representación verificada, mandato activo o firmante autorizado.
La vigencia declarada no se usa como permiso de acceso ni autoridad legal.

El alcance sobre catálogo usa columnas Work/Recording/ArtistProfile/Release
reales y excluyentes. CatalogReferenceQueries, propiedad de Catalog, devuelve
solo referencias del tenant cuyo tipo tiene lectura tenant-wide. Si falta esa
capacidad, se omiten IDs y nombre del recurso en detalle/formulario/historial y
el editor conserva el vínculo sin poder cambiarlo. La relación no abre el
catálogo relacionado ni otros releases por coincidencia de artista/nombre.

Listas y búsquedas consultan únicamente nombres capturados, tras la misma
policy privada; no permiten buscar por contacto, facultades, referencia de
afiliación, procedencia o documento oculto. Las opciones incluyen hasta 200
contrapartes/recursos autorizados más los ya usados. No se busca User/Party global.

### Evidencia exacta e historia

EvidenceVersionQueries es una consulta concreta de Documents, independiente de
Parties. Seleccionar una evidencia nueva requiere documents.view, misma custodia
y versión clean. No se concede documents.download: cada enlace de descarga usa
el endpoint autenticado D1 que vuelve a comprobar autoridad, estado y bytes.
La UI emplea navegación normal para descargar, sin prefetch o URL pública.

Cada guardado crea una revisión completa y pivotes de evidencia con FKs a sus
DocumentVersions exactas. Omitir evidencia conserva las selecciones actuales;
retirarla o cambiarla genera una revisión distinta y preserva las anteriores.
Sin documents.view se omiten evidencia/IDs/checksums/conteos de detalle e historia,
y se ignora un array vacío al guardar metadata; un intento no vacío se rechaza.
Las versiones anteriores no disponibles pueden conservarse como referencia,
pero no se usan para autorizar nuevas descargas ni validar facultad legal.

El snapshot inmutable congela el conjunto exacto de IDs. Triggers diferidos
comprueban al commit que ese conjunto coincide con los pivotes tipados completos.
Impedir UPDATE/DELETE/TRUNCATE por sí solo no bastaría: también se rechaza INSERT
de evidencia adicional a una revisión antigua o una revisión con enlaces faltantes.
La comprobación usa privilegios invoker, sin elevar la conexión runtime.

Actor, tenant y agregado se bloquean antes de revalidar permisos/versión. Una
edición concurrente obsoleta falla; no sobreescribe ni hace merge silencioso.
Datos, revisión, pivotes y auditoría se guardan en la misma transacción; un fallo
revierte el conjunto. La auditoría registra IDs/versión/revisión, sin facultades,
notas, nombres, referencias, documentos completos o secretos en changes. Fechas
UTC de revisión se muestran en zona del workspace; las vigencias son días declarados.

## Migración y operación

2026_12_07_000003 añade seis tablas privadas: party_relationships,
party_affiliations, sus dos tablas de revisiones y sus dos tablas de evidencia.
Tenant es obligatorio en padres, revisiones y pivotes. Incluye FKs compuestas,
CHECK de fechas, draft, extremos distintos y alcance tipado, índices y unicidad
por versión. Revisiones/pivotes rechazan mutación/borrado/truncado y conservan
el conjunto de evidencia al cerrar la transacción.

El backfill agrega seis capacidades solo al bundle owner protegido, audita
access.party_connections.upgraded y conserva roles ordinarios, epochs y grants
previos de C3. No añade permisos por ser representante/afiliado. Down solo admite
esquema prístino; historia/procedencia/propuestas requieren migrar hacia adelante.
Las pruebas históricas retiran P2 antes del esquema al que ahora referencia.
No se reescribe ninguna migración compartida ni se agregan dependencias.

El [procedimiento runtime](../operations/postgresql-runtime-role.md) añade DML
sobre los dos padres y solo SELECT/INSERT en las cuatro tablas históricas.
Se verifica con un LOGIN PostgreSQL restringido real. Una operación futura
requiere entorno autorizado, migrador separado y pausa de escritores/workers.
No se ejecutaron operaciones en Kroma.

La migración solo se aplicó a la demo ascanio local, con guards de entorno,
loopback/puerto/base y uploads deshabilitados. Se conservaron cuentas, espacios,
catálogo e historia; se añadieron una organización, una relación y una afiliación
sintéticas con dos revisiones cada una. No se subieron archivos de demo ni se
instalaron adaptadores sintéticos fuera de los tests protegidos de ascanio_test.

## Verificación y siguiente paso

La [evidencia de navegador](../references/p2/README.md) contiene informe, tres
muestras de viewport y hashes de las 12 vistas a 1440/390 px. Comprueba altas y
ediciones de ambos tipos, alcance Work conservado, referencia con ceros, fechas
opcionales, dos revisiones, historial por teclado, búsquedas vacías y raíz
pública sin props privadas. No hubo overflow horizontal ni excepciones JS.
La fuente externa se bloqueó solo en el perfil de QA por latencia; se muestra
fallback. No se afirma auditoría WCAG, escaneo de producción o verificación legal.

PostgreSQL comprueba aislamiento A/B, permisos privados y scopes, cambio de
workspace, ausencia de vínculos por correo, targets tipados, IDs/labels ocultos,
concurrencia, nombres capturados, rollback de auditoría, fechas/estado/FKs,
revisiones/pivotes inmutables y conjunto exacto al commit, evidencia por versión,
descarga independiente/revocable, archivos no disponibles, upgrade y runtime.

Después de integrar P2 corresponde preparar el paquete R1: naturaleza,
base, derecho, territorio, vigencia, evidencia y prerrequisitos de activación.
P2 no resuelve esas decisiones ni autoriza inferir porcentajes, mandatos, firma
o CWR. El hito 2 conserva su pendiente operativo D1/O1 y no declara producción.

### Checks ejecutados

7 de diciembre de 2026, PHP 8.4, PostgreSQL y Redis locales:

- `composer run ci:check`: aprobado, salida 0, **284 pruebas / 5388 aserciones**.
  Incluye Pint, lint, formato, tipos, tooling, regresión Foundation/Parties/
  Documents/C1–C3/P2 y auditorías Composer/npm sin avisos.
- Pint comprobado además sobre una lista explícita de los **254 archivos PHP**
  con caché nueva; aprobado tras la revisión final de tipos en policies.
- `PHP_BINARY=php8.4 npm run build`: aprobado, sin cambios de dependencias.
- 12 vistas Chrome con datos sintéticos, tres muestras de viewport inspeccionadas,
  hashes de evidencia, enlaces/fences Markdown y git diff --check revisados.

PHP 8.3 se comprobó en la matriz remota del PR, no localmente. P2 está integrado; O0/O1, datos/archivos reales y verificación
jurídica siguen pendientes. No se ha desplegado ni comprado ningún servicio.
