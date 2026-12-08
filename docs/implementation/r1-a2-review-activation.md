# R1-A.2 — Revisión independiente y activación de titularidad

Fecha: 7 de diciembre de 2026, America/Bogota.
Estado: integrado mediante [PR #23](https://github.com/san7imo/ascanio-plataform/pull/23),
main a681539, con CI PHP 8.3/8.4 aprobado (313 pruebas / 6156 aserciones).
Operación O0/O1 pendiente. [R1-A.1](r1-a1-ownership-drafts.md) está
integrado mediante [PR #22](https://github.com/san7imo/ascanio-plataform/pull/22),
main 4f25a44, con CI PHP 8.3/8.4 aprobado (297 pruebas / 5894 aserciones).
Este paquete ejecuta [ADR 0004](../adr/0004-first-composition-ownership-profile.md)
y el [perfil R1-A](r1-composition-ownership.md); no cambia esas decisiones.

## Flujo entregado

El capturista guarda borradores de titularidad general de composición. Puede
además declarar condiciones obligatorias de cada DocumentVersion seleccionada:
firma exigida por la fuente, representación y otras condiciones descritas.
No se exige firma universalmente ni se infieren requisitos del texto mediante IA.
Una condición declarada no desaparece por omitir el campo al guardar. Cambiar
fuentes y condiciones requiere Documents y genera una nueva revisión de contenido.
Sin ese permiso se conservan los enlaces/condiciones y no se proyectan sus IDs.

Otro operador con autoridad actual puede:

1. **Guardar observaciones**, con justificación y decisiones explícitas sobre
   las fuentes. Mantiene el borrador editable y conserva un evento inmutable.
2. **Confirmar internamente** la revisión exacta. Exige titulares conocidos con
   suma exacta 100%, territorio y vigencia completos, al menos una fuente limpia,
   permiso de descarga y verificación física de sus bytes/checksum. Congela el
   contenido; todavía no habilita su uso operativo.
3. **Activar** con una operación y código MFA nuevos. Revalida contexto, cuenta,
   capacidad, exclusión de preparadores, revisión/hash, fuentes actuales, fechas
   aplicables y ausencia de solapamiento. No firma, cede, registra ni exporta.

Cada fuente exige decisiones explícitas sobre firma, representación y otras
condiciones: pendiente, satisfecha según revisión documental o no aplicable con
fundamento. Ninguna se selecciona automáticamente. Pendiente bloquea confirmación;
una condición declarada obligatoria no admite no aplicable. La aplicación exige
la matriz exacta de fuentes, sin duplicados, sustituciones o condiciones omitidas.
Registrar observaciones pendientes puede dejar constancia de un problema sin
congelar ni activar. Una conclusión positiva exige archivos verificables.

Estos son controles de revisión interna, no un analizador de contenido jurídico,
una firma electrónica o una certificación de representación. El operador debe
examinar los archivos exactos y justificar su decisión. Documents no declara
firmado un archivo por ese motivo. No se crea proveedor simulado, contrato o
mapping PR/MR/SR; tampoco cuentas o acceso por ser titular.

## Separación y autoridad

rights.composition.confirm y rights.composition.activate son capacidades
independientes. Requieren la lectura privada Rights/Work vigente del workspace,
Documents.view y Documents.download. Crear/editar sigue con sus capacidades A1.
No se añaden grants Rights ni scope assigned_resources sin asignación real.
Un grant Work, relación P2, crédito o administración de roles no abre este flujo.

El creador y todos los editores de las revisiones del expediente están excluidos
de revisar y activar, aunque sean owners o reciban capacidades después. La lista
se deriva de recorded_by inmutable, nunca del body. El revisor que confirma puede
activar si conserva autoridad; no se impone una tercera persona. Cada operación
nueva exige contraseña y TOTP nuevo, consumido transaccionalmente para la cuenta.
La identidad técnica distingue User; la organización debe asignar personas
realmente distintas y no utilizar cuentas dobles para autoaprobación.

Revocar membresía, cuenta o capacidades bloquea inmediatamente nuevas operaciones.
La baja de un revisor no reescribe su decisión histórica: otro activador elegible
puede actuar con sus permisos actuales sobre una confirmación registrada válida.
No se utiliza el snapshot de permisos antiguo como autoridad permanente.

## Versiones, corrección y conflictos

Cada revisión documental referencia revisión de contenido y hash exactos. Los
inputs incluyen versión, revision_id, payload_sha256 y request_key; no aceptan
actor, tenant, estado, revisión aprobada ajena o autoridad desde el cliente.
Repetir la misma solicitud del mismo actor es idempotente tras revalidar autoridad;
no crea eventos ni consume MFA otra vez. Reutilizar la clave con otro contenido
falla. Otra solicitud sobre un estado ya congelado/activo no es una nueva aprobación.

Confirmación y activación no modifican porcentajes, nombres o fuentes congelados.
La corrección prepara otro expediente draft enlazado por FKs a la revisión exacta
congelada del anterior; copia su snapshot y conserva los nombres capturados.
El nuevo preparador queda registrado y necesita otro revisor. Preparar/confirmar
una corrección nunca retira la versión activada.

Activar exige que la fecha civil actual del workspace esté dentro del intervalo
inclusivo declarado. Puede confirmarse una versión futura, pero no activarse
antes de su inicio. No se inventan fechas ni se interpreta null como inicio
infinito. Fin abierto solo existe por elección expresa del capturista.

Para la misma Work/perfil/base, se bloquean activaciones con intervalos inclusivos
solapados y países comunes, o si una de las selecciones es mundial. Dos periodos
que comparten un día se solapan. Territorios disjuntos o intervalos disjuntos
pueden coexistir; no se suman participaciones de ámbitos diferentes. El estado
active conserva el evento de activación para la vigencia declarada: no afirma
que una vigencia vencida esté vigente hoy. La UI muestra fechas y hora/zona de
la activación.

**No hay recorte automático, archivo anticipado o sustitución por última escritura.**
Una corrección que solapa una activación anterior queda bloqueada; resolver una
controversia o modificar/extinguir expresamente la vigencia existente requiere
su propio procedimiento y decisión. No se presume autorización para reescribir
la historia. La fuente activada continúa conservada y no se purga evidencia.

## Evidencia, privacidad y transacciones

Documents incorpora ReviewEvidence como contrato de lectura concreto. Comprueba
permiso, tenant/version, scan clean y una copia verificada de bytes/tamaño/SHA-256;
cierra cada stream y devuelve control sin rutas o URLs públicas. Rights no llama
al scanner ni modifica archivos. Confirmar y activar repiten la comprobación:
metadata clean por sí sola no demuestra que el archivo siga existiendo.

Si falta/cambia el archivo se rechaza la operación sin consumir MFA o alterar la
versión revisada. La descarga D1 conserva su propio control y registro de incidencia.
Una pérdida posterior no elimina la historia activada ni autoriza a otros procesos
a ignorar sus bloqueos de evidencia. O1 mantiene cargas reales deshabilitadas.

Lectura Rights no abre contactos privados de Parties ni documentos. El detalle
sin Documents omite fuentes/condiciones y no revela su existencia por los bloqueos
de preparación. Notas y decisiones de revisión documental exigen además permiso
de descarga; el historial conserva un resumen acotado para el resto de lectores.
Los formularios limpian explícitamente contraseña/código y sus defaults tras cada
solicitud; Inertia no los recuerda como datos exitosos. No se incluyen en hashes,
props o auditoría. Navegar a la web pública elimina datos Rights/reviews.

Las mutaciones bloquean cuenta, tenant y agregado y revalidan autoridad. La
activación bloquea también Work en PostgreSQL; triggers validan total, estado,
actor distinto, revisión exacta, condiciones y conflictos. FKs compuestas aseguran
custodia y objetivos tipados. No hay RLS ni privilegios runtime de propietario.

## Migración y operación

2026_12_07_000005 agrega tres tablas privadas: requisitos de fuente por revisión,
revisiones documentales y activaciones. Añade FKs de procedencia/confirmación/
activación al padre y guards hacia delante, sin editar A1 u otra migración
compartida. Los snapshots A1 no se reescriben: requisitos ausentes se interpretan
como lista vacía, pero el revisor todavía debe resolver todas las decisiones.

Requisitos, revisiones y activaciones son append-only: no UPDATE/DELETE/TRUNCATE.
El conjunto de requisitos se contrasta al commit con el snapshot, impidiendo
INSERT tardío o fuentes ausentes. Versiones confirmadas no aceptan nuevas
revisiones de contenido; los enlaces de workflow no pueden borrarse o cambiarse.
Los guards exigen la pareja exacta de confirmación/activación y su estado.

Se amplía solamente el bundle owner protegido con las dos capacidades nuevas,
con auditoría y sin cambiar epochs/grants anteriores. Roles ordinarios no reciben
esas capacidades. El rollback admite solo esquema prístino sin expedientes,
procedencia de upgrade, delegaciones ordinarias o propuestas de invitación que
las utilicen; con historia se exige corrección hacia delante. Las pruebas
históricas retiran esta capa antes de reconstruir su baseline.

La [guía runtime](../operations/postgresql-runtime-role.md) concede solo SELECT/
INSERT sobre las tablas de historia. El LOGIN restringido de prueba ejecuta
confirmación/activación reales y no puede reescribirlas, alterar guards o auditoría.
Solo se migró la demo local, con guard APP_ENV/pgsql/127.0.0.1:55432/ascanio y
uploads=false. No se ejecutó operación de base de datos o despliegue en Kroma.

## Verificación y siguiente paso

Checks finales locales ejecutados: composer run ci:check mediante PHP 8.4,
con **313 pruebas / 6156 aserciones**, ESLint, Prettier, vue-tsc, tooling, Pint y
auditorías Composer/npm sin avisos. npm run build con PHP_BINARY=php8.4 aprobado;
Pint con caché nueva sobre los 274 archivos PHP, enlaces/fences Markdown y
git diff --check revisados. La pasada focalizada previa aprobó 16 / 353 aserciones;
la regresión final añade el caso de capacidades separadas/revocación actual.

La [revisión de navegador](../references/r1-a2/README.md) usa dos cuentas sintéticas,
TOTP real y archivos sintéticos en ascanio_test exclusivamente. Comprueba observaciones,
confirmación sin activación, activación con otro código, corrección sin retiro,
limpieza de campos sensibles, teclado, vistas móviles y salida pública sin props
privados. La demo existente mantiene su MFA/datos y uploads=false. Se cerraron el
servidor de pruebas y navegador aislados. La CI de PR #23 aprobó PHP 8.3/8.4 con 313 pruebas / 6156 aserciones en cada versión;
estas evidencias no acreditan operación en Kroma.

Este paquete cierra técnicamente **el primer perfil R1-A** al completar revisión,
activación, regresión y UI; está integrado. El **R1 general** no
queda completo: autoría porcentual, masters, administración/cobro, otros perfiles,
R2/R3 y contratos/Registration siguen pendientes y requieren sus decisiones.
O0/O1, datos/archivos reales, recuperación y publicación continúan pendientes.

Siguiente perfil elegido por el titular: [R1-B — masters](r1-master-ownership.md),
con [ADR 0005](../adr/0005-master-ownership-profile.md). Su implementación es
independiente y todavía pendiente; la evidencia anterior no acredita masters.
