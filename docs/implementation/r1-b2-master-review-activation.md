# R1-B.2 — Revisión y activación de titularidad de masters

Fecha: 7 de diciembre de 2026, America/Bogota.
Estado: integrado mediante [PR #26](https://github.com/san7imo/ascanio-plataform/pull/26),
main 081d2d7, con CI PHP 8.3/8.4 aprobado (350 pruebas / 7105 aserciones).
El perfil master cierra técnicamente; la habilitación operativa continúa pendiente O0/O1.
Base: main 7c8f296, [PR #25](https://github.com/san7imo/ascanio-plataform/pull/25).
Perfil: [ADR 0005](../adr/0005-master-ownership-profile.md) y [R1-B](r1-master-ownership.md).

## Comportamiento y reglas

El expediente privado de una Recording admite observaciones documentadas,
confirmación interna de la revisión exacta y activación separada. Observaciones
conservan el borrador editable; confirmar congela su contenido sin activar.
La activación registra la habilitación interna para el territorio y las fechas
expresas. Ninguno de estos pasos publica audio, registra derechos externamente,
asigna ingresos o certifica validez jurídica.

Confirmar exige titulares con exactamente 100% sobre whole_master, sin null,
territorio concreto, inicio y fin explícitos o fin abierto elegido y al menos una
DocumentVersion exacta disponible. No requiere Work, Release, ISRC ni audio. No
se suman porcentajes de composición, créditos o apariciones en lanzamientos.

El revisor y el activador deben ser distintos de todos los preparadores/editores
de ese expediente, aunque sean owners. Requieren contexto/capacidades vigentes,
contraseña y TOTP nuevo consumido en la misma transacción. El mismo revisor
apto puede confirmar y activar con códigos distintos; no se exige tercera cuenta.
La organización debe asignar personas distintas, sin usar cuentas dobles para
eludir el control técnico.

Cada fuente exige decisión expresa y fundamento para firma, representación y
otras condiciones. Pendiente impide confirmar; un requisito obligatorio no admite
no aplicable. Sin exigencia declarada no se impone una firma universal. Revisar
no constituye una firma, cesión o verificación global de las contrapartes.

Confirmar y activar revalidan permisos de lectura/descarga, scan limpio, presencia
y checksum de los bytes mediante ReviewEvidence de Documents. Fuentes ausentes,
corruptas, bloqueadas o sin autorización no habilitan el workflow. Los documentos
y decisiones permanecen privados; su consulta requiere acceso independiente.

## Estado, conflictos e historia

Las solicitudes incluyen versión, UUID de revisión, SHA-256 y clave idempotente.
Un reintento idéntico revalida autoridad y no duplica eventos o consumo de MFA;
reutilizar la clave para otro contenido falla. Un fallo de auditoría revierte
estado, evento y consumo MFA. Las credenciales no forman parte de props,
historial, auditoría o defaults persistentes del formulario.

Solo se activa una versión confirmada y vigente según el día civil del workspace.
Una versión futura se puede confirmar, pero no activar antes del inicio. Los
intervalos son inclusivos: compartir un día constituye solapamiento. El guard
bloquea la Recording concreta y comprueba perfil/base, países comunes o mundial
y fechas. Dos masters de la misma Work y la titularidad de esa Work se evalúan
independientemente. Fechas o territorios disjuntos no entran en conflicto.

Los confirmados/activados no se reescriben; revisiones, titulares, territorios,
evidencia y requisitos permanecen sellados. Revisiones/activaciones documentales
son append-only. La corrección crea otro borrador enlazado a la revisión congelada,
conservando la captura de título/versión de Recording y las referencias documentales,
aunque el capturista no pueda consultarlas. No retira, recorta o archiva una
activación anterior. Un reemplazo solapado sigue bloqueado hasta una resolución
expresa, fuera de este paquete.

## Implementación y acceso

Rights mantiene modelos, acciones, consultas y policy tipados a MasterOwnership;
comparte OwnershipPercentage/Snapshot/Conditions y el servicio ReviewEvidence,
sin convertir Work y Recording en un resource_id arbitrario. La migración
2026_12_07_000007 agrega dos tablas, enlaces exactos de workflow/corrección y
guards PostgreSQL. No reescribe las migraciones o snapshots B1/R1-A ejecutados.
Los permisos rights.master.confirm y rights.master.activate son independientes;
el upgrade amplía solo el bundle owner protegido, con auditoría, sin cambiar
epochs, roles ordinarios o grants existentes. El rollback exige esquema prístino;
la historia o procedencia del upgrade requieren corrección hacia adelante.

Leer mantiene tenant.view + catalog.recording.view + rights.master.view de
alcance tenant. Operar añade la capacidad específica, veto a preparadores,
documents.view/download y MFA fresco. Los grants de catálogo, relaciones P2,
roles de compositor/productor o matching de nombres nunca abren Rights.
Las notas/decisiones de revisión exigen lectura y descarga de Documents; los
lectores de metadata no reciben esos campos. Formularios, historial y consultas
usan las mismas reglas, con paginación y auditoría redactada.

## Verificación y límites

Se ejecutó composer run ci:check con PHP 8.4 y PostgreSQL: **350 pruebas /
7105 aserciones**, Pint, lint, Prettier, vue-tsc, test:tooling y auditorías sin
avisos. Vite build aprobado; Pint con caché nueva verificó 290 archivos PHP.
La suite incluye negativos de ámbito/MFA/evidencia, historia congelada,
reintentos, rollback de auditoría, solapamientos inclusivos/mundial, masters y
composición independientes, upgrades históricos, LOGIN restringido y carreras.
Las matrices completas PHP 8.3/8.4 del PR deben aprobarse antes de integrar.

La [revisión visual](../references/r1-b2/README.md) completó el recorrido con dos
cuentas sintéticas y TOTP real en ascanio_test: preparador excluido, observaciones,
confirmación separada de activación, limpieza de credenciales, teclado, corrección
sin retirar el activo y navegación pública sin props privados. Siete vistas de
escritorio/móvil sin desbordamiento observado ni excepciones JavaScript.

La migración local 000007 preservó usuarios, memberships, contrapartes, catálogo,
composiciones/grants y el borrador master con sus dos revisiones; no se reconstruyó
la base de demo. Las pruebas documentales usan únicamente adaptadores y
archivos sintéticos de ascanio_test. La demo conserva cargas reales deshabilitadas
y su MFA; la migración local no autoriza una operación sobre producción.

Este paquete completa el comportamiento técnico del perfil general de masters
con su UI y pruebas, sujeto a integración y validación. No completa todo R1.
Los perfiles restantes, splits R2, contratos/firma, CWR, royalties y pagos requieren
sus decisiones y entregas. O0/O1, capacidad/escáner privado, PostgreSQL/Redis y
recuperación en Kroma continúan pendientes antes de operar con datos reales.
