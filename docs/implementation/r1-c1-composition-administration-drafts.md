# R1-C.1 — Borradores privados de administración de composiciones

Fecha: 7 de diciembre de 2026, America/Bogota.
Estado: integrado mediante PR #28, main 155b715, CI PHP 8.3/8.4 aprobado
(367 pruebas / 7608 aserciones). La entrega inicial se revisó sobre main 081d2d7.
El titular eligió este perfil. La entrega inicial se limitó al supuesto
anunciado de borradores: un administrador y un mandante/interés exacto,
porcentaje sobre ese interés y administración general. En esa entrega todavía no constaba aceptación
expresa de los controles de activación/coexistencia propuestos en
[ADR 0006](../adr/0006-composition-administration-profile.md).

Actualización del 8 de diciembre: el titular adoptó expresamente el perfil y sus
controles de activación/coexistencia en ADR 0006. La descripción siguiente conserva
el alcance histórico de borradores; [R1-C.2](r1-c2-administration-review-activation.md)
añade el workflow por separado.

## Comportamiento

- Crear, consultar, buscar y editar expedientes privados de administración.
- Elegir un interés positivo de una revisión de titularidad general de composición
  activada en el mismo tenant. No son elegibles borradores, confirmaciones sin
  activar, holders de cero ni revisiones históricas distintas de la activada.
- Capturar ownership, revisión, activación, Work, mandante, nombre y porcentaje
  fuente. Una edición no puede cambiar esa referencia ni reescribir sus nombres.
- Elegir administrador local y porcentaje explícito; null y cero permanecen
  incompletos sin asignación automática. El administrador puede quedar pendiente
  en un borrador. No se crea ni enlaza una cuenta por nombre/email.
- Declarar países/áreas y fechas contenidos en los de la fuente. Mundial solo cabe
  en fuente mundial; fin abierto no cabe en una fuente con fin definido. Campos
  pendientes siguen sin declarar y no se completan copiando los de la fuente.
- Elegir evidencia exacta del mandato y sus condiciones documentales por revisión.
  La evidencia de titularidad no se hereda como facultad de administración.
- Edición optimista, revisiones inmutables con hash, actor y UTC, conjuntos de
  países/evidencia/condiciones sellados transaccionalmente y auditoría redactada.

Un interés del 60%, administrado al 50%, muestra un equivalente del 30% del total
de la composición. Ownership conserva 60%. Entradas NUMERIC(9,6) se reciben como
cadenas; el producto usa enteros de 64 bits y devuelve hasta catorce decimales,
sin float ni redondeo. El equivalente es derivado, de solo lectura, no persistido
como otra cuota editable. 33.333333% de 33.333333% da 11.11111088888889%; el
producto mínimo positivo da 0.00000000000001%.

## Acceso

Las tres capacidades nuevas son rights.composition_administration.view/create/update.
Se exige contexto vigente de membership, tenant.view, catalog.work.view y
rights.composition.view; crear/editar requiere además parties.view. Solo se
extiende automáticamente el rol owner mediante migración auditada. Roles
ordinarios no adquieren las nuevas capacidades por tener ownership o catálogo.

Cada query, conteo, paginación, selector, revisión y mutación queda en el tenant.
Un grant de Work no abre administración. Metadata/evidencia exige Documents por
separado y la descarga conserva su autorización independiente. Editores sin
Documents no reciben IDs/condiciones ocultas; al editar conservan el conjunto
exacto previo sin poder reemplazarlo desde el formulario.

No hay capacidades/rutas de confirmar, activar o corregir mandatos. Un expediente
con datos completos sigue draft. Nombrar a un administrador/mandante no concede
permisos de aplicación, representación jurídica o shares de registro/cobro.

## Esquema y upgrade

2026_12_07_000008 añade cinco tablas: composition_administrations y sus revisiones,
países, evidencia y requisitos. FKs compuestas tipan la fuente exacta y documentos
del mismo tenant. Los guards se limitan a este perfil; no sustituyen funciones de
ownership composición/master. La historia prohíbe UPDATE/DELETE/TRUNCATE e INSERT
que altere un conjunto sellado. Cada versión actual requiere su revisión exacta.

La actualización conserva ownerships, catálogo, grants y epochs; añade tres
capacidades al owner existente con procedencia migration. Rollback solo es válido
en un esquema prístino sin historia/delegación/auditoría de upgrade; con actividad
se exige migración hacia adelante. No se reescriben migraciones ejecutadas.

El LOGIN runtime mantiene SELECT/INSERT sobre las cuatro tablas de historia y
DML del agregado; no posee tablas ni funciones. El bloqueo de fuente se toma en
el agregado mutable, sin exigir UPDATE sobre revisiones inmutables. Ver
[procedimiento runtime](../operations/postgresql-runtime-role.md).

## Verificación

Checks ejecutados localmente con PHP 8.4 y PostgreSQL:

- composer run ci:check: 367 pruebas / 7608 aserciones; incluye lint, formato,
  tipos, tooling, Pint y auditorías Composer/npm sin avisos.
- Build Vite y Pint con caché nueva sobre los 303 archivos PHP inventariados.
- Negativos de tenant, permisos, fuente sin activar/cero/histórica, precisión,
  alcance, evidencia ajena/pendiente, proyección/descarga, edición obsoleta,
  inmutabilidad y rollback de auditoría.
- Upgrade/rollback prístino e historia preservada, LOGIN PostgreSQL restringido
  real y carrera de dos editores con un único ganador y revisión completa.
- [Recorrido Chromium](../references/r1-c1/README.md): cuatro capturas inspeccionadas
  en escritorio/móvil, formulario/edición, cálculo exacto, errores de precisión y
  territorio, búsqueda, teclado e Inertia al público sin props privados.

La demo local ascanio recibió únicamente la migración hacia adelante: conserva
usuarios, memberships, Parties, Recording, ownerships/revisiones y grants previos.
No tiene una composición activada elegible; no se fabricó una para aparentar
activación operativa. El recorrido válido usa exclusivamente ascanio_test con
fuente y documentos sintéticos. El servidor de pruebas conserva cargas
deshabilitadas y no registra adaptadores sintéticos de escaneo/capacidad.
La separación operativa real y CI PHP 8.3/8.4 se verifican por separado; no se
atribuyen estos checks locales a Kroma ni a una aceptación externa.

## Siguiente paso y límites

R1-C.1 está integrado. Las decisiones de R1-C.2 se adoptaron el 8 de diciembre;
continúa su implementación y revisión, sin inferir que dos mandatos del 50%
administren porciones complementarias. El borrador no se activa automáticamente.

PR/MR/SR, collection, fees, splits, contratos/firma, CWR, royalties y pagos no se
implementan aquí. El perfil completo de administración y R1 general siguen
abiertos. Kroma/O0/O1 y archivos reales continúan pendientes; uploads deshabilitados.
