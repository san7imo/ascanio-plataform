# R1-A.1 — Borradores privados de titularidad de composición

Fecha: 7 de diciembre de 2026, America/Bogota.
Estado: integrado mediante [PR #22](https://github.com/san7imo/ascanio-plataform/pull/22),
main 4f25a44; CI PHP 8.3/8.4 aprobado (297 pruebas / 5894 aserciones). La habilitación
operativa sigue pendiente O0/O1. [R1-A.2](r1-a2-review-activation.md) entrega el siguiente
paquete en revisión; esta nota conserva los límites originales de A1. Base main dde658d: [PR #21](https://github.com/san7imo/ascanio-plataform/pull/21)
integra el perfil acordado, con CI PHP 8.3/8.4 y auditorías aprobados.
[ADR 0004](../adr/0004-first-composition-ownership-profile.md) y el
[perfil R1-A](r1-composition-ownership.md) conservan las decisiones de producto.

## Comportamiento entregado

El espacio dispone de **Titularidad de composiciones**: listado/búsqueda
paginados, creación, consulta, edición optimista e historial paginado. Solo
borradores privados de titularidad general sobre una Work local. No se exige
grabación, ISRC/ISWC, identificadores de titulares o cuentas para contrapartes.
El operador selecciona expresamente las TenantParties; créditos, relaciones,
roles y custodia no crean participaciones ni autoridad.

Cada titular declara una cadena decimal o null. Vacío conserva desconocido,
0 es un porcentaje explícito y 100 no se propone automáticamente. Se admiten
hasta seis decimales, rango 0–100, sin float, exponente, coma o redondeo. Un valor
no canónico como 01.5 se rechaza. La aplicación calcula con enteros en millonésimas;
PostgreSQL conserva NUMERIC(9,6). El tipo NUMERIC por sí solo no rechaza entradas
con exceso de escala: esa comprobación ocurre antes de persistir. La suma conocida,
huecos y estado incompleto/inferior/exacto/superior se muestran sin normalizar.
Un borrador puede estar vacío o sobreasignado: ningún total lo activa.

Una distribución tiene una sola Work, perfil composition_general_v1, naturaleza
de titularidad general y base whole_work de 100.000000, establecidos por servidor.
No crea PR/MR/SR, masters, administración, cobro, contratos, splits, CWR o cesiones.
Tampoco nuevos grants, exportaciones o enlaces de cuenta. La obra no se reasigna
al editar; para otro recurso se prepara otro expediente.

## Alcance territorial y temporal

- Catálogo global versionado de 248 países/áreas, con códigos ISO alpha-2 y M49
  tal como figuran en [UNSD M49](https://unstats.un.org/unsd/methodology/m49/overview/),
  consultado el 7 de diciembre de 2026 (America/Bogota). Snapshot de códigos,
  nombres ingleses y M49 en database/data/ownership-territories-v1.json; SHA-256
  4096ff71750289a36034e32224aff6c5a72d81829f88b3edef0b0e7f4bfaed8a, comprobado por
  la migración. La UI usa Intl.DisplayNames en español y muestra el código.
  Es un catálogo técnico de países/áreas, no una conclusión jurídica territorial.
- Modos unspecified, worldwide o countries. Mundial exige elección expresa;
  países exige lista canónica, ordenada, sin duplicados. Los demás modos exigen
  lista vacía. Códigos ausentes del snapshot se rechazan; ampliar el catálogo
  exige revisión y migración posterior, sin alterar el snapshot ya ejecutado.
- Fechas civiles YYYY-MM-DD inclusivas. Dos periodos que comparten una fecha
  se solapan en esa fecha; comparar rangos inclusivos al implementar R1-A.2.
  Inicio desconocido permanece null. Fin: unspecified, date u open explícito;
  solo date admite/exige valid_until; inicio posterior al fin se rechaza.
  Una fecha ausente no se interpreta como infinito ni como fecha actual.
- El historial registra UTC y se muestra en la zona del workspace. Fechas de
  vigencia son fechas civiles declaradas, sin conversión automática de zona.
  La selección anterior concreta la representación técnica, no valores jurídicos
  por defecto. R1-A.2 debe comprobar completitud, aplicabilidad y solapamientos.

## Versiones, fuentes y separación de funciones

composition_ownerships identifica el expediente y su revisión actual. Cada
save bloquea actor, tenant y agregado, comprueba capacidad/contexto y versión,
y escribe una nueva composition_ownership_revision con snapshot canónico y
SHA-256. Nombres de titulares, versión local de la ficha y título de Work se
capturan al incorporarlos; cambios posteriores de origen no reescriben el
expediente. La versión de ficha es procedencia de captura, no verificación legal.
No se copian contactos, bancos, datos fiscales o identidades globales.

Las filas NUMERIC de titulares, países y DocumentVersions pertenecen a la
revisión. No hay un segundo juego de porcentajes actuales editable en paralelo.
Las fuentes son FKs compuestas a versiones exactas: Documents conserva archivos,
análisis y descarga. Una fuente nueva requiere estado clean y permiso Documents;
una referencia previa que pierde disponibilidad se conserva como incidencia.
La descarga autenticada D1 vuelve a comprobar autorización, bytes y checksum;
metadata clean no demuestra por sí sola disponibilidad física o validez jurídica.

Sin acceso Documents, la proyección omite fuentes/IDs/checksums de archivos,
las opciones están vacías y guardar conserva el conjunto anterior. No permite
insertar o borrar referencias ocultas. Documents.view permite leer metadata;
documents.download sigue siendo independiente. No se copian rutas de storage ni
se añaden URLs públicas. O1 mantiene cargas reales deshabilitadas.

UPDATE/DELETE/TRUNCATE de revisiones y sus filas se rechazan en PostgreSQL.
Triggers diferidos contrastan al commit los conjuntos exactos de titulares,
países y evidencias con el snapshot: impiden tanto ausencia de filas como INSERT
tardío. Otro guard exige que la revisión actual exista. La identidad/procedencia
del expediente no se reasigna. Las FKs compuestas evitan cruces de tenants.
El hash permite comparar el payload canónico; no se declara invulnerabilidad
frente al administrador de infraestructura.

recorded_by se deriva del actor de cada revisión, inmutable. R1-A.2 utilizará
todos los preparadores/editores del expediente para excluir revisión propia.
No se acepta preparador, revisor, base, perfil o estado desde el body. Todavía
no hay capacidades, endpoints ni transiciones de confirmación/activación.
No se implementa firma o autoaprobación; el mismo revisor elegible podrá confirmar
y activar con MFA nuevo en cada operación cuando R1-A.2 esté implementado.

## Acceso y migración

Solo membership activa y scope tenant, tenant.view, catalog.work.view y
rights.composition.view permiten consultar. Esta última capacidad autoriza
nombres y participaciones capturados; no abre la ficha privada de Parties.
Crear/editar exige además parties.view y rights.composition.create/update.
No se admiten assigned_resources de Rights antes de implementar sus asignaciones.
Un grant Work de resumen/créditos/editor no concede acceso a Rights; representación
P2, crédito, coincidencia de email y gobierno del tenant tampoco lo conceden.
Toda recuperación/lista/conteo/historial/selector se filtra por tenant autorizado.
La auditoría registra recurso, revisión y hash; no porcentajes, documentos o MFA
completos. Las visitas al detalle se auditan también.

2026_12_07_000004 añade un catálogo global y cinco tablas privadas. Añade tres
capacidades y amplía únicamente el bundle owner protegido, con auditoría de
migración y conservación de epochs/grants existentes. No amplía roles ordinarios.
El downgrade solo admite esquema prístino sin registros, evidencia de upgrade,
asignaciones ordinarias o propuestas de invitación que utilicen las capacidades.
Con historia requiere corrección hacia delante. Se adaptan pruebas históricas
para retirar esta capa antes de reconstruir sus baselines, sin editar migraciones
compartidas.

Aplicada únicamente sobre la demo local PostgreSQL 127.0.0.1:55432/ascanio,
con guard de entorno/configuración y uploads=false. Tests destructivos restringidos
a ascanio_test. No se ejecutó migración, DDL, despliegue o limpieza en Kroma.
La [guía runtime](../operations/postgresql-runtime-role.md) añade SELECT del
catálogo, CRUD del padre y solo SELECT/INSERT de revisiones/filas; el LOGIN de
prueba no es propietario, superusuario ni BYPASSRLS y no puede reescribir
historia/auditoría, alterar catálogo o deshabilitar guards.

## Verificación y límites

Las pruebas focalizadas ejecutadas: 14 aprobadas / 589 aserciones, incluidos
upgrade, rollback prístino, LOGIN runtime real y carrera con dos usuarios.
Cubren aislamiento A/B, cambio de workspace, ausencia de contexto, permisos y
revocación, grants Work sin Rights, decimales, nulos, duplicados, bases/estados
inyectados, territorios/fechas, fuentes exactas y ocultas, historia/checksum,
conjuntos sellados y rollback ante fallo de auditoría. Son pruebas PostgreSQL,
no SQLite. La regresión completa y checks finales se registran al cierre abajo.

La [revisión de navegador](../references/r1-a1/README.md) conserva capturas y
resultados con fixtures; la demo tiene un expediente de dos revisiones (33.333333%
y 100%), que sigue draft, sin fuente real. No se alteró MFA ni la clave de demo.

**Siguiente: R1-A.2.** Confirmación documental con segundo operador, capacidades
separadas, MFA nuevo, condiciones de fuente explícitas, congelación y corrección
por nueva versión, activación transaccional y conflictos de alcance/vigencia.
Debe probar fuentes realmente disponibles y permisos de descarga, total exacto,
preparadores excluidos, concurrencia y continuidad de la versión efectiva.
R1-A.1 no cierra R1-A ni el R1 general; no habilita archivos reales ni producción.

Checks de cierre local ejecutados: composer run ci:check mediante PHP 8.4
(config/Wayfinder, ESLint, Prettier, vue-tsc, pruebas de tooling, Pint,
297 pruebas / 5888 aserciones y auditorías Composer/npm sin avisos), npm run build
con PHP_BINARY=php8.4 y Pint con caché nueva sobre los 265 archivos PHP del árbol.
La pasada focalizada final añade la comprobación de bases/perfiles nulos en el
CHECK PostgreSQL: 14 pruebas / 589 aserciones. La regresión remota del PR comprobará
además PHP 8.3 y 8.4. Enlaces/fences Markdown y git diff --check revisados.
