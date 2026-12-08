# R1-B.1 — Borradores de titularidad de masters

Fecha: 7 de diciembre de 2026, America/Bogota.
Estado: integrado mediante [PR #25](https://github.com/san7imo/ascanio-plataform/pull/25),
main 7c8f296; CI PHP 8.3/8.4 aprobado (331 pruebas / 6790 aserciones).
Esta nota conserva el alcance de borradores; [R1-B.2](r1-b2-master-review-activation.md) añade el workflow.
Base: main c88ccc3, perfil integrado mediante [PR #24](https://github.com/san7imo/ascanio-plataform/pull/24).
Decisiones: [ADR 0005](../adr/0005-master-ownership-profile.md) y [paquete R1-B](r1-master-ownership.md).

## Comportamiento

El workspace tiene una sección privada de titularidad de masters con listado,
búsqueda por título capturado, creación, edición y consulta del historial paginado.
Cada expediente apunta a una Recording concreta del mismo tenant. Captura su título
y revisión al crearse; las ediciones posteriores de la grabación no reescriben esa
procedencia. No exige composición, Release, ISRC ni archivo de audio.

El servidor fija master_general_v1, whole_master y 100.000000 como base. El usuario
elige los titulares locales, porcentajes, territorio y vigencia; créditos de
productor/intérprete, vínculos Work, ocurrencias en Releases o identificadores
coincidentes no crean titulares. No se copian porcentajes de R1-A ni se derivan
splits económicos, permisos, contratos o CWR.

Los porcentajes se reciben como cadenas con hasta seis decimales y se almacenan
como NUMERIC(9,6), entre 0 y 100 por titular. Los totales se calculan con enteros
escalados. Vacío significa desconocido. Un borrador puede estar vacío, incompleto,
por debajo o por encima del total; nunca se normaliza o completa automáticamente.
Llegar al 100% conserva el estado de borrador.

El territorio comienza sin declarar: mundial o países/áreas del catálogo canónico
requieren elección expresa. Inicio y fin pueden faltar en preparación; fin abierto
se elige expresamente y un fin en fecha no puede preceder al inicio. Las fechas son
inclusivas. Esta entrega no confirma ni activa intervalos.

## Evidencia, procedencia e inmutabilidad

Se seleccionan versiones exactas de Documents con permiso independiente; solo
nuevas fuentes limpias del tenant. Una referencia anterior bloqueada se conserva
como evidencia histórica sin habilitar descarga. Las condiciones obligatorias de
firma, representación u otra exigencia pertenecen a una fuente seleccionada y
exigen descripción. Declarar una condición no acredita su cumplimiento.

Cada edición exige la versión esperada y crea una revisión con SHA-256 canónico,
actor real, fecha UTC, nombres/versiones capturados de titulares y conjuntos exactos
de titulares, territorios, evidencia y requisitos. Los conjuntos se sellan en la
transacción: tampoco se pueden completar con INSERT posteriores. El historial no
acepta UPDATE, DELETE o TRUNCATE. Cambiar versión requiere avanzar exactamente uno
y registrar la revisión correspondiente; no existe eliminación del expediente.

La revisión capturada de Recording usa FK compuesta a recording_revisions; los
padres y todos sus hijos privados conservan tenant_id y FKs compuestas. Los datos
ya ejecutados de composición y su workflow no se migran ni reescriben.

## Acceso y auditoría

Consultar exige contexto vigente, tenant.view, catalog.recording.view y
rights.master.view de alcance tenant. Crear/editar exige además parties.view y
rights.master.create/update. Los grants de Recording, incluso con créditos o
edición, no sustituyen esos permisos. No hay grants Rights ni portal compartido de
masters en este paquete. Sin Documents se omiten referencias y condiciones tanto
en el expediente como en su historial; una edición sin ese acceso conserva el
conjunto oculto. Descargar siempre reautoriza en Documents.

Solo el bundle owner existente recibe las tres nuevas capacidades mediante la
migración, con auditoría; miembros, roles ordinarios, grants y access_version no se
alteran. Los workspaces nuevos incorporan esas capacidades. El owner no adquiere
por ello titularidad musical. Creación/edición/consulta generan auditoría redactada,
sin documentos completos o porcentajes en sus cambios.

La migración 2026_12_07_000006 añade seis tablas privadas y guards exclusivos del
perfil master, reutiliza el catálogo territorial y no altera migraciones anteriores.
Su rollback solo permite un esquema prístino: historia o procedencia de upgrade
exigen una corrección hacia adelante. Se amplía la [guía de runtime PostgreSQL](../operations/postgresql-runtime-role.md)
con permisos explícitos: CRUD del padre, SELECT/INSERT de historia, sin ownership,
DDL o edición de auditoría.

## Verificación y límites

Se ejecutaron build de Vite, lint, Prettier, vue-tsc, test:tooling y auditorías
Composer/npm sin avisos. Pint con caché nueva comprobó 283 archivos PHP. La suite
PostgreSQL ejercita R1-A, R1-B.1, upgrades, permisos runtime y carreras reales;
se revalidó también el caso C2 de historial con TRUNCATE CASCADE para comprobar
su trigger a pesar de la nueva FK de Recording. Antes de integrar, CI del PR debe
aprobar las matrices completas PHP 8.3/8.4.

La [revisión visual](../references/r1-b1/README.md) ejecutó creación/edición 60/40,
historia con teclado, séptimo decimal rechazado, búsqueda y limpieza de props al
navegar al público; escritorio/móvil sin desbordamiento observado. La demo recibió
solo la migración pendiente y un borrador sintético; se conservaron usuarios,
memberships, catálogo, composiciones y grants previos. El MFA de demo no se cambió.
R1-A conserva su suite de regresión. Las pruebas documentales usan exclusivamente
adaptadores y archivos sintéticos dentro de ascanio_test. No se habilitan cargas
reales, MFA ficticio, accesos de producción o proveedores externos.

R1-B.2 continúa con revisión independiente de todos los preparadores, MFA fresco,
confirmación separada de activación, evidencia disponible, requisitos de fuente,
congelación y solapamientos. Estas rutas/capacidades/estados no se incorporan en
R1-B.1. El R1 completo y su verificación legal siguen pendientes. O0/O1 permanecen
abiertos; una suite técnica no acredita compatibilidad operativa de Kroma.
