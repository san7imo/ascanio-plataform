# ADR 0004 — Primer perfil de titularidad de composición

Fecha: 7 de diciembre de 2026 (America/Bogota).
Estado: decisiones de producto adoptadas por el titular en esta conversación;
primer perfil implementado: [R1-A.1](../implementation/r1-a1-ownership-drafts.md) integrado
y [R1-A.2](../implementation/r1-a2-review-activation.md) integrado mediante PR #23, main a681539. Operación O0/O1 pendiente.

## Contexto

P2 está integrado mediante PR #20, main 9b131a9. Existen Work, créditos,
contrapartes locales, representación provisional y Documents privado. En esa base todavía no existía
un módulo Rights implementado. El plan exige definir naturaleza, base, derecho,
territorio, vigencia, evidencia y activación antes de implementar porcentajes.

El titular eligió explícitamente:

1. Empezar por titularidad de composiciones.
2. Incluir confirmación y activación en R1, además de borradores.
3. Expresar las participaciones sobre la base total de la composición (100%).
4. Registrar titularidad general; separar PR/MR/SR en entregas posteriores.
5. Exigir revisión documental interna registrada, sin firma obligatoria por el
   mero hecho de usar este flujo.
6. Exigir revisor distinto del capturista.

## Decisión

El primer perfil, identificado y versionado por el servidor, representa
**titularidad general de una Work**, con porcentajes explícitos sobre su total.
No convierte créditos de autoría en ownership. Master, autoría porcentual,
administración, cobro y reparto de ingresos conservan sus propios casos futuros.

El conjunto puede prepararse incompleto en borrador. Confirmar exige datos y
fuentes completos para ese alcance y total exacto 100%; no se rellenan ni
normalizan participaciones. Cada territorio y vigencia se indican por expediente,
sin presumir ámbito mundial o fechas. La confirmación congela una versión.

Confirmado significa **revisado internamente**. Activo significa **habilitado
operativamente dentro de Ascanio para su alcance y vigencia**. Ninguno certifica
validez jurídica universal, firma, registro externo, identidad global o cesión.
Confirmar no activa automáticamente.

La revisión y la activación exigen capacidades específicas vigentes, MFA nuevo
y un operador distinto de quienes prepararon o modificaron esa versión. Puede
actuar el mismo revisor en ambas operaciones; no se exige una tercera persona.
No podrá corregir porcentajes y aprobar esa misma versión como revisor distinto.
Una corrección del contenido requiere una nueva versión preparada y revisada.
La separación técnica se comprueba entre cuentas activas/verificadas distintas;
no constituye verificación de identidad legal ni autoriza usar cuentas dobles
para autoaprobación.

La evidencia se vincula a DocumentVersions exactas y privadas, con historial
inmutable. La revisión registra actor, fecha UTC, versión revisada, fuentes y
justificación. Poder consultar metadata no basta para revisar un archivo: el
operador necesita acceso de descarga y las fuentes deben estar disponibles.
No se usa un checkbox como firma ni se implementa un proveedor simulado.

La elección de revisión interna no elimina condiciones de la fuente. Si un caso
requiere contrato firmado, facultad de representante u otra condición que no
está acreditada, la activación permanece bloqueada. No se declara satisfecha
por ser owner del workspace o por figurar en una relación P2 provisional.

No se permiten solapamientos efectivos para ámbitos equivalentes ni se resuelven
conflictos por última escritura. Preparar o confirmar un reemplazo no altera la
versión vigente. Una activación debe validar su versión exacta y los bloqueos
actuales en una transacción con lock del agregado.

## Alcance de esta decisión y sustituciones

**No sustituye ADR 0001, ADR 0002 ni ADR 0003.** Acota la primera entrega de R1;
no cancela el resto de naturalezas del roadmap ni modifica su separación.
Mantiene tenant como custodia, identidad provisional, FKs tipadas, permisos,
inmutabilidad, Documents local y la distinción entre derechos y split contractual.
No autoriza despliegue, datos reales, archivos reales o todas las entregas futuras.

El detalle ejecutable está en [R1](../implementation/r1-composition-ownership.md).
O0/O1 siguen pendientes. La firma, contratos y Registration/CWR conservan sus
puertas y decisiones específicas. No se infieren mappings PR/MR/SR o shares de
sociedades a partir de este perfil general.
