# C1 — Obras y créditos de composición

Estado al 7 de diciembre de 2026: integrado mediante [PR #17](https://github.com/san7imo/ascanio-plataform/pull/17), main d8e5fec. CI PHP 8.3/8.4 y auditoría de dependencias aprobados antes del merge. Los checks de entrega inferiores conservan su corte de C1; C2 tiene su [entrega separada](c2-recordings-artists.md).
Base: main b8257d3 (PR #16 integrado). Trabajo acotado a C1; C2/C3, Rights,
porcentajes, firma y CWR no forman parte de esta entrega. ADR 0003 retoma el core
sin integrar compra WordPress ni condicionar catálogo a PUB2/PUB3.

## Criterios de esta entrega

- Work es la composición. Alta, búsqueda/listado, detalle y edición de borradores
  con título, títulos alternativos, idioma, letra e ISWC declarados opcionales.
  No exige grabación, release, ISRC/UPC, registro o ISWC ni valida titularidad.
- Créditos a TenantParties locales existentes: compositor, letrista, arreglista
  o adaptador/traductor. No son shares ni generan derechos, grants o cuentas.
  El nombre acreditado queda capturado al guardar, con revisión inmutable.
- Escritura transaccional, versión optimista y lock de obra; una edición obsoleta
  no sobrescribe metadata/créditos. Revisión y auditoría no registran tokens ni
  letras completas en el log de cambios.
- Scope tenant obligatorio en obras/créditos/revisiones. Buscar y contar usa la
  misma autorización que abrir/editar. FKs compuestas para todos los hijos.
- Grants e invitaciones añaden Work como FK real alternativa a DocumentVersion;
  exactamente un objetivo y correspondencia con invitación en PostgreSQL.
- Invitación de obra: resumen (título/idioma/ISWC), créditos explícitos (también
  nombres/roles de todos los créditos de esa obra), o edición para un miembro
  activo del custodio. Resumen/créditos no divulgan letra, contactos ni notas.
  Edición requiere además rol con capacidad y alcance asignado/tenant. Un grant
  de edición nunca da acceso al resto del catálogo ni a fichas privadas.
- Emisor necesita compartir y delegar las capacidades vigentes. MFA para emitir;
  aceptación única por destinatario verificado, expiración/revocación, correo
  cifrado tras commit y revalidación del emisor/recipiente. El destinatario
  externo usa un portal de obras compartidas sin membership automática.
- Las obras compartidas son borradores actuales, no snapshots contractuales:
  pueden cambiar mientras el acceso esté vigente. La invitación lo explica.
  No se permite editar por el portal externo; la edición requiere contexto de
  membership del custodio y grant vigente sobre esa obra.

## Verificación y límites

PostgreSQL: aislamiento A/B en listas, búsquedas, conteos, rutas y créditos;
proyecciones summary/credits/editor; capability sin alcance; misma cuenta en
varios espacios; emisor/destinatario revocados; versión obsoleta, concurrencia,
rollback transaccional y revisiones/FKs protegidas. Conservar regresión G1.
Ejecutar scripts reales de CI, tipos, build y auditorías. Solo datos sintéticos;
O0/O1, publicación y archivos reales continúan pendientes. La revisión visual
institucional es suficiente para esta etapa, sin certificar producción.

## Entrega y operación local

Rutas del custodio: `/workspaces/{workspace}/works`, alta, detalle, edición y
compartir. Entrada desde WorkspaceNav; el portal `/shared-works` se ofrece
separadamente en el sidebar. Conserva el mismo login Fortify. El editor muestra
hasta 200 contrapartes autorizadas más las ya acreditadas en la obra; sin acceso
a Parties solo permite conservar/reacreditar referencias ya visibles en esa obra.
No consulta nombres/contactos de otros espacios ni vincula cuentas.

`SaveWork` posee las mutaciones y créditos. `WorkAccess` aplica la misma selección
a listas, búsquedas, conteos y binding; `WorkPolicy` añade permisos por acción.
El grant de edición exige membership activa y capacidad de edición con alcance
válido. Resumen/créditos son accesos independientes: revocar una membership no
revoca por sí solo ese grant de lectura. El historial solo es visible mediante
lectura tenant-wide del custodio, no mediante grants externos.

`ShareWork` y las consultas tipadas de IdentityAccess reutilizan el consumo,
correo cifrado tras commit y limpieza de contexto de G1. `ResourceSharingAuthority`
combina explícitamente DocumentVersion y Work; no acepta tipos/IDs arbitrarios.
DocumentSharingAuthority excluye filas Work para impedir que un grant de obra
aparezca como documento o permita descargas. El portal de obras compartidas es
solo lectura, sin editar, historial, documentos, contactos o datos privados de
las contrapartes. Los créditos completos requieren selección explícita.

Auditoría: work.created/updated/viewed/shared_viewed e invitaciones con actor,
tenant, recurso, versión y proyección; no incluye letra, contraseña, código MFA,
correo o token en changes. Los timestamps se guardan UTC y las revisiones y
vencimientos se muestran en la zona del workspace.

### Migración

2026_11_29_000001 crea works, work_contributors, work_revisions y el catálogo
mínimo contributor_roles. Añade work_id nullable en invitaciones/grants, conserva
DocumentVersion y exige exactamente un objetivo, proyección/capacidad coherentes
y la FK compuesta al objetivo de la invitación. Revisiones inmutables y créditos
con FKs tenant/work/contraparte y posiciones únicas. No crea tablas de recording,
release, derechos o contrato ni reescribe migraciones compartidas.

El backfill agrega cuatro capacidades solo al bundle owner protegido y registra
un evento de migración; no altera roles ordinarios ni epochs existentes, para
conservar colaboración de documentos vigente. Pausar escritores/workers al
aplicar en un futuro entorno autorizado. Down solo sobre esquema prístino:
historial, propuestas de roles o procedencia impiden borrado y exigen migración
hacia adelante. El [procedimiento runtime](../operations/postgresql-runtime-role.md)
añade permisos explícitos de lectura/escritura para las tablas nuevas y solo
SELECT/INSERT para revisiones. El LOGIN restringido se comprueba en PostgreSQL.

La base **local** ascanio conserva la cuenta y workspace de demostración y ya
recibió G1/C1. La cuenta demo había sido creada por código nuevo antes de aplicar
G1, con documents.share provisionado anticipadamente. Se reconstruyó ese único
permiso del bundle sintético, dentro de una transacción con guards local/loopback,
sin otros usuarios/roles/invitaciones, para permitir la migración G1 original y
su backfill auditado. No se modificó una migración compartida ni se borraron
usuarios, obras, documentos o auditoría. Este ajuste es específico de la demo;
no es un procedimiento autorizado para producción.

### Evidencia de navegador

El [informe local](../references/c1/review.json) registra ocho vistas a 1440/390 px:
alta, detalle, listado, gate de compartir y portal vacío; sin desbordamiento.
Se creó una contraparte sintética, una obra sin ISWC/recording con un crédito,
se editó con dos revisiones y se probó búsqueda vacía y regreso a raíz pública
sin props de cuenta/obras. No hubo correo, compras, archivos reales ni envío
externo. El gate MFA de compartir se mantuvo; no se activó MFA en la cuenta demo
para evitar cambiar su acceso. Compartir/aceptar/proyecciones/revocación se
verifican con fixtures PostgreSQL, no con un SMTP real.

La fuente externa heredada de la plantilla privada (fonts.bunny.net) sufrió
latencia durante QA y se bloqueó solo en el navegador de prueba con perfil
exclusivo. Las capturas muestran el fallback tipográfico; no acreditan la carga
de esa fuente externa. No se modificó el runtime del sitio para silenciarla.
Las tres muestras versionadas son de viewport; las ocho capturas locales están
en .local/c1-review. No se afirma una auditoría WCAG completa.


### Revalidación del 7 de diciembre

El [informe de revalidación](../references/c1/revalidation-dec07.json) vuelve a
comprobar las ocho vistas locales con los parches actuales, sin crear nuevas
obras ni modificar las existentes. Comprueba crédito conservado en edición,
dos revisiones, fechas con zona America/Bogota y gate MFA. Verifica también que
listado/producto/planes públicos no ofrecen rutas comerciales ni props privadas.
Las tres muestras versionadas se actualizaron con este recorrido; se conserva
el primer informe del 29 de noviembre como evidencia del alta/edición inicial.
El bloqueo de la fuente externa se limita al navegador de QA y queda registrado.

La [revalidación P0](../security/dependency-maintenance.md#revisión-del-7-de-diciembre-de-2026)
aplica cinco actualizaciones de seguridad dentro de las ramas existentes. No
introduce dependencias funcionales nuevas, proveedores, pagos, datos reales o
cambios de hosting. Las nuevas altas conservan el estado draft desde su primer snapshot.


### Checks de entrega ejecutados

7 de diciembre de 2026, PHP 8.4 / PostgreSQL / Redis locales:

- `composer run ci:check`: aprobado, **221 pruebas / 3759 aserciones**; incluye
  Pint, lint, formato, tipos, tooling y auditorías Composer/npm sin avisos.
- `PHP_BINARY=php8.4 npm run build`: aprobado con el lockfile final.
- Composer validate --strict y check-platform-reqs: aprobados.
- Revalidación Chrome de ocho vistas, historial por teclado, gate MFA y
  navegación pública sin compra ni datos privados: aprobada, con el límite
  tipográfico de QA descrito. Revisión de tres capturas de viewport.
- Enlaces/fences Markdown, hashes de muestras y git diff --check revisados.

PHP 8.3 se comprobó en la matriz remota de CI, no localmente. La integración
de C1 no declara C2 ni despliegue terminado.
