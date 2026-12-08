# R1-C — Administración de composiciones

Fecha: 7 de diciembre de 2026, America/Bogota.
Estado: perfil elegido por el titular; preparación de reglas y paquete ejecutable.
Sin código, migraciones, permisos o mandatos de administración implementados.
Base main 081d2d7 integra [R1-B.2 mediante PR #26](https://github.com/san7imo/ascanio-plataform/pull/26),
con CI PHP 8.3/8.4 aprobado (350 pruebas / 7105 aserciones).

## Decisiones

El titular eligió administración de composiciones como siguiente perfil Rights.
La base/número de mandantes, derechos cubiertos y controles de solapamiento/activación
se están concretando con el titular; no son valores económicos por defecto.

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
La implementación necesitará una representación derivada exacta, de solo lectura;
no persistirá un segundo porcentaje actual editable ni redondeará a seis decimales
para hacerlo pasar por una cuota de la obra. Exportaciones futuras tendrán su
política de precisión propia y explícita; aquí no hay mapping de sociedades/CWR.

## Límites que permanecen

Tenant custodia; no acredita propiedad. Un administrador o relación P2 no obtiene
permisos de aplicación por su condición profesional. Los mandatos no enlazan
cuentas automáticamente. Grants de Work, Recording o Documents no conceden
consulta o modificación de Rights.

El código futuro será tipado a Work y al interés fuente, con tenant_id/FKs
compuestas, capacidades reales del paso, queries/proyecciones acotadas, historia
inmutable y auditoría redactada. No se modifican migraciones ejecutadas ni se
crean SplitVersions/ContractVersions inexistentes. Nuevos ADR deben indicar
expresamente qué decisiones sustituyen.

Esta preparación no completa R1 ni autoriza todos sus perfiles, R2/R3, firma,
contratos, CWR, royalties o pagos. O0/O1 y cargas reales permanecen pendientes.
