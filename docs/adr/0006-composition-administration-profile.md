# ADR 0006 — Propuesta de perfil de administración de composiciones

Fecha: 7 de diciembre de 2026, America/Bogota.
Estado: **propuesto, pendiente de decisión del titular**. Solo está elegida
la administración de composiciones como siguiente perfil. Los puntos siguientes
son una propuesta concreta y no reglas adoptadas ni funcionalidad implementada.

## Contexto

[R1-A](../implementation/r1-composition-ownership.md) y
[R1-B](../implementation/r1-master-ownership.md) están integrados: titularidad
general de composición y master, con sus bases, evidencia y activación separadas.
Main 081d2d7 integra PR #26, con CI PHP 8.3/8.4 aprobado (350 pruebas / 7105 aserciones).

El titular eligió administración de composiciones. Aún debe concretar cantidad
de mandantes/intereses por expediente, base porcentual, naturaleza general o
PR/MR/SR y controles de revisión/activación y coexistencia de mandatos.
El [paquete R1-C](../implementation/r1-composition-administration.md) audita
la base real y desglosa las entregas que dependerán de esa decisión.

## Decisión propuesta

| Dimensión | Propuesta pendiente de aceptar |
|---|---|
| Recurso | Una Work del tenant, derivada del interés fuente |
| Partes | Un administrador y un mandante TenantParty locales por expediente |
| Fuente | Participación exacta y positiva del mandante en una revisión de titularidad general activada |
| Naturaleza | Administración general de composición; PR/MR/SR específicos y collection después |
| Base | La participación fuente; porcentaje administrado de 0–100 sobre ese interés, nunca sobre otra base implícita |
| Completitud | Borradores con datos pendientes; confirmar/activar requiere porcentaje administrado mayor que cero y hasta 100, sin exigir administrar todo el interés |
| Alcance | Territorio y fechas explícitos, contenidos en los de la fuente; mundial y fin abierto por elección expresa |
| Evidencia | DocumentVersions exactas del mandato, elegidas expresamente y con acceso independiente; ownership no prueba por sí solo facultad de administrar |
| Revisión | Operador distinto de todos los preparadores/editores del mandato, capacidades actuales, contraseña y TOTP fresco |
| Estado | Observaciones mantienen borrador; confirmar congela sin activar; activar vuelve a validar fuente, evidencia, alcance y conflictos |
| Coexistencia | Bloquear cualquier segundo mandato activado sobre el mismo interés, país/área y periodo, aunque ambos sean parciales |
| Corrección | Nuevo borrador enlazado; no recortar, retirar o reasignar automáticamente el mandato vigente o su fuente |

Ejemplo de la base propuesta: un mandante tiene 60% de la composición; administrar
el 50% de ese interés equivale exactamente al 30% de la obra. La titularidad
permanece en 60%. El porcentaje administrado no es un fee ni un share de cobro,
registro o ingresos. La porción no administrada no se asigna automáticamente.

La restricción propuesta de coexistencia es una limitación técnica de esta primera
entrega. No declara exclusividad jurídica del mandato ni supone que dos mandatos
parciales cubran porciones complementarias. Habilitar coexistencia requiere
reglas explícitas de partición, autoridad y límites que aún no existen.

La confirmación propuesta registra una revisión documental interna; no simula una
firma o una cesión. Cualquier condición obligatoria de la fuente debe mantenerse
bloqueante hasta su cumplimiento documentado. Los requisitos concretos de firma
y autoridad se consignan con la evidencia; no se crean proveedores o plantillas
legales por esta propuesta.

## Precisión y procedencia

Las entradas conservan NUMERIC(9,6), cadenas y aritmética exacta. El equivalente
sobre la obra puede necesitar hasta catorce decimales y será derivado y de solo
lectura: 33.333333% de 33.333333% equivale a 11.11111088888889% de la obra.
No se normaliza, redondea silenciosamente ni persiste otro porcentaje vigente
editable para el mismo interés.

La fuente identifica ownership, revisión, participación/mandante y activación
exactos del mismo tenant. Una corrección de titularidad no cambia esos enlaces.
Nombre, email, IPI, crédito, rol owner o relación P2 no sustituyen esa referencia.
Un mandato tampoco concede permisos de aplicación por su existencia.

## Alcance y sustituciones

**Esta propuesta no sustituye ADR 0001–0005.** Si se adopta, añadirá un perfil
propio de administración sin alterar titularidad, tenancy, identidad mínima,
grants, Documents local privado o secuencia general del proyecto. Los controles
propuestos aquí no se consideran aprobados hasta recibir la decisión del titular.

No crea código, tablas, capacidades o mandatos. No autoriza implementar todo R1,
R2/R3, contratos/firma, CWR, royalties o pagos. Las cargas reales y la operación
Kroma/O0/O1 permanecen pendientes. El PR documental continúa como borrador.
