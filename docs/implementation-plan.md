Warning: truncated output (original token count: 13817)
Total output lines: 370

# Plan de implementación de Ascanio

Fecha de auditoría: 14 de noviembre de 2026. Base revisada: `origin/main` en `b345691`.
Decisión: conservar el roadmap del README, ajustar sus dependencias y ejecutarlo mediante las entregas de este documento. Este plan documenta trabajo futuro; no acredita su implementación ni autoriza despliegues.

Actualización D1: 21 de noviembre de 2026. Base de entrega: `1c4a088`, con P1 integrada mediante [PR #10](https://github.com/san7imo/ascanio-plataform/pull/10). La [auditoría previa](implementation/repository-audit-2026-11-15.md) conserva el corte anterior a F2; su borrador local fue revisado y completado en [la entrega F2](implementation/f2-workspace-governance.md). Las secciones 1–3 conservan el diagnóstico inicial. Estado vigente actualizado al 10 de diciembre de 2026 (America/Bogota):

| Entrega | Estado vigente | Evidencia / siguiente paso |
|---|---|---|
| Arquitectura y scaffold | Integrados | PRs #1 y #2; sin merge pendiente de las dos ramas originales |
| P0 | Integrado | [PR #4](https://github.com/san7imo/ascanio-plataform/pull/4); auditorías repetidas sin avisos en esta fecha |
| F1 | Integrado y comprobado | [PR #5](https://github.com/san7imo/ascanio-plataform/pull/5); regresión incluida en F2 |
| F2 | Integrado | [PR #7](https://github.com/san7imo/ascanio-plataform/pull/7); regresión incluida en F3 |
| F3 | Integrado | [PR #8](https://github.com/san7imo/ascanio-plataform/pull/8); regresión incluida en F4 |
| F4 | Integrado | [PR #9](https://github.com/san7imo/ascanio-plataform/pull/9); cierre técnico con operación pendiente O0 |
| P1 | Integrado | [PR #10](https://github.com/san7imo/ascanio-plataform/pull/10); regresión incluida en D1 |
| D1 | Integrado mediante [PR #11](https://github.com/san7imo/ascanio-plataform/pull/11), merge 06f3c34 | [Versiones privadas, cuarentena, descarga y límites](implementation/d1-private-documents.md); 165 pruebas / 1801 aserciones; cargas reales deshabilitadas y O1 pendiente |
| G1 | Integrado mediante PR #12, merge aca2ad7 | [PR #12](https://github.com/san7imo/ascanio-plataform/pull/12); 181 pruebas / 2126 aserciones y CI PHP 8.3/8.4 aprobados en su entrega; regresión incluida en PUB1.4 |
| PUB0 | Completado: inspección de lectura, inventario y capturas | [Referencias fechadas](references/ascaniopub/README.md); decisión comercial inicial sustituida por ADR 0003: presentación visual sin compra |
| PUB1 | Integrado: PUB1.1–PUB1.5, PRs #14–#16 | Presentación visual aceptada para esta etapa; [alcance vigente ADR 0003](adr/0003-public-visual-scope-and-core-priority.md), sin compra ni publicación |
| PUB2–PUB3 | Diferidos por ADR 0003 | No bloquean catálogo; solo una tarea futura autoriza retomarlos. Sin integración de compra ni comercio |
| C1 | Integrado, PR #17, main d8e5fec | [Entrega C1](implementation/c1-works.md); CI PHP 8.3/8.4 y auditorías aprobados antes del merge |
| C2 | Integrado, PR #18, main a6d82f2 | [Grabaciones y perfiles artísticos](implementation/c2-recordings-artists.md); CI PHP 8.3/8.4 y auditorías aprobados antes del merge |
| C3 | Integrado, PR #19, main a087f7f | [Releases y ocurrencias ordenadas](implementation/c3-releases.md); CI PHP 8.3/8.4 y auditorías aprobados antes del merge |
| P2 | Integrado, PR #20, main 9b131a9 | [Relaciones, afiliaciones y evidencia](implementation/p2-representation-affiliations.md); CI PHP 8.3/8.4 y auditorías aprobados antes del merge; sin verificación de facultad legal |
| R1-A | Integrado y cerrado técnicamente mediante PRs #22/#23, main a681539 | [ADR 0004](adr/0004-first-composition-ownership-profile.md) y [paquete R1-A](implementation/r1-composition-ownership.md): titularidad general de composición, base 100%, revisión documental interna, confirmación/activación y revisor distinto |
| R1-B | Integrado y cerrado técnicamente, PRs #25/#26, main 081d2d7; CI PHP 8.3/8.4 aprobado (350 pruebas / 7105 aserciones) | [ADR 0005](adr/0005-master-ownership-profile.md) y [paquete masters](implementation/r1-master-ownership.md): Recording concreta, base total 100%, alcance por expediente, revisión independiente, MFA y activación separada |
| R1-C.1 | Integrado mediante PR #28, main 155b715; CI PHP 8.3/8.4 aprobado (367 pruebas / 7608 aserciones) | [Borradores de administración](implementation/r1-c1-composition-administration-drafts.md), fuente exacta, porcentaje explícito sobre el interés y equivalente exacto |
| R1-C.2 | Implementación completa en [PR #29](https://github.com/san7imo/ascanio-plataform/pull/29), aún no integrado | [Revisión y activación de mandatos](implementation/r1-c2-administration-review-activation.md): CI PHP 8.3/8.4 aprobó 387 pruebas / 7.900 aserciones cada uno y todos los controles de código; `dependency-audit` sigue rojo con 33 advisories de Laravel 12.76.0, incluyendo rangos de rama mal serializados y al menos un aviso sin parche 12. El merge espera que se resuelvan los advisories aplicables y la discrepancia de metadatos |
| O0 / O1 | Pendientes de evidencia técnica | Titular aportó PHP CLI/extensiones por SSH; faltan cuota/inodos, endpoints de servicios, ruta privada, escáner y operación medidos. [Preparación O1](operations/documents-readiness.md) |
| Resto de hitos 2–6 | Diseño objetivo | Siguiente: cerrar el bloqueo de auditoría y revisar PR #29; después, elegir explícitamente el siguiente perfil de Rights. O0/O1, los demás perfiles R1, contratos y Registration conservan sus dependencias y decisiones pendientes |

**Antecedente histórico, sustituido por ADR 0003:** actualización de alcance público del 22 de noviembre de 2026 UTC. Por instrucción del titular se incorpora la réplica institucional de ascaniopub.com, conforme al [ADR 0002](adr/0002-public-institutional-site.md) y al [inventario con capturas](references/ascaniopub/README.md). La elección comercial es replicar páginas de productos y **conservar la compra actual**, sin carrito/pagos propios. La referencia y el plan se integraron mediante PR #13 en f732ecb. PUB1.1–PUB1.3 se integraron mediante PRs #14/#15, main cf8944e; PUB1.4 implementa localmente contacto, tienda, productos y legales y espera revisión. No se publica la réplica.

Actualización del orden ejecutable: 21 de noviembre de 2026 (America/Bogota). El estado de integración se contrastó con los PRs abiertos; las fechas UTC de las referencias se conservan. El detalle inmediato de PUB1 está en su [paquete de implementación](implementation/pub1-public-site.md).

## 1. Fuentes, producto y estado comprobado

En la auditoría inicial se leyeron todos los documentos Markdown disponibles entonces en el checkout: [README](../README.md), [AGENTS](../AGENTS.md), [THIRD_PARTY_NOTICES](../THIRD_PARTY_NOTICES.md) y el [informe Kroma](hosting/kroma-compatibility.md), que estaba pendiente de commit. Se inventariaron los Markdown de todas las ramas locales/remotas y se compararon sus diferencias. También se revisaron historial, PRs, búsqueda de issues, dependencias, scripts, rutas, modelo User, harness de pruebas y workflow de CI.

El PRD 360º, los planes comercial/funcional y los reels mencionados en README no están adjuntos ni versionados en estas ramas. No se afirma haber releído esos originales. Sus referencias no amplían el alcance del MVP. No se encontró otro plan de implementación separado ni issues de trabajo: el plan disponible era README §12, complementado por sus decisiones pendientes y AGENTS.

Ascanio es un SaaS para operaciones musicales diversas. Un User es una cuenta; Party es identidad mínima; Tenant es custodia y espacio operativo; Membership es acceso de equipo; TenantParty es ficha privada. La profesión no determina los permisos. Work es composición; Recording es grabación; Release contiene ocurrencias ordenadas de recordings. Autoría, titularidad, administración, cobro, reparto de ingresos, representación y acceso permanecen separados.

El MVP permite trabajar una composición sin recording, gestionar catálogo y derechos con alcance explícito, acordar splits versionados, colaborar sin exponer el catálogo completo, generar dos tipos de split sheet, firmar una versión exacta y preparar un registro para un receptor concreto. No incluye royalties, pagos, contabilidad, billing, distribución, API pública, IA ni la visión 360º completa.

| Entrega existente al inicio de la planificación | Evidencia y límite histórico |
|---|---|
| Arquitectura de dominio | README/AGENTS integrados mediante PR #1; decisiones de firma, CWR y hosting pendientes |
| Base técnica y cuenta global | PR #2; Laravel 12, Vue 3, TypeScript, Inertia, Fortify, UUID de User y sesiones cifradas |
| Desarrollo y calidad | PostgreSQL/Redis locales, lockfiles, PHPUnit, Pint, ESLint, Prettier, tipos y build; CI para PHP 8.3/8.4 |
| Funcionalidad actual | Cuenta, verificación de correo, recuperación, MFA y ajustes; dashboard de bienvenida |
| Foundation de negocio | Sin tenants, memberships, roles por tenant, grants, invitaciones de equipo o auditoría de dominio |
| Módulos musicales | Sin implementación; no existen modelos/tablas privadas de catálogo, derechos o contratos |
| Producción/staging | Sin despliegue configurado ni compatibilidad Kroma confirmada |

En la revisión local anterior de esta misma sesión se ejecutaron 43 pruebas/153 aserciones sobre PostgreSQL y Redis, Pint, lint, formato, typecheck, build, Composer validate/check-platform-reqs y diff --check, satisfactoriamente. Las auditorías reportaron 11 avisos en 6 paquetes Composer y 12 dependencias npm afectadas (11 moderadas y una alta). Son resultados fechados, no una certificación de seguridad ni checks repetidos por editar este plan. La primera ejecución de pruebas falló por servicios detenidos; tras iniciarlos pasó. Los servicios quedaron detenidos.

## 2. Auditoría de ramas y base de trabajo

| Rama auditada | Resultado | Tratamiento |
|---|---|---|
| `docs/domain-tenancy-architecture` (`882b37f`) | Ancestro de main; PR [#1](https://github.com/san7imo/ascanio-plataform/pull/1) integrado el 12 de octubre | Ya integrada; no repetir merge ni borrar la referencia |
| `feat/technical-foundation` (`64858b8`) | Ancestro de main; PR [#2](https://github.com/san7imo/ascanio-plataform/pull/2) integrado el 16 de octubre | Ya integrada; código coincidente con main |
| `main` local (`671c7eb` al comenzar) | Anterior al merge de Foundation | Actualizar por fast-forward al main integrado; conservar historia |
| `review/technical-foundation-local` (`378d67c`) | Commit alternativo local; cero diferencias en archivos distintos de Markdown respecto a main; README/AGENTS anteriores a la decisión Kroma | Preservar como referencia; no incorporar documentación obsoleta ni duplicar la entrega |
| `origin/main` (`b345691`) | Contiene ambos PRs; sin commits adicionales pendientes en esas dos ramas remotas | Base común de próximas entregas |

El texto accidental `||||...` del README se corrige y el informe histórico Kroma se conserva. El plan se prepara en una rama documental nacida del main integrado. Los siguientes cambios funcionales parten de main actualizado, con ramas cortas y PRs; no se crea develop ni un despliegue implícito.

## 3. Resultado de la auditoría del roadmap

| Hallazgo | Decisión de ejecución |
|---|---|
| El orden general sigue las dependencias de negocio y limita el MVP | Conservar los hitos 0–6; no reiniciar el proyecto ni sustituir la arquitectura |
| Cada hito agrupa demasiado trabajo para un PR y carece de backlog operativo | Descomponer en IDs, dependencias y criterios verificables; estos IDs pasan a issues al iniciar cada entrega |
| Scaffold implementado puede confundirse con Foundation cerrada | Mantener Foundation pendiente; cerrar por comportamiento multi-tenant y operación, no por cantidad de archivos |
| Grants completos en Foundation requieren recursos de hitos posteriores | Aplicar [ADR 0001](adr/0001-implementation-sequencing.md): añadir objetivos tipados con cada módulo real |
| Derechos requieren evidencia antes del Vault contractual | Adelantar Documents base al hito 2; mantener generación/firma/Vault contractual en hito 4 |
| Identidad mínima es necesaria para `Tenant.operator_party_id` antes de Parties | Entregar Party/subtipos y vínculo de cuenta mínimos en Foundation; Parties se ocupa después de fichas privadas y relaciones |
| Auditoría y notificaciones no pueden esperar al final de Foundation | Incorporarlas con la primera mutación sensible y extenderlas en cada entrega |
| Kroma está definido como destino, pero su compatibilidad no está probada | Trabajar localmente; mantener una puerta de cierre operativa sin cambiar stack ni adquirir servicios |
| CI no despliega y no ejecuta auditorías de dependencias | Corregir la descripción de staging; incorporar la política de auditoría en mantenimiento |
| Las dependencias tienen avisos posteriores a la entrega técnica | Priorizar P0 antes del siguiente código funcional; actualizar dentro de compatibilidad comprobada |
| Las fechas históricas no consideran decisiones/equipo actuales | Estimar cada entrega al iniciarla y recalibrar tras Foundation; sin promesa de 12–18 semanas |

## 4. Reglas de ejecución y cierre

README fija dominio/arquitectura; AGENTS fija ingeniería; este plan fija secuencia; el issue/tarea de cada entrega fija alcance y aceptación. [ADR 0001](adr/0001-implementation-sequencing.md) sustituye únicamente el orden anterior de grants/Documents. Cualquier cambio futuro explicita la decisión que reemplaza.

Cada entrega produce un recorrido usable o una dependencia técnica acotada y comprobable. Incluye migraciones aditivas cuando correspondan, constraints PostgreSQL, policies/consultas/proyecciones equivalentes, UX en español, auditoría redactada, pruebas pertinentes y documentación del comportamiento real. No publicar endpoints de mutación incompletos entre PRs.

Todas las tablas/pivots privadas llevan tenant_id y relaciones compuestas; los globales se limitan a las excepciones del README. El servidor deriva el contexto autorizado, sin primer tenant por defecto ni confiar en tenant_id enviado por el cliente. Cachés, locks, jobs y archivos incluyen tenant; los jobs revalidan autoridad y limpian contexto incluso al fallar. Los scopes no sustituyen policies.

No se crean tablas vacías de todo el roadmap, repositorios genéricos, un motor de workflows, RLS no probado ni un bypass global de administración. IdentityAccess posee los grants aunque sus objetivos pertenezcan a otros módulos. Los consumidores poseen sus vínculos de evidencia; Documents no depende de Contracts.

La matriz mínima de acceso que cada entrega debe preservar es:

| Contexto | Acceso permitido únicamente si está autorizado | Denegación que debe probarse |
|---|---|---|
| Equipo con membership activa | Capacidades asignadas y alcance tenant o recursos concretos | Recurso de otro tenant, campos no autorizados y permisos retirados |
| Owner del workspace | Gobierno/equipo/configuración según capacidades | Firma por terceros, ownership musical automático y edición de versiones congeladas |
| Participante externo con grant | Recurso/versión y proyección exactos durante su vigencia | Catálogo completo, split ajeno y archivos no concedidos |
| Manager/representante | Recursos concretos con relación vigente y autorización de aplicación | Acceso por profesión, nombre coincidente o mera relación de representación |
| Firmante destinatario | Documento íntegro exacto a firmar, con facultad verificada | Otra versión, firma por otro participante y contratos/bancos ajenos |
| Administración de plataforma | Operaciones de servicio expresamente permitidas | Lectura universal de catálogo o bypass de policies de negocio |

Para código, ejecutar los comandos reales de README: PostgreSQL/Redis locales dedicados, generación Wayfinder antes de tipos, artisan test, Pint --test, lint:ch…5817 tokens truncated…ución temporal y auditoría de historia. Representación no basta para acceder ni firmar. Una membership revocada no elimina un grant independiente válido, pero tampoco conserva permisos derivados de esa membership.

Cierre: sello con productor externo sin ownership automático, editorial con administración parcial, artista con manager, grupo y dos publishers con divulgación limitada. El portal funciona antes de regalías y no muestra saldos inventados.

## 8. Hito 4 — Contratos, firma y Vault contractual

Precondiciones: hito 3, D1/O1 operativos, jurisdicción/idioma/plantillas revisados y proveedor/método con evidencia y coste admitido. Seleccionar proveedor no autoriza contratarlo ni tratar datos reales. No integrar un simulador como firma de producción.

| ID | Entrega | Criterios de cierre |
|---|---|---|
| K1 | Plantillas versionadas de split sheet composición/master; generación desde snapshots y enlaces de versiones exactas | Validación de inputs; texto revisado fuera del controller; payload/archivo congelados; mismos inputs trazables; cambios crean versión nueva; original separado de firmado/evidencia |
| K2 | ContractParties, solicitudes/destinatarios, representación comprobada, grants ContractVersion/DocumentVersion y revisión del firmante | Cada firmante ve el documento íntegro exacto; no contratos/bancos ajenos; owner/admin no firma por terceros; v1 nunca aprueba v2; archivo privado reautoriza cada descarga |
| K3 | Adapter de firma, webhooks auténticos, deduplicación y reintentos | Tenant resuelto por IDs del proveedor conocidos; eventos repetidos/desordenados no corrompen estados; checksums/provider IDs/evidencias separados; fallo recuperable visible; signed no activa derechos automáticamente |

Cierre: recorrido completo en entorno de pruebas admitido por el proveedor, denegaciones de firmante equivocado, callbacks adversos, versionado/retención y descarga de evidencia. Activación valida los prerrequisitos de cada acuerdo aparte de completar firma. No afirmar validez legal universal.

## 9. Hito 5 — Registration y primer CWR

Precondiciones: catálogo/derechos y evidencia aplicables, receptor/versión/perfil oficial, identificador de remitente admitido y fixtures sintéticos acordados. Registro de composición no exige universalmente grabación, ISRC/UPC, ISWC ni contrato que el proceso no requiera.

| ID | Entrega | Criterios de cierre |
|---|---|---|
| T1 | Readiness por destino y versión de reglas; expedientes y seguimiento manual | Blockers prevalecen sobre progreso; cambios invalidan nuevas operaciones; snapshot histórico se conserva; submitted/acknowledged/accepted requieren evidencias distintas |
| T2 | Mapper/validator/generator CWR del único perfil inicial, export privado e inmutable | Especificación oficial y receiver requirements versionados; bytes/encoding/headers/GRT/trailers/counts/territorios/partes/shares/campos requeridos probados; output determinista; casos no soportados fallan explícitamente |
| T3 | Validación independiente y revisión con receptor; trazabilidad del resultado | Fixture/export revisado con evidencia y correcciones; export no equivale a envío ni a aceptación; pruebas locales no se presentan como aceptación externa |

Revalidar autoridad en el job y comprobar cambios de inputs al generar; un assessment obsoleto no autoriza el export. Usar inputs congelados con criterio explícito de vigencia. SFTP, ACK automático y otros perfiles siguen fuera de esta iteración.

## 10. Hito 6 — Staging y validación del MVP

Preparar staging aislado con datos sintéticos y artefactos reproducibles solo tras resolver Kroma. Documentar configuración, migraciones, persistencia de storage entre releases, reinicio de workers, scheduler, SMTP/TLS, logs/alertas, capacidad, backup/restore y rollback compatible con versiones de BD. No supone un despliegue autorizado por este plan.

Pruebas de cierre:

1. Sello con productor externo: crédito/ingreso no implica ownership ni acceso total.
2. Editorial con obra no grabada y administración parcial: sin pools/identificadores inventados.
3. Artista independiente con manager delegado y revocación de autoridad.
4. Misma cuenta con varios espacios y roles; cambio y jobs sin contexto residual.
5. Grupo con varios integrantes y contrapartes sin cuenta propia.
6. Dos publishers con acceso limitado a versiones y documento exacto a firmar.
7. Descargas, búsquedas/conteos, exports y cambios denegados entre tenants; expiración/replay/escalamiento y concurrencia cubiertos.
8. Restauración de BD, archivos privados y claves en un entorno autorizado; medir RPO/RTO y comprobar coherencia de evidencia/hashes.

Cerrar con defectos críticos resueltos, límites conocidos aceptados, operación/capacidad medidas, políticas de datos/soporte/retención aprobadas y responsable de cada procedimiento. La producción necesita instrucción específica y ambiente intencionalmente configurado. No se declara validado todo el producto con un solo cliente.

## 11. Decisiones pendientes, responsables y momento

Los responsables son funciones, sin asumir nombres ni disponibilidad de equipo. Al abrir cada issue se asigna una persona y se estima esa entrega. Un bloqueo afecta su dependencia, no convierte todo el roadmap en trabajo detenido.

| Decisión / evidencia | Responsable de resolver | Debe existir antes de |
|---|---|---|
| Compatibilidad, región, permisos, workers, BD/Redis, rutas y cuota Kroma | Titular de cuenta con proveedor; desarrollo evalúa impacto | Cierre de Foundation y cualquier despliegue dependiente |
| Límites/capacidad, escaneo, cifrado/claves, logs, backups y restauración | Operación/desarrollo con titular | O1/D1 y datos/archivos reales |
| Verificación de vínculo personal y facultad de representante | Producto con revisión de seguridad/jurídica aplicable | Habilitar cada claim de identidad/organización; sin asociación automática |
| Alcances delegables, MFA y proyecciones de divulgación | Producto/desarrollo | F2 para gobierno; G1/R3/K2 para recursos concretos |
| Base/tipo/derecho/territorio/vigencia y reglas de activación | Producto con revisión de contenido jurídico aplicable | Cada operación R1/R2 |
| Jurisdicciones, plantillas y proveedor/método de firma | Producto/titular con revisión jurídica y técnica | K1–K3 |
| Receptor, versión CWR, remitente, capacidad y fixtures | Producto con receptor; desarrollo valida | T2; aceptación externa requiere T3 |
| Retención, soporte, residencia, protección de datos y RPO/RTO | Titular/operación con asesoría aplicable | Piloto con datos reales |
| Contenido público vigente, rutas de legado y datos comerciales/legales | Titular con desarrollo | PUB1; revisión antes de publicación |
| Publicación futura, contacto/búsqueda y terceros, diferidos por ADR 0003 | Titular/operación con desarrollo y proveedor | Solo la tarea pública futura autorizada; sin integración comercial ni dependencia del core |
| Tiempo disponible del equipo y tamaño de entregas | Titular/equipo | Compromisos de calendario; reestimar después de Foundation |

Coedición/sincronización entre workspaces no es una decisión pendiente para poder comenzar: queda fuera del MVP. Incorporarla exigiría una decisión nueva sobre tenancy/visibilidad. No existen obligaciones de comprar otro servidor, S3 u otro servicio por la aprobación de este plan.

## 12. Orden de ejecución y siguiente entrega

**R1-A, R1-B y R1-C.1 integrados; R1-C.2 implementado y validado localmente, pendiente de CI/revisión del PR y decisión de integración.** Main a681539 integra R1-A.2 mediante [PR #23](https://github.com/san7imo/ascanio-plataform/pull/23), con CI PHP 8.3/8.4 aprobado (313 pruebas / 6156 aserciones). R1-A.1 ya estaba integrado mediante PR #22, main 4f25a44. El primer caso de titularidad de composiciones queda cerrado técnicamente con su evidencia de backend/UI; O0/O1 y operación real siguen pendientes.

El titular eligió [titularidad general de masters](implementation/r1-master-ownership.md), porcentajes sobre el total del master/Recording (100%), territorio/vigencia expresos por expediente y los controles de revisión documental interna: otro operador, evidencia exacta, capacidades actuales, MFA nuevo, confirmación y activación separadas. La firma no es obligatoria por defecto y una exigencia pendiente de la fuente bloquea. [ADR 0005](adr/0005-master-ownership-profile.md) registra estas nuevas decisiones sin sustituir el perfil de composición ni los ADR anteriores. El perfil se integró mediante PR #24, main c88ccc3. [R1-B.1](implementation/r1-b1-master-ownership-drafts.md) está integrado mediante PR #25, main 7c8f296, con CI PHP 8.3/8.4 aprobado (331 pruebas / 6790 aserciones). [R1-B.2](implementation/r1-b2-master-review-activation.md) está integrado mediante PR #26, main 081d2d7, con CI PHP 8.3/8.4 aprobado (350 pruebas / 7105 aserciones). No se convierte el esquema Work cambiando un ID, no se heredan porcentajes de créditos/vínculos y su workflow permanece separado del de composición. El R1 general conserva pendientes los demás perfiles; no se cierra por entregar R1-A o R1-B.

### 12.1. Secuencia de trabajo

| Orden | Trabajo | Resultado que habilita el siguiente paso |
|---|---|---|
| 1 | Integrado: Foundation, P1, D1 y G1; fachada PUB1, PRs #14–#16 | Presentación visual aceptada para esta etapa. Sin integración comercial ni cambios de producción |
| 2 | Integrado: C1 — Work/composición y créditos locales, PR #17 | Obras sin grabación/identificadores obligatorios; historial, scope de edición, grants e invitaciones tipados sobre Work, proyecciones y revocación comprobadas |
| 3 | Integrado: C2, PR #18 | Recording–Work N:M, créditos y ArtistProfile con grants tipados y sin propagación a recursos relacionados; metadata sin archivos |
| 4 | Integrado: C3, PR #19 | Release con ocurrencias reutilizables, orden único por disco/posición, títulos capturados, historial/grants tipados; sin acceso a recursos relacionados |
| 5 | Integrado: P2, PR #20 | Relaciones/afiliaciones, facultades y vigencias declaradas, evidencia por versión; sin vínculo de cuenta, autoridad legal verificada o acceso automático |
| 6 | Integrado: R1-A.1/R1-A.2, PRs #22/#23, perfil ADR 0004 | Titularidad general de composición: borrador privado, porcentajes exactos, evidencia, revisión independiente y activación. No crea masters, autoría, administración o cobro ni cierra todo R1 |
| 7 | Integrado: R1-B.1/R1-B.2, PRs #25/#26, perfil masters ADR 0005 | Recording concreta, base total 100%, borrador con evidencia e historial; después revisión independiente/MFA y activación. Sin inferir ownership de composición o ingresos |
| 8 | R1-C.1 integrado, PR #28; [R1-C.2 listo para revisión/CI](implementation/r1-c2-administration-review-activation.md), perfil ADR 0006 adoptado | Revisión independiente/MFA y activación separada con fuente/evidencia vigentes. Bloquear cualquier mandato activado solapado sobre el mismo interés, incluso parcial; preservar historia y pruebas de R1-A/R1-B |
| 9 | K1–K3 y T1–T3 cuando existan sus decisiones | Contratos/firma con contenido/proveedor y Registration/CWR con receptor/perfil oficial. El roadmap no autoriza implementarlos anticipadamente |
| Diferido | PUB2/PUB3 y publicación | Solo si se solicita después; no conservar compra ni crear carrito/pagos, integrar WordPress o bloquear C1 |

O0/O1 avanzan en paralelo y siguen condicionando despliegue y archivos reales. Se mantiene el desarrollo local con datos sintéticos. Las puertas de hitos 4–6 continúan vigentes.

### 12.2. Paquete visual ya integrado: referencia histórica

1. Inventariar y versionar recursos de marca; preparar layout, navegación y mapa de rutas.
2. Construir la portada y compararla con las capturas antes de extender la plantilla.
3. Completar servicios y guía con sus acordeones.
4. Completar presentación de productos, contacto y legales, con destinos existentes o dependencias documentadas; no publicar acciones incompletas como funcionales.
5. Verificar el conjunto con datos sintéticos, pruebas de aislamiento aplicables, checks reales de frontend/backend y revisión visual. Abrir un PR enfocado que muestre evidencia y límites; integrar antes de ampliar alcance.

El [paquete PUB1](implementation/pub1-public-site.md) contiene las rutas, pasos PUB1.1–PUB1.5, criterios de aceptación y exclusiones. No hace falta decidir firma, CWR o compatibilidad completa de Kroma para trabajar este layout local. Los precios/textos legales y contenido heredado necesitan revisión del titular antes de publicación, sin atribuirles validez por estar en una captura.

### 12.3. Pendientes operativos y su impacto

| Pendiente | Quién aporta la evidencia | Qué bloquea | Qué puede continuar |
|---|---|---|---|
| PostgreSQL/Redis asignados, endpoints, límites y workers de Kroma | Titular/proveedor; desarrollo contrasta | Cierre O0 y despliegue de la aplicación | Desarrollo y pruebas locales con PostgreSQL/Redis |
| Cuota/inodos, ruta privada, escáner, capacidad y retención | Titular/proveedor con desarrollo | Cierre O1, adaptadores reales y cargas de archivos reales | G1/catálogo con fixtures; réplica de recursos públicos |
| Transporte/destino de contacto y búsqueda de dominios | Titular/proveedor con desarrollo | Habilitar esos recorridos PUB2 en operación | Navegación, páginas, endpoints sintéticos de prueba y otros recorridos reales ya definidos |
| Transición futura de la web existente, diferida por ADR 0003 | Titular/operación con desarrollo | Cambiar raíz/DNS o retirar servicios de producción | Core local sin integración comercial; conservar producción intacta hasta una instrucción específica |
| Contenido comercial/legal vigente y rutas heredadas | Titular con revisión de contenido aplicable | Publicar textos definitivos y ejecutar redirecciones/retiradas | Maquetación basada en la referencia y lista de diferencias pendientes |
| Copias, claves y restauración comprobada | Titular/operación con desarrollo | Preparación operativa, piloto con datos reales y recuperación | Verificación técnica local con fixtures, sin afirmar recuperabilidad de Kroma |

DOCUMENT_UPLOADS_ENABLED permanece false. No se adquieren servicios, cambian motores/hosting, usan datos privados reales ni despliega por seguir este orden. Por ADR 0003 no se conserva ni integra la compra actual en la réplica; no se copian identidades comerciales ni se modifica el sistema de producción.

### 12.4. Regla de seguimiento

Cada entrega identifica tres estados distintos: **validada localmente**, **integrada en main** y **habilitada en operación**. Las evidencias y pruebas pertenecen al commit ejecutado; una captura no cierra un formulario y una suite local no cierra Kroma. Al iniciar la siguiente entrega se actualiza esta tabla, sin porcentajes subjetivos ni fechas prometidas sin capacidad de equipo acordada.

Los avisos de herramientas P0 y el rollback histórico users/sessions conservan su seguimiento; no se reescriben migraciones compartidas. Contracts, royalties, pagos propios y recursos sin contexto/policies continúan fuera del trabajo inmediato.

Cada issue toma uno de los IDs anteriores y consigna objetivo, dependencias, campos/recursos visibles, estados, migraciones, pruebas de aceptación, decisiones requeridas y exclusiones. Dividirlo si no permite revisión enfocada; completar backend/UX/pruebas del mismo comportamiento antes de abrir otro frente. Este documento no crea automáticamente issues ni presupone que existan.

Al cerrar una entrega, actualizar su estado con PR/commit, checks ejecutados y límites; mantener las decisiones pendientes explícitas y revisar las próximas dependencias. Separar cerrado técnicamente de pendiente operativo cuando aplique; no usar porcentajes subjetivos de avance ni convertir una referencia histórica de plazos en compromiso.
