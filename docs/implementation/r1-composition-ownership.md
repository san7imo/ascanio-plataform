# R1-A — Primer perfil de titularidad general de composiciones

Fecha: 7 de diciembre de 2026 (America/Bogota).
Estado: [R1-A.1](r1-a1-ownership-drafts.md) integrado, main 4f25a44 / PR #22;
[R1-A.2](r1-a2-review-activation.md) integrado mediante PR #23, main a681539,
con CI PHP 8.3/8.4 aprobado (313 pruebas / 6156 aserciones).
Primer caso R1-A cerrado técnicamente; el R1 general y O0/O1 siguen pendientes.
El perfil [R1-B — masters](r1-master-ownership.md) también está integrado mediante PR #26.
Siguiente perfil elegido: [administración de composiciones](r1-composition-administration.md).
Base main 9b131a9: P2 integrado mediante [PR #20](https://github.com/san7imo/ascanio-plataform/pull/20),
con CI PHP 8.3/8.4 y auditorías aprobados antes del merge.
Decisiones de producto: [ADR 0004](../adr/0004-first-composition-ownership-profile.md).

## 1. Perfil acordado

| Dimensión | Regla de esta entrega |
|---|---|
| Recurso | Una Work/composición del tenant custodio; no Recording/Release |
| Naturaleza | Titularidad general; autoría, administración, cobro e ingresos separados |
| Base | Total de la composición: 100%, elegida explícitamente para este perfil |
| Participantes | TenantParties locales elegidas expresamente, sin cuenta obligatoria |
| Participaciones | Entradas decimales exactas; jamás derivadas de créditos, roles o relaciones |
| Derecho | Perfil general de titularidad de composición; no reparto PR/MR/SR ni mapping de sociedades |
| Territorio | Selección explícita y canónica por expediente; mundial debe elegirse expresamente |
| Vigencia | Inicio y fin declarados; fin abierto solo mediante elección expresa; sin fechas automáticas |
| Confirmación | Revisión documental interna de una versión completa, con justificación y evidencia exacta |
| Activación | Operación separada para uso interno en alcance/vigencia, con controles actuales |
| Separación | Revisor/activador distintos de quienes prepararon o modificaron la versión |
| Firma | No exigida por defecto por este perfil; condiciones de una fuente siguen siendo bloqueantes |

El perfil es una regla de aplicación versionada, no un contrato universal ni
una interpretación automática del contenido jurídico. Los valores concretos de
territorio, fechas y participaciones los introduce el operador en cada caso;
el sistema no los toma de una contraparte, del owner o de otro workspace.

## 2. Alcance y semántica

Un crédito de compositor/letrista no crea una fila de titularidad. Una contraparte
puede figurar como titular declarado sin crédito, y un autor puede haber cedido
una participación. La titularidad del tenant/operador no se deduce de la custodia.
No se reclaman identidades globales ni vinculan User/Party por coincidencia.

El conjunto registra una distribución completa para una Work y un alcance de
territorio/vigencia. Los datos parciales permanecen en borrador. La misma Work
puede necesitar ámbitos distintos; no se combinan porcentajes de territorios o
periodos diferentes como si tuvieran una base común.

R1 contiene la fuente de derechos. R2 gestionará propuestas/acuerdos contractuales
mediante SplitVersions. No se crean dos porcentajes actuales independientes para
el mismo interés. Cuando R2 exista, sus enlaces y una activación que origine
ownership se incorporarán con FKs reales y una transacción; no se anticipan ahora
tablas vacías ni IDs libres a SplitVersion/ContractVersion inexistentes.

El código del perfil distinguirá titularidad general de PR, MR y SR. Esos casos
requieren perfiles/mappings posteriores; no se genera registro, CWR o un pool
writer/publisher a partir de estos porcentajes generales.

## 3. Recorrido y estados

| Operación | Requisitos | Resultado |
|---|---|---|
| Preparar | Contexto/capacidad válidos y Work/contrapartes del tenant | Borrador editable con revisión y versión optimista |
| Guardar incompleto | Decimales/rangos y referencias válidas | Conserva huecos o total parcial sin completar ni normalizar |
| Confirmar | Total exacto 100%, datos/alcance completos, fuentes disponibles, revisión y MFA | Versión exacta congelada como revisada internamente |
| Activar | Versión confirmada, operador distinto de preparadores, capacidad/MFA, vigencia aplicable, evidencia y condiciones actuales, sin conflicto | Uso operativo para ese alcance; auditoría de la activación |
| Corregir | Nueva versión; nunca reescritura de contenido confirmado/activo | Mantiene historia y versión vigente hasta una sustitución admisible |
| Detectar conflicto | Datos/evidencias incompatibles o solapamiento | Bloqueo explícito; no se elige un ganador automáticamente |

Un total parcial puede ser información útil; no equivale a una distribución
completa confirmada. Desconocido no se convierte en cero ni en la parte restante.
Los porcentajes se reciben como cadenas decimales y se guardan NUMERIC(9,6), con
rango 0–100 y precisión máxima de seis decimales. Se rechazan floats, exponentes,
redondeos implícitos y valores fuera de rango. Una base del 100% no asigna 100%
a un titular ni propone iguales participaciones al añadir contrapartes.

La activación no ejecuta una cesión ni modifica P1/P2/Work. No concede al titular
una membership ni acceso por sí solo. Tampoco registra, firma, distribuye música,
calcula regalías o autoriza un export de otro proceso.

### Separación de funciones

El conjunto de preparadores se obtiene de mutaciones auditadas de la versión,
no del body. Todos los que hayan creado/modificado su contenido quedan excluidos
de confirmar o activar esa misma versión. Un revisor puede devolver observaciones;
si modifica el contenido pasa a ser preparador y necesita otro revisor.

Confirmación y activación tienen capacidades distintas. Puede ejecutarlas el
mismo revisor elegible, cada una con confirmación sensible y código MFA nuevo.
Tener ambas capacidades, ser owner o administrar roles no elimina el veto de
revisión propia. El control técnico distingue cuentas User activas/verificadas;
no certifica por sí solo que pertenezcan a personas físicas distintas. La
organización debe asignar un revisor realmente separado; no se vinculan ni
comparan identidades globales por nombre/correo para resolverlo. Un workspace con un solo operador necesitará incorporar y
autorizar a un segundo revisor para completar ese flujo.

Revocación/suspensión de cuenta, membership o capacidad impide nuevas operaciones.
Los eventos históricos conservan quién pudo revisar en aquel momento; una baja
no reescribe el historial. Las comprobaciones de la operación actual no dependen
de un snapshot de permisos guardado como autoridad permanente.

## 4. Evidencia y condiciones de confirmación/activación

1. Vincular fuentes a DocumentVersions exactas del mismo tenant. Rights posee
   los enlaces; Documents conserva almacenamiento y descarga. Sin URL pública,
   tipo+ID libre, copia de ruta privada o adaptación de scanner de prueba en demo.
2. Registrar revisión interna con actor, UTC, versión/hash, fuentes y justificación.
   El revisor necesita autorización para consultar los titulares pertinentes y
   leer los archivos exactos. Escaneo y acceso a metadata no prueban contenido.
3. Exigir al menos una fuente documental disponible y comprobar condiciones
   declaradas. La revisión no cambia la verificación global de TenantParty ni
   certifica que una persona pueda representar a terceros.
4. Registrar condiciones externas como pendientes, satisfechas o no aplicables
   mediante decisión explícita del revisor. Una condición pendiente bloquea; no
   se selecciona “no aplicable” automáticamente. Si la fuente exige firma, no
   se simula su cumplimiento por usar revisión interna.
5. Revalidar al activar versión, autoridad del actor, estado/alcance/vigencia,
   evidencia y bloqueos. Un cambio de payload exige nueva revisión de la nueva
   versión; revisar v1 no aprueba v2.
6. Mantener inmutables versiones confirmadas/activas, fuentes y decisiones. Una
   pérdida posterior del archivo no borra la titularidad registrada ni su
   procedencia: se conserva la incidencia y se bloquean operaciones que exijan
   evidencia disponible. Las descargas siguen fallando cerradas en D1.

O1 mantiene cargas reales deshabilitadas. La implementación podrá verificar el
flujo completo con documentos/adaptadores sintéticos **solo en tests aislados**;
no se habilita una vía sin evidencia para sortear ese bloqueo. La demo debe
explicar por qué una confirmación/activación no reúne sus requisitos.

## 5. Invariantes de implementación

- Derivar tenant de contexto autorizado. Scope de Work, contrapartes, listas,
  búsquedas, conteos, revisiones y evidencia antes de recuperar/proyectar datos.
- Derechos son datos privados: un grant de resumen/créditos Work no divulga
  porcentajes o fuentes. La colaboración externa de splits corresponde a R3;
  no se añaden grants genéricos por representación P2 o participación musical.
- Usar FKs compuestas en padres/hijos, líneas, territorios, revisiones, fuentes,
  revisiones internas y activaciones. Actor User es global; el recurso es local.
- Congelar nombres/procedencia de contrapartes y datos utilizados por la versión.
  Editar un perfil después no reescribe derechos/evidencia histórica.
- Validar total y transición con lock de agregado y versión optimista. Dos
  confirmaciones/activaciones concurrentes no duplican ni corrompen efectos.
- Resolver equivalencia y solapamiento por Work/perfil/naturaleza/base, países o
  ámbito mundial e intervalos. No comparar solo texto libre de territorio.
- Definir catálogo territorial y convención de intervalos en el contrato técnico
  antes de implementar el guard. No se inventan códigos, geografías o fechas
  jurídicas; los datos de cada expediente se seleccionan expresamente.
- Una versión futura confirmada no retira la vigente. Un reemplazo no puede
  adquirir efecto antes de su vigencia ni archivar historia prematuramente.
- Capacidad + scope + estado + MFA + separación de funciones; no Gate universal
  de owner, ni permiso de firma usado para hacerse pasar por otro titular.
- Revisiones/evidencia/decisiones inmutables. Aplicar integridad del conjunto de
  fuentes al commit, siguiendo el aprendizaje de P2; impedir INSERT tardío que
  altere una revisión antigua, además de UPDATE/DELETE/TRUNCATE.
- Auditoría redactada de mutaciones/revisión/activación. Sin tokens, códigos MFA,
  archivos completos o historia reescribible mediante la conexión runtime.

## 6. Paquetes ejecutables

| Paso | Entrega concreta | Criterio de cierre |
|---|---|---|
| R1-A.0, esta preparación | Perfil, decisiones, estados y matriz de aceptación | ADR 0004 y este documento; ningún Rights simulado como implementado |
| R1-A.1, integrado PR #22 | Núcleo privado de titularidad de composición: esquema, porcentajes exactos, borradores, alcance, fuentes, revisiones, permisos y formularios | CRUD/aislamiento, precisión, versiones y evidencia verificados en PostgreSQL; territorialidad/intervalos concretados |
| R1-A.2, integrado PR #23 | Revisión interna y activación separadas, maker/checker, MFA y controles de integridad/conflicto | Dos operadores, caso válido, denegaciones y concurrencia probados; no basta con R1-A.1 para declarar este perfil completo |
| Cierre R1-A | Regresión, runtime, migración, UI y documentación | Checks reales, límites y evidencia; operación con archivos reales sigue dependiendo de O1 |

R1-A completa solo el primer caso elegido; el R1 general conserva pendientes
los demás perfiles del roadmap. Cada paso conserva el perfil acordado. Una ampliación a masters, autoría,
administración/collection, PR/MR/SR o reparto contractual requiere su propio
paquete. No se difiere la confirmación/activación elegida fuera de R1-A ni se da
por cerrado este perfil con un editor de porcentajes.

## 7. Matriz mínima de aceptación

- Work sin grabación/ISRC/ISWC y titulares provisionales sin User propio.
- Titular con participación sin crédito; compositor con crédito sin ownership
  creado automáticamente; owner del tenant sin titularidad por su rol.
- 0/100%, seis decimales, entrada 33.333333 y total incompleto, más de seis
  decimales, float/NaN/exponente, suma superior/inferior a 100, duplicados y null.
- Mismo User en A/B; scopes distintos y ausencia de contexto; A no puede leer,
  mutar, buscar/contar, revisar o activar B ni inyectar sus FKs.
- Resumen/créditos compartidos de Work y representación P2 no abren Rights.
- Territorio y fechas ausentes bloquean confirmación; scope mundial explícito,
  países específicos, periodos distintos y solapamientos relevantes.
- Preparador con todas las capacidades y MFA no puede aprobarse; cambiar roles
  o ser owner no lo soluciona. Un segundo revisor autorizado sí, con pruebas
  separadas de captura, modificación, confirmación y activación.
- Confirmar no activa; activar borrador, otra versión, revisión propia o con MFA
  consumido falla. Perder permiso/membership antes de actuar falla inmediatamente.
- Evidencia de otro tenant, no limpia/no disponible, versión distinta o condición
  externa pendiente bloquea. Lectura/descarga de archivo requiere su propio acceso.
- Editar payload después de confirmar se rechaza; corrección crea nueva versión.
  Una v2 draft/confirmada futura no cambia v1 efectiva. Conflicto no se normaliza.
- Carrera de guardado/confirmación/activación, rollback si falla auditoría y
  conservación de historia/conjunto de fuentes bajo LOGIN runtime restringido.
- Navegación pública sin props de derechos; frontend en español y revisión con
  dos operadores sintéticos sin alterar MFA de la cuenta demo existente.

## 8. Verificación de esta preparación

La preparación R1-A.0 de PR #21 modificó documentación; no agregó tablas, código de Rights,
permisos, porcentajes de ejemplo persistidos o cambios de operación. Las pruebas
284 / 5388 aserciones y CI PHP 8.3/8.4 corresponden a la base P2 integrada,
no a derechos aún inexistentes. Para esta preparación se revisan consistencia,
enlaces/fences Markdown y git diff --check. La [entrega R1-A.1](r1-a1-ownership-drafts.md) registra sus checks ejecutados y
concreta catálogo/intervalos. La [entrega R1-A.2](r1-a2-review-activation.md) registra las pruebas ejecutadas de
revisión/activación y sus límites; no se acredita ese flujo solo por los borradores.
