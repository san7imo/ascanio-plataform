# R1-B — Titularidad general de masters

Fecha: 7 de diciembre de 2026, America/Bogota.
Estado: R1-B.1/R1-B.2 integrados mediante PRs #25/#26, main 081d2d7.
Perfil general de masters cerrado técnicamente, con CI PHP 8.3/8.4 aprobado
(350 pruebas / 7105 aserciones). El R1 general y la operación O0/O1 siguen pendientes.
Siguiente perfil elegido: [administración de composiciones](r1-composition-administration.md).
Decisiones del titular: [ADR 0005](../adr/0005-master-ownership-profile.md).

## Perfil acordado

| Dimensión | Regla |
|---|---|
| Recurso | Recording concreta del tenant; no Work, Release, ArtistProfile o nuevo agregado Master |
| Naturaleza | Titularidad general del master; separada de crédito, ingresos, administración y cobro |
| Perfil y base | master_general_v1, whole_master, total de la Recording = 100.000000 |
| Titulares | TenantParties locales elegidas expresamente; sin cuenta o identificador obligatorio |
| Decimales | Cadenas, seis decimales como máximo, NUMERIC(9,6), 0–100, sin floats o normalización |
| Alcance | Territorios canónicos e inicio/fin declarados por expediente; mundial/fin abierto explícitos |
| Confirmación | Versión completa, 100% exacto, fuentes disponibles, decisiones y justificación internas |
| Activación | Separada, con autoridad/MFA actuales, vigencia aplicable y sin solapamiento |
| Separación | Revisor y activador distintos de todos los preparadores/editores de esa versión |
| Firma | Sin exigencia universal por defecto; una exigencia de fuente sigue siendo obligatoria |

Los valores concretos se capturan en cada expediente. El perfil no asigna 100%
a un titular, no reparte por igual ni convierte desconocidos en cero. La misma
persona puede tener crédito sin ownership o ownership declarado sin crédito.

## Auditoría técnica de la base

Se revisaron los siguientes componentes reales antes de planear esta ampliación:

- CompositionOwnership, SaveCompositionOwnership, OwnershipInput, su policy y
  OwnershipReadiness están ligados a Work: work_id/work_title, whole_work,
  composition_general_v1 y rights.composition.*.
- La migración 2026_12_07_000005 bloquea Works y evalúa conflictos por work_id.
  Sus FKs, revisiones, correcciones y guards tampoco son intercambiables con
  Recording cambiando un ID o una etiqueta de UI.
- RecordingPolicy admite proyecciones de grants de catálogo. Esa consulta de
  catálogo no sustituye una capacidad privada Rights ni habilita sus porcentajes.
- OwnershipPercentage, OwnershipSnapshot y OwnershipConditions ofrecen primitivas
  reutilizables. ReviewEvidence pertenece a Documents y no depende de Work/Rights;
  verifica autorización y archivos exactos sin exponer rutas.

La implementación debe conservar el flujo R1-A aprobado y su historia. No se
reescriben migraciones ejecutadas ni se convierte el esquema de composición en
un contenedor con resource_type/resource_id libres.

## Contrato técnico

### Referencias y persistencia

R1-B.1 incorpora expedientes tipados de master con recording_id, capturas de título
/procedencia, perfil fijo y revisión optimista. Revisiones, titulares, países,
fuentes y requisitos llevarán tenant_id y FKs compuestas a padres reales del
mismo tenant. Los enlaces de revisión/activación y corrección apuntarán a
revisiones exactas del caso master, nunca a una Work o revisión de composición.

R1-B.1 usa master_ownerships y sus tablas de revisiones, titulares, países,
evidencia y requisitos. R1-B.2 añade las tablas tipadas de revisión/activación, enlaces de corrección y
guards de workflow, sin modificar los datos ejecutados de borradores.
Titulares se capturan con nombre/procedencia local; ediciones posteriores de
Parties o Catalog no reescriben esos snapshots o datos congelados.

No se crearán porcentajes paralelos editables fuera de la revisión fuente. No
se añade un source_split_version_id libre o FK a un SplitVersion aún inexistente.
Cuando R2 genere ownership, vinculará una fuente real transaccionalmente.

Se puede compartir código entre perfiles mediante contratos concretos o un
conjunto cerrado de tipos definidos por servidor, si las pruebas preservan sus
policies, tablas/FKs y proyecciones. El cliente no elige tabla, naturaleza o base.
No es necesario refactorizar todo Rights para iniciar el borrador tipado.

### Acceso y proyección

La lectura interna exige contexto autorizado, tenant.view, lectura tenant-wide
de Recording y rights.master.view. No basta RecordingPolicy.viewAny si su
resultado deriva de un grant de catálogo. Crear/editar añade parties.view y la
capacidad de operación; no abre contactos privados de contrapartes.

Solo se incorporan capacidades reales del paso entregado: view/create/update
para R1-B.1; confirm/activate con R1-B.2. Los upgrades amplían únicamente el bundle
owner protegido, con auditoría y conservación de epochs/grants existentes;
los roles ordinarios requieren delegación explícita y acotada.

Grants de Recording, Work, Release, ArtistProfile o documentos no conceden lectura
de Rights. Tampoco una representación P2, crédito, afiliación, similitud de título,
ISRC o email. No hay grants externos Rights en este paquete. Consultas, búsquedas,
conteos, paginación, historial y selectores aplican la misma custodia/policy.
Sin capacidad de documentos se omiten sus IDs, requisitos y datos sensibles;
las notas/decisiones documentales mantienen el control de descarga de R1-A.2.

### Completitud, historia y activación

Un borrador puede conservar null, suma parcial o superior a 100, territorio o
fechas ausentes. Confirmar requiere completar esos datos sin inferencias y un
100% exacto sobre la base whole_master. El total no cambia por cuántas Works se
vinculen, cuántos créditos haya o en cuántos Releases aparezca la Recording.

Fuentes y requisitos se sellan por revisión, con FK a DocumentVersion exacta del
mismo tenant. Debe impedirse INSERT tardío además de UPDATE/DELETE/TRUNCATE de
historia; nunca sustituir un conjunto de evidencias silenciosamente. Una fuente
nueva requiere estado limpio. Una referencia previa no disponible se conserva
como incidencia; no habilita confirmación/activación.

Confirmar/activar exigen otro operador, capacidad vigente, contraseña y TOTP nuevo.
MFA y mutación se consumen en la misma transacción. Reintentar la misma solicitud
es idempotente con autoridad revalidada; no duplica eventos ni aprobación.
Se registra actor, UTC, versión, hash, condiciones y justificación. No se guardan
contraseña/código en auditoría, props o historial del formulario.

Activar vuelve a verificar permiso de descarga, scan, bytes/checksum y condiciones
exactas. Una condición pendiente o exigencia de firma/representación sin resolver
bloquea. El mismo revisor elegible puede confirmar y activar, con códigos nuevos;
la organización debe asignar personas realmente distintas.

El catálogo territorial global fijado en R1-A.1 se reutiliza sin modificar su
snapshot. Fechas civiles inclusivas YYYY-MM-DD y día actual de la zona del
workspace, sin convertir fechas ausentes en límites infinitos. Se exige inicio
y fin explícitos o fin abierto elegido. Un día compartido cuenta como solapamiento.

El guard bloquea el agregado Recording y evalúa Recording/perfil/base, países
comunes o mundial y rangos de fechas. Dos recordings distintas de una misma Work
no entran en conflicto por ese vínculo; Work ownership y master ownership no
comparten el conjunto de porcentajes. Una versión futura puede confirmarse sin
retirar la actual, pero no activarse antes de su vigencia.

Correcciones crean otro borrador enlazado a la revisión congelada. No archivan ni
recortan el registro activado; un solapamiento conserva el conflicto y bloquea.
No se implementa extinción de derechos, resolución de disputas o sustitución
retroactiva por el mero hecho de preparar una corrección.

## Entregas ejecutables

| Paso | Alcance autorizado por la tarea del paso | Cierre |
|---|---|---|
| R1-B.0, esta preparación | Decisiones, auditoría de reutilización y matriz de aceptación | ADR 0005, este paquete y seguimiento actualizados; sin simular código master |
| R1-B.1, integrado PR #25 | Esquema y borradores privados tipados a Recording, porcentajes exactos, alcance, fuentes/requisitos, historia, permisos y formularios | Aislamiento/FKs, precisión, conjuntos sellados, versión optimista, migración, runtime, concurrencia y UI probados en PostgreSQL; no confirma/activa aún |
| R1-B.2, integrado PR #26 | Observaciones/revisión interna, confirmación, activación independiente, MFA, condiciones, corrección y conflictos | Caso válido con segundo operador; negativas, reintentos, concurrencia, evidencia actual y congelación probados; regresión R1-A incluida |
| Cierre R1-B | Regresión, capturas/documentación, integración | Ambos pasos completos; se distingue cierre técnico, integración y operación O0/O1 |

No se entrega todo R1 por cerrar R1-B. Autoría porcentual, administración/cobro,
otros perfiles, R2/R3, contratos y Registration conservan su alcance y decisiones.
No se pide proveedor de firma o receptor CWR para editar borradores privados,
ni se implementan esos procesos anticipadamente.

## Matriz de aceptación para la implementación

- Recording sin Work/Release, ISRC o audio; titulares provisionales sin User.
- Productor/intérprete acreditado con cero titularidad automática; titular
  declarado sin crédito; owner del tenant sin participación por su rol.
- Work con dos recordings y titulares distintos; cambiar vínculos/créditos o
  repetir un track en Release no copia, multiplica ni modifica participaciones.
- 0/100%, seis decimales, null, 33.333333, total parcial/superior, precisión
  excesiva, float/exponente, porcentaje negativo y titulares duplicados.
- A no puede consultar/mutar/buscar/contar historia o inyectar Recording,
  TenantParty, revisión, evidencia/requisito o corrección de B. FKs rechazan cruces.
- Mismo User cambia A/B sin permisos persistentes; scope ausente o revocado,
  assigned_resources sin asignación Rights y pérdida de capacidad fallan.
- Grants de Recording/créditos/editor, Work, Release o ArtistProfile no abren
  shares, archivos o historia master; el portal externo conserva su proyección.
- Creador y todos los editores quedan excluidos de confirmar/activar incluso
  como owners; otro revisor elegible sí. Cambiar roles no elimina el veto.
- Confirmar no activa; activación de draft, versión/hash distintos, MFA repetido
  o autoridad perdida falla. Reintentos idénticos no duplican efectos.
- Evidencia ajena, nueva no limpia, bytes ausentes/corruptos o condición pendiente
  bloquean; requisito obligatorio no admite no aplicable. Descarga revalidada.
- Confirmados/activados no se reescriben; INSERT tardío no altera conjuntos.
  Corregir deja la activación anterior; futuro confirmado no retira lo vigente.
- Conflictos del mismo Recording en países/fechas equivalentes; mundial contra
  selección de países; fecha compartida; periodos/países disjuntos. Ownership de
  Work o de otra Recording no entra en el guard de este recurso.
- Dos editores/revisores/activadores concurrentes, fallo de auditoría con rollback
  de payload/eventos/MFA, upgrade conservando R1-A/grants/epochs y LOGIN runtime
  sin reescritura/DDL. No usar conexión privilegiada como prueba de runtime.
- Formularios españoles, dos cuentas sintéticas, teclado/móvil, limpieza de
  contraseña/código/defaults y navegación pública sin props master.

## Verificación y estado por paquete

La preparación del perfil se integró mediante PR #24 como documentación: sus
checks no acreditaban código master. La evidencia R1-A de 313 pruebas / 6156
aserciones pertenece a la base de composiciones, no al cierre de masters.

La [entrega R1-B.1](r1-b1-master-ownership-drafts.md) registra esquema, permisos,
formularios y checks realmente ejecutados. Su demo añade únicamente un borrador
sintético; el MFA de la cuenta se conserva y las cargas reales siguen deshabilitadas.
[R1-B.2](r1-b2-master-review-activation.md) registra sus propias pruebas de
confirmación/activación y revisión visual; está integrado mediante PR #26; su operación continúa pendiente O0/O1.

No se migra o despliega en Kroma. O0/O1 siguen condicionando archivos/datos reales;
los tests de masters usan adaptadores/documentos sintéticos solo en aislamiento.
No autoriza todos los perfiles R1, R2/R3, firma, contratos, CWR, royalties o pagos.
