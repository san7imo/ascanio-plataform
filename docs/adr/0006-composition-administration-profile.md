# ADR 0006 — Administración de composiciones: borradores y propuesta de activación

Fecha: 7 de diciembre de 2026, America/Bogota.
Estado: **R1-C.1 implementado localmente para revisión; R1-C.2 sigue propuesto**.
El titular eligió administración de composiciones. Ante su continuación, el trabajo
se limita a borradores privados con un administrador y un mandante, sobre un
interés exacto activado y con porcentaje introducido expresamente. Este alcance
se anunció como supuesto de implementación revisable, no como aprobación expresa
de todas las reglas económicas y de activación de esta ADR.

## Contexto

[R1-A](../implementation/r1-composition-ownership.md) y
[R1-B](../implementation/r1-master-ownership.md) están integrados: titularidad
general de composición y master, con sus bases, evidencia y activación separadas.
Main 081d2d7 integra PR #26, con CI PHP 8.3/8.4 aprobado (350 pruebas / 7105 aserciones).

El titular eligió administración de composiciones. R1-C.1 concreta el supuesto inicial para preparar datos sin activar un mandato.
Antes de R1-C.2 deben resolverse expresamente las reglas definitivas de
revisión/activación y coexistencia; PR/MR/SR permanecen fuera del perfil general.
El [paquete R1-C](../implementation/r1-composition-administration.md) audita
la base real y desglosa las entregas que dependerán de esa decisión.

## Alcance inicial y decisiones de activación pendientes

| Dimensión | Alcance de borrador / propuesta pendiente para R1-C.2 |
|---|---|
| Recurso | Una Work del tenant, derivada del interés fuente |
| Partes | Un administrador y un mandante TenantParty locales por expediente |
| Fuente | Participación exacta y positiva del mandante en una revisión de titularidad general activada |
| Naturaleza | Administración general de composición; PR/MR/SR específicos y collection después |
| Base | La participación fuente; porcentaje administrado de 0–100 sobre ese interés, nunca sobre otra base implícita |
| Completitud | Borradores con datos pendientes; confirmar/activar requiere porcentaje administrado mayor que cero y hasta 100, sin exigir administrar todo el interés |
| Alcance | Declaración progresiva en borrador; los valores declarados deben caber en la fuente. Mundial y fin abierto por elección expresa |
| Evidencia | DocumentVersions exactas del mandato, elegidas expresamente y con acceso independiente; ownership no prueba por sí solo facultad de administrar |
| Revisión (R1-C.2 propuesto) | Operador distinto de todos los preparadores/editores del mandato, capacidades actuales, contraseña y TOTP fresco |
| Estado (R1-C.2 propuesto) | Observaciones mantienen borrador; confirmar congela sin activar; activar vuelve a validar fuente, evidencia, alcance y conflictos |
| Coexistencia (R1-C.2 propuesto) | Bloquear cualquier segundo mandato activado sobre el mismo interés, país/área y periodo, aunque ambos sean parciales |
| Corrección (R1-C.2 propuesto) | Nuevo borrador enlazado; no recortar, retirar o reasignar automáticamente el mandato vigente o su fuente |

Ejemplo de la base del borrador: un mandante tiene 60% de la composición; administrar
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

**Esta ADR no sustituye ADR 0001–0005.** El borrador añade un perfil propio
sin alterar titularidad, tenancy, identidad mínima, grants, Documents local privado
o secuencia general. La implementación de R1-C.1 sustituye únicamente el estado
anterior «sin código» de esta propuesta. Los controles propuestos de confirmación,
activación, coexistencia y corrección no se consideran aprobados por continuar.

[R1-C.1](../implementation/r1-c1-composition-administration-drafts.md) incorpora
borradores, cinco tablas privadas, tres capacidades y UI; no crea confirmaciones
o activaciones de administración. La titularidad fuente conserva su porcentaje.
Esto no autoriza todo R1, R2/R3, contratos/firma, CWR, royalties o pagos.
Las cargas reales y Kroma/O0/O1 siguen pendientes.
