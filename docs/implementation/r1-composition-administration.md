# R1-C — Administración de composiciones

Fecha inicial: 7 de diciembre de 2026. Actualización: 8 de diciembre de 2026,
America/Bogota.
Estado: perfil y controles adoptados en [ADR 0006](../adr/0006-composition-administration-profile.md).
[R1-C.1](r1-c1-composition-administration-drafts.md) integrado mediante PR #28,
main 155b715, CI PHP 8.3/8.4 aprobado (367 pruebas / 7608 aserciones).
[R1-C.2](r1-c2-administration-review-activation.md) está implementado y validado localmente; pendiente CI y revisión del PR.

## Decisiones registradas

El titular confirmó expresamente un administrador y un mandante/interés por
expediente, administración general y porcentaje explícito sobre la participación
exacta activada, incluidos mandatos parciales. Confirmó revisión documental por
alguien distinto de todos los preparadores/editores, permisos vigentes, MFA nuevo
y confirmación que congela sin activar. La activación revalida fuente, alcance,
evidencia exacta y requisitos pendientes. La firma no es obligatoria por defecto;
una exigencia documental no puede descartarse como no aplicable.

También eligió bloquear cualquier segundo mandato activado que coincida en el
mismo interés, territorio y periodo, incluso dos mandatos del 50%. Cambiar de
administrador no separa automáticamente las porciones administradas.
Estas decisiones sustituyen el estado propuesto del paquete, sin modificar la
base ni el historial de composición/master.

## Auditoría de reutilización

Componentes realmente revisados:

- CompositionOwnership y sus revisiones/holders/activaciones representan
  titularidad general, whole_work, base total 100%. Cambiar una etiqueta o un
  ID no representa administración ni crea un mandato sobre un interés.
- composition_ownership_holders identifica la participación por
  (tenant_id, revision_id, tenant_party_id), con porcentaje y nombre capturados.
  Ese interés exacto puede referenciarse mediante FK real del mismo tenant,
  sin depender de un nombre, email, IPI o crédito parecido.
- Las activaciones de composición vinculan ownership y revisión exacta con
  fechas inclusivas. Una corrección crea otro expediente; no sustituye la
  fuente activada ni puede reasignar silenciosamente un mandato a esa corrección.
- OwnershipReadiness valida un total completo sobre whole_work y evalúa
  solapamientos por Work/perfil. No sirve sin adaptación para un porcentaje
  administrado de un interés concreto ni para mandantes independientes.
- OwnershipPercentage, OwnershipSnapshot y OwnershipConditions son primitivas
  reutilizables; ReviewEvidence verifica autorización y bytes exactos de Documents.
  Es posible compartirlas sin abrir porcentajes o autoridad de R1-A/R1-B.

La implementación deberá conservar los porcentajes de titularidad existentes.
El porcentaje administrado y su denominador deben ser explícitos, con procedencia
inmutable. Un equivalente calculado sobre la obra no será otra cuota editable ni
un share de registro, publishing pool o fee. La precisión derivada no se puede
resolver con floats o redondeo implícito.

## Precisión de un equivalente derivado

Si la base elegida es una participación y ambos porcentajes admiten seis
decimales, el equivalente sobre la obra puede necesitar catorce:

| Participación fuente | Porcentaje administrado de esa participación | Equivalente exacto sobre la obra |
|---|---|---|
| 60% | 50% | 30% |
| 33.333333% | 33.333333% | 11.11111088888889% |
| 0.000001% | 0.000001% | 0.00000000000001% |

Los ejemplos se comprobaron con aritmética Decimal de precisión suficiente.
No son porcentajes asignados por defecto. OwnershipPercentage valida entradas
de seis decimales, pero su formato no debe recortar este resultado compuesto.
R1-C.1 usa una representación derivada exacta, de solo lectura;
no persiste un segundo porcentaje actual editable ni redondea a seis decimales
para hacerlo pasar por una cuota de la obra. Exportaciones futuras tendrán su
política de precisión propia y explícita; aquí no hay mapping de sociedades/CWR.

## Contrato técnico

Fuente, borradores, precisión, evidencia y revisiones corresponden a R1-C.1.
Los controles de confirmación/activación y coexistencia están adoptados;
R1-C.2 está implementado y validado localmente; queda pendiente la revisión/CI del PR. No se ha integrado ni habilitado operativamente.

### Fuente e invariantes

- Referencias tipadas a la participación exacta de composition_ownership_holders,
  su revisión/ownership y su activación, mediante FKs compuestas del mismo tenant.
  Si falta un UNIQUE compuesto para un enlace, se agregará en una migración
  nueva; no se reescribirá el historial de migraciones.
- Work, mandante, porcentaje base y alcance fuente se derivan y validan en servidor.
  El cliente no puede establecer una base, fuente o mandante incongruentes ni
  seleccionar tablas con resource_type/resource_id libres.
- La fuente debe identificar una participación positiva en una titularidad
  activada. No bastan un crédito, un borrador, confirmación sin activación o un
  snapshot de otra obra/tenant. Estado activado y vigencia aplicable se comprueban
  por separado; un registro histórico no concede un intervalo infinito.
- El porcentaje administrado se captura expresamente; null o cero no se completan
  al 100%. Bajo esta propuesta un mandato parcial positivo puede confirmarse;
  no se reutiliza la regla de ownership que exige asignar un total del 100%.
- Un administrador y un mandante quedan capturados por revisión con sus nombres
  y procedencia local. Cambiar perfiles de Parties o un título de catálogo no
  reescribe versiones anteriores ni enlaza cuentas por semejanza.

### Alcance, evidencia y estado

Países/áreas deben ser subconjunto de los de la fuente. Mundial solo se permite
si la fuente es mundial. Inicio/fin inclusivos deben quedar dentro de su intervalo;
un fin abierto no cabe dentro de una fuente con fin definido. No hay fechas o
territorios automáticos. Datos incompletos de preparación conservan bloqueos;
las contradicciones de fechas o referencias ajenas se rechazan.

La evidencia del mandato se selecciona expresamente. Las fuentes de ownership no
se copian automáticamente como prueba de poder administrar. Consultar metadata
o descargar archivos exige autorización independiente en Documents. Una fuente
anterior no disponible se conserva en historia y bloquea el paso que la requiere;
no se reemplaza por la versión más nueva del documento.

Revisiones, fuentes y condiciones se sellan transaccionalmente: impedir INSERT
tardío además de UPDATE/DELETE/TRUNCATE. Ediciones exigen versión optimista y
crean otra revisión con hash, actor real y UTC; no sobrescriben datos congelados.
Los permisos informáticos de preparación/revisión/activación son propios del perfil.
Grants de Work u ownership no los conceden por propagación.

Confirmar requiere datos completos, evidencia
exacta disponible y revisión interna documentada. Activar revalidará fuente,
condiciones, capacidades, MFA, bytes/checksum, alcance y ausencia de conflictos.
Los reintentos serán idempotentes con autoridad actual; auditoría, eventos y
consumo MFA se confirmarán o revertirán en la misma transacción.

El guard de coexistencia bloquea el interés fuente durante la
activación. Un país y un día en común bastan para bloquear otro mandato activado,
incluso 50% + 50%; no se inferirá que son porciones complementarias. Intereses de
mandantes distintos se evalúan por separado. Cambiar administrador o crear un
borrador de corrección no elimina el conflicto ni retira el registro anterior.

### Entregas

| Paso | Contenido | Condición de inicio/cierre |
|---|---|---|
| R1-C.0 | Auditoría y ADR 0006 | Perfil y controles adoptados expresamente el 8 de diciembre |
| R1-C.1 integrado, PR #28 | Fuente tipada, borradores privados, porcentaje/base explícitos, equivalente exacto, evidencia, revisiones, permisos y UI | Aislamiento, FKs, precisión, historia, upgrade, runtime, concurrencia y formularios verificados; todavía no activa mandatos |
| R1-C.2 listo para revisión/CI del PR | Observaciones, confirmación independiente, activación, fuente/alcance vigentes, MFA, correcciones y conflictos | 387 pruebas / 7.900 aserciones, runtime restringido, carreras y navegador local aprobados; sin integrar ni habilitar |

R1-C.2 implementa exclusivamente la continuación sobre R1-C.1 integrado; el PR espera CI remoto y revisión antes de integración.
Guardar un borrador no lo confirma ni activa y no autoriza otros perfiles de R1.

## Matriz de aceptación

- Mandato parcial: administrar 50% de un interés del 60% muestra 30% derivado y
  conserva intacto el 60% de ownership, sin generar fee, collection o CWR.
- Seis decimales en entradas; catorce en el equivalente cuando corresponda;
  producto mínimo, 0/100, null, precisión excesiva, float/exponente y límites.
- Fuente ajena, revisión de otra obra, titular incorrecto, propiedad sin activar,
  participación cero y cruce de tenant fallan. Cambios de nombres no reasignan fuente.
- Territorio dentro/fuera de la fuente, mundial contra países, fin abierto con
  fin fuente definido, límites inclusivos y fechas sin declarar.
- Evidencia del mandato explícita, exacta y separada; nuevos documentos no limpios,
  bytes ausentes/corruptos, permiso perdido y condición pendiente bloquean.
- Cuenta en A/B sin permisos persistentes; búsquedas/conteos/historia/selectores
  acotados; ausencia/revocación de contexto y grants de catálogo insuficientes.
- Historial y conjuntos sellados; no INSERT posterior, cambios de fuente o
  porcentajes paralelos editables; un borrador nuevo no retira una activación.
- R1-C.2: preparadores excluidos, revisión y activación distintas, códigos
  MFA nuevos, reintentos idénticos sin duplicados y fallo de auditoría con rollback.
- R1-C.2: mismo interés/país/fecha solapados bloquean, incluso porcentajes
  parciales; intereses diferentes no se mezclan. Confirmar no activa ni termina otro mandato.
- Upgrade conserva R1-A/R1-B, datos/grants/epochs; LOGIN restringido sin DDL o
  reescritura de historia; carreras sobre versiones y activaciones con un resultado consistente.
- UI española, teclado/móvil, campos de credenciales limpios y navegación pública
  sin props privados; solo fixtures sintéticos y PostgreSQL para las comprobaciones.

## Límites que permanecen

Tenant custodia; no acredita propiedad. Un administrador o relación P2 no obtiene
permisos de aplicación por su condición profesional. Los mandatos no enlazan
cuentas automáticamente. Grants de Work, Recording o Documents no conceden
consulta o modificación de Rights.

El módulo queda tipado a Work y al interés fuente, con tenant_id/FKs
compuestas, capacidades propias, queries/proyecciones acotadas, historia
inmutable y auditoría redactada. No se modifican migraciones ejecutadas ni se
crean SplitVersions/ContractVersions inexistentes. Nuevos ADR deben indicar
expresamente qué decisiones sustituyen.

Estos borradores no completan R1 ni autorizan todos sus perfiles, R2/R3, firma,
contratos, CWR, royalties o pagos. O0/O1 y cargas reales permanecen pendientes.
