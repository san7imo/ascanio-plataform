# R1-C.2 — Revisión documental y activación de administración

Fecha: 8 de diciembre de 2026, America/Bogota.
Estado: implementación local en revisión sobre main 155b715, con R1-C.1 integrado
mediante PR #28. Decisiones del titular adoptadas en [ADR 0006](../adr/0006-composition-administration-profile.md).
No se declara habilitación de archivos reales ni validación jurídica.

## Perfil y flujo

Un administrador y un mandante/interés fuente exacto por expediente. El porcentaje
administrado es explícito, positivo y hasta 100 sobre esa participación; no exige
administrar el 100% ni modifica ownership. Administrar 50% de una participación
del 60% conserva 60% de titularidad y muestra 30% de la obra como equivalente
calculado, sin crear un fee, share de cobro o registro.

1. Preparación conserva revisiones, base, nombres, evidencia y alcance explícitos.
2. Otro operador autorizado registra observaciones o confirmación documental de
   la revisión/hash exactos. Todos los preparadores/editores del expediente quedan
   excluidos aunque sean owner o reciban capacidades de confirmación después.
3. Observaciones mantienen el borrador editable. Confirmar exige administrador,
   porcentaje positivo, alcance completo contenido en la fuente, evidencia exacta
   limpia/disponible y decisiones expresas sobre condiciones; congela sin activar.
4. Activar es otra operación con contraseña y un TOTP nuevo. Revalida autoridad,
   fuente exacta activada/positiva, alcance, bytes/checksum y condiciones del mandato.
   Solo se activa dentro de la vigencia declarada en la zona del tenant; una
   confirmación futura o histórica no habilita una activación fuera de fecha.
5. Una corrección crea otro borrador vinculado a la revisión congelada anterior,
   conserva la participación fuente, nombres/evidencia y no termina, recorta,
   reasigna o reemplaza automáticamente el mandato activo.

El revisor y el activador pueden ser la misma persona, siempre distinta de los
preparadores y con autoridad vigente y un paso MFA nuevo por operación. La firma
no se exige por defecto, pero un requisito documental obligatorio de firma,
representación u otro tipo no puede descartarse como no aplicable. El sistema
registra revisión interna; no simula proveedor de firma ni certifica validez legal.

## Conflictos y fuente

Se bloquea cualquier segundo mandato activado del mismo tenant/perfil sobre la
misma participación exacta: ownership, revisión y mandante. Un país/área y un día
inclusivo compartidos bastan para bloquearlo, incluso 50% + 50% o distintos
administradores. Mundial intersecta cualquier país. Intereses de mandantes
distintos se evalúan por separado; no se bloquean por compartir Work.

La fuente se revalida con sus referencias tipadas y hash original, sin copiar el
porcentaje de ownership al porcentaje administrado. El bloqueo común se toma en
el agregado mutable de titularidad fuente; bloquear solo cada mandato no impediría
la carrera de dos expedientes. No se exige UPDATE sobre tablas append-only para
poder leer/bloquear su agregado. Fuente, alcance y evidencia de ownership no se
convierten automáticamente en evidencia de facultad para administrar.

## Persistencia y seguridad

La migración 2026_12_08_000001 añade reviews/activations privadas, FKs compuestas a
administración/revisión/revisión documental y procedencia de corrección separada
de la fuente ownership existente. Extiende el guard de C.1 para admitir únicamente
transiciones draft → confirmed → active, sin avanzar versión al confirmar/activar.
No se reescribe 000008 ni se modifican los guards de composición o masters.

El historial permanece append-only y los links de confirmación/activación se
comprueban al commit. PostgreSQL rechaza autoaprobación, estados arbitrarios,
revisiones congeladas nuevas, conjuntos documentales tardíos y solapamientos.
Las capacidades nuevas confirm/activate pertenecen a rights.composition_administration;
solo se amplía automáticamente el owner mediante upgrade auditado. Los roles y
grants previos no adquieren autoridad por propagación.

Las operaciones se confirman en transacción con auditoría y consumo MFA. Reintentos
idénticos no duplican efectos ni consumen otro código, pero vuelven a comprobar
la autoridad actual; una clave ya usada no admite contenido distinto. Un fallo
de auditoría revierte evento, estado y consumo MFA. Nuevas transiciones siempre
revalidan evidencia y condiciones actuales.

La UI separa preparación, confirmación y activación, muestra bloqueos/historia y
limpia credenciales tras cada envío. Cada documento conserva autorización propia
para metadata y descarga. Sin acceso documental no se muestran decisiones o
justificaciones privadas. El catálogo y sus grants no exponen administración.

## Comprobaciones

En CI, los jobs `verify (8.3)` y `verify (8.4)` del último commit aprobaron **387 pruebas / 7.900 aserciones cada uno**, Pint, ESLint, Prettier, Vue TypeScript, tooling, frontend build, `git diff --check` y `npm audit` (0 vulnerabilidades). El lockfile actualiza solo paquetes compatibles: Laravel 12.74.0 → 12.76.0, Guzzle 7.15.5 → 7.17.4, Carbon 3.14.2 → 3.15.2 y Predis 3.7.0 → 3.7.1, más dependencias requeridas.

`composer audit` informa 33 advisories para Laravel 12.76.0. Se confirmó una discrepancia de metadatos para los rangos por rama: por ejemplo, GitHub muestra en advisories recientes los rangos/parches de Laravel 12 y 13 como entradas separadas (`<12.76.0`, `>=12.76.0`; `<13.46.0`, `>=13.46.0`), mientras que Composer recibe `affectedVersions` como `<12.76.0|<13.46.0`. En Composer, `|` significa OR, así que esta expresión también coincide con 12.76.0 aunque la ficha oficial declara esa versión corregida ([GHSA-fm9p-5jp3-v552](https://github.com/laravel/framework/security/advisories/GHSA-fm9p-5jp3-v552), [release 12.76.0](https://github.com/laravel/framework/releases/tag/v12.76.0), [sintaxis de Composer](https://getcomposer.org/doc/articles/versions.md)). No se puede concluir que los 33 reportes sean falsos positivos: al menos uno de los avisos actuales solo declara parche `>=13.46.0`, sin parche 12 publicado ([GHSA-4829-mfp9-g3rr](https://github.com/laravel/framework/security/advisories/GHSA-4829-mfp9-g3rr)); el feed también aplana rangos como `>=12.45.0` / `<13.27.0`, aunque la ficha publica `>=12.68.0` como parche para la rama 12 ([GHSA-5wcm-3v2w-8362](https://github.com/laravel/framework/security/advisories/GHSA-5wcm-3v2w-8362)). La última versión 12 disponible en Packagist sigue siendo 12.76.0. No se añadió supresión ni se cambió de major: `dependency-audit` sigue rojo hasta que se corrijan los metadatos o Laravel publique una actualización 12 que elimine los avisos realmente aplicables. La base integrada PR #28 conserva 367 pruebas / 7.608 aserciones.

El recorrido de navegador del 10 de diciembre de 2026 aprobó 7 vistas, 9 interacciones y cero excepciones/desbordamientos; revisó dos cuentas, MFA, documento exacto, observaciones, confirmación, activación, corrección e Inertia público. Ver [reporte y capturas](../references/r1-c2/README.md). La prueba se ejecutó en `ascanio_test` local; no acredita operación en Kroma.

## Límites y continuación

R1-C.2 no habilita operación real en Kroma, cargas/audio reales, PR/MR/SR,
collection, contratos/firma, fees, CWR, royalties o pagos. O0/O1 siguen pendientes.
El cierre técnico de este perfil exige sus checks y UI; no completa todos los
perfiles R1. El siguiente perfil requiere su propia decisión de alcance.
