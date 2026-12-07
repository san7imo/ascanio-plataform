# Mantenimiento de dependencias — P0

Fecha de revisión: 14 de noviembre de 2026 (America/Bogota).
Alcance: dependencias y controles de CI; sin nuevas funciones de negocio ni migraciones.

## Evidencia inicial

Los lockfiles de `b1629d1` producen 11 avisos Composer en 6 paquetes (Laravel y componentes Symfony) y 12 dependencias npm afectadas: 11 moderadas y una alta. El número npm incluye propagación de avisos a paquetes que dependen de otro afectado; no son 12 fallos independientes de la aplicación.

Se revisaron los requisitos de las versiones candidatas y los avisos del proveedor antes de instalar. No se encontraron llamadas de aplicación a Concurrency::run, normalizadores Symfony o configuración private_ranges en app/bootstrap/routes/config. Esto limita la evidencia de exposición actual, pero no justifica conservar versiones afectadas. En frontend, follow-redirects y qs llegan a través de Axios/Inertia; minimatch llega mediante herramientas de desarrollo.

Fuentes primarias:

- [Laravel: concurrencia](https://github.com/laravel/framework/security/advisories/GHSA-63hm-g96r-2m2q) y [Laravel 12.71.0](https://github.com/laravel/framework/releases/tag/v12.71.0).
- [Symfony: Serializer](https://github.com/symfony/symfony/security/advisories/GHSA-pxj9-jh84-vhm5); el resultado de Composer identifica además HttpFoundation, HttpKernel, Mime y Routing.
- [follow-redirects](https://github.com/follow-redirects/follow-redirects/security/advisories/GHSA-mrwp-f3q8-3g9p), [qs](https://github.com/ljharb/qs/security/advisories/GHSA-6pq8-jhm2-2vcw) y [minimatch](https://github.com/isaacs/minimatch/security/advisories/GHSA-g3hv-75wg-m249).
- [Vue language tools 3](https://github.com/vuejs/language-tools/releases/tag/v3.0.0), [minimatch 11.0.1](https://github.com/isaacs/minimatch/releases/tag/v11.0.1) y metadatos de las versiones concretas en npm/Packagist.

## Compatibilidad y decisión previa a la actualización

Laravel permanece en 12 y los componentes Symfony en 7.4, compatibles con PHP 8.3/8.4. Se eleva el mínimo directo de Laravel a 12.71. Los parches quedan fijados en composer.lock, sin añadir Symfony como dependencia directa innecesaria. El solver se ejecuta con actualización dirigida y cambios mínimos; una prueba preliminar descartó Mime 7.4.23 porque solo estaba publicada 7.4.22 para ese componente.

vue-tsc 2.2.12 es la última versión publicada de la rama 2 y fija @vue/language-core 2.2.12, que requiere minimatch 9 afectado según npm audit. Se migra explícitamente la herramienta de desarrollo a vue-tsc 3.3.14: requiere TypeScript >=5.0, satisfecho por el TypeScript instalado, y su language-core ya usa picomatch. La aplicación usa Vue 3 y no depende de Vue 2/vue-class-component retirados por esa generación. La migración se valida con typecheck y build, sin relajar tsconfig ni omitir errores. No cambia Vue, Inertia ni el framework backend de generación mayor.

La versión publicada typescript-eslint 8.72.2 todavía requiere minimatch ^10.2.2; 8.72.3 no está publicada. Se aplica un override exacto de minimatch 11.0.1 únicamente bajo @typescript-eslint/typescript-estree. Es un cambio fuera del rango transitivo de upstream, acotado y explícito: el código inspeccionado consume minimatch(filePath, pattern, { dot: true }), cuya API se conserva. Node 22.17.0 satisface sus engines. Su compatibilidad requiere comprobar el recorrido real de projectService con allowDefaultProject además del lint normal.

No se sobreescribe minimatch globalmente ni se fuerza un downgrade de eslint-plugin-vue sugerido por npm audit. El override no silencia el aviso: instala la versión corregida. Desarrollo es responsable de revisarlo en cada actualización de typescript-eslint y de retirarlo cuando la dependencia upstream resuelva una versión corregida y la auditoría/compatibilidad sigan pasando.

## Política de auditoría

CI audita ambos lockfiles en un job independiente, en PRs/push a main, semanalmente los lunes a las 12:00 UTC y bajo ejecución manual. Composer incluye dependencias de desarrollo y paquetes abandonados; npm incluye dependencias de desarrollo y no eleva el umbral mínimo de severidad. No necesita descargar/ejecutar los paquetes para auditar los lockfiles.

Los comandos son `composer audit --locked --abandoned=fail` y `npm run audit:check`. Un aviso, paquete abandonado o error de consulta devuelve fallo y bloquea la aprobación de este job. No hay continue-on-error, ignores ni excepciones activas. Configurar la protección de rama en GitHub para exigir el job es una operación distinta: el workflow por sí solo no garantiza esa protección.

Una futura excepción requiere revisión explícita en PR, identificador del aviso, versión/cadena afectada, exposición, medida compensatoria, responsable y fecha de caducidad; cualquier mecanismo de excepción debe validar esa caducidad. No introducir excepciones para conseguir un check verde ni asumir que la ausencia de avisos demuestra seguridad completa.

## Verificación

Versiones resultantes relevantes:

| Dependencia | Anterior | Lockfile P0 |
|---|---|---|
| laravel/framework | 12.69.3 | 12.71.0 |
| symfony/http-foundation, http-kernel, routing, serializer | 7.4.20 | 7.4.23 |
| symfony/mime | 7.4.19 | 7.4.22 |
| follow-redirects | 1.16.1 | 1.16.3 |
| qs | 6.16.0 | 6.17.1 |
| vue-tsc / @vue/language-core | 2.2.12 | 3.3.14 |
| minimatch bajo typescript-estree | 10.2.6 | 11.0.1 |

Resultados locales ejecutados con PHP 8.4.18, Node 22.17.0 y npm 10.9.2:

- Suite PostgreSQL/Redis: 43 pruebas y 153 aserciones, aprobadas; Pint aprobado.
- Lint, formato, TypeScript y build aprobados, sin cambios en reglas de validación ni código de aplicación.
- `npm run test:tooling`: una prueba de projectService/allowDefaultProject aprobada, sin diagnósticos semánticos; queda en CI para comprobar el override fuera del recorrido del lint habitual.
- Composer validate --strict y check-platform-reqs aprobados.
- `composer run audit:check`: cero avisos Composer y cero vulnerabilidades npm; incluye desarrollo y no usa excepciones.
- Instalación real de Composer y npm ci en una copia temporal limpia, sin vendor/node_modules, completadas desde los lockfiles. No se copiaron .env ni datos privados.
- Control negativo sin instalar paquetes: copias de los lockfiles originales en otro directorio temporal hicieron fallar ambos comandos de auditoría con exit 1 (11 avisos Composer y 12 dependencias npm). El check no pasa por omitir la instalación o por consultar un árbol vacío.

GitHub Actions comprueba además PHP 8.3/8.4 y el job dependency-audit sobre el head del PR. Los resultados locales no sustituyen ese estado remoto. No hay migraciones, datos de cliente, cambios de hosting ni despliegues en esta entrega.

## Seguimientos de soporte

La instalación avisa que ESLint 9.39.5 llegó a EOL y que lucide-vue-next fue deprecado a favor de @lucide/vue. Las [fechas oficiales de soporte de ESLint](https://eslint.org/version-support/) y la [guía de Lucide Vue](https://lucide.dev/guide/vue) requieren planificar migraciones con revisión de compatibilidad de plugins y de imports/iconos. No se declara que esas herramientas tengan soporte activo por pasar audit; tampoco se ocultan sus warnings.

Se mantienen en esta entrega de parches para evitar mezclar la migración del lint y los componentes visuales con la resolución de los avisos identificados. Desarrollo debe abrir un mantenimiento acotado antes de ampliar las herramientas dependientes; estos seguimientos no son excepciones a vulnerabilidades ni autorizan una compra de soporte comercial. El override de minimatch se revisa en la próxima actualización de typescript-eslint.

## Revisión del 29 de noviembre de 2026

La revalidación de PUB1.5 encontró 13 avisos en cinco paquetes del lockfile
aprobado el 22 de noviembre. Ese resultado histórico no certifica seguridad
futura. Se verificaron requisitos y resolución con un dry-run antes de instalar;
se conservaron Laravel 12.71.0, la plataforma PHP 8.3 y las dependencias npm.
No se omiten avisos ni dependencias de desarrollo.

| Paquete | Anterior | Corregida instalada |
|---|---|---|
| symfony/http-foundation | 7.4.23 | 7.4.25, dependencia transitiva compatible |
| symfony/http-kernel | 7.4.23 | 7.4.24 |
| symfony/mailer | 7.4.19 | 7.4.24 |
| symfony/routing | 7.4.23 | 7.4.24 |
| symfony/serializer | 7.4.23 | 7.4.24 |
| web-auth/webauthn-lib | 5.3.9 | 5.3.13 |

La actualización parcial usa versiones explícitas y cambios mínimos; no cambia
composer.json ni añade paquetes. Symfony conserva su rama 7.4 compatible con
PHP 8.3; WebAuthn conserva la rama 5.3. Esto no demuestra explotación previa ni
que todas las funciones afectadas sean utilizadas por la aplicación.

Fuentes primarias revisadas: [HttpKernel](https://symfony.com/cve-2026-133743),
[Mailer](https://symfony.com/cve-2026-133751),
[Routing](https://symfony.com/cve-2026-133746),
[Serializer](https://symfony.com/cve-2026-133761) y
[WebAuthn 5.3.13](https://github.com/web-auth/webauthn-framework/security/advisories/GHSA-rxc4-cg58-jrpw).
Composer informa también los restantes avisos cubiertos por esas versiones.

Las primeras consultas/descargas fallaron por timeouts de Packagist, GitHub y
npm. El fallback de npm devolvió además “Invalid package tree”; no se atribuyó
ese error al lockfile sin evidencia ni se regeneró para silenciarlo. Tras
restablecer la conectividad se completó la instalación y las auditorías directas
Composer/npm informaron cero avisos. Los errores de consulta siguen fallando
CI; no se cambiaron sus políticas. La revisión funcional y sus límites se
registran en [PUB1.5](../implementation/pub1-review.md).

## Revisión del 7 de diciembre de 2026

Al retomar C1 se revalidaron los lockfiles: Composer informó 31 avisos en tres
paquetes (18 de Laravel, uno de CBOR y doce de PKI). npm identificó dos paquetes
vulnerables directos de tooling, con propagación a sus dependientes. Se consultaron
avisos del proveedor, requisitos y resolución antes de instalar; no se silencian
avisos bajos ni dependencias de desarrollo.

| Paquete | Lock anterior | Lock corregido |
|---|---|---|
| laravel/framework | 12.71.0 | 12.74.0 |
| spomky-labs/cbor-php | 3.4.2 | 3.4.3 |
| spomky-labs/pki-framework | 1.6.3 | 1.6.4 |
| cross-spawn | 7.0.6 | 7.1.2 |
| minimatch, override acotado a typescript-estree | 11.0.1 | 11.0.10 |

Se mantiene Laravel 12 y PHP mínimo 8.3; la versión corregida de Laravel admite
PHP ^8.2 y su resolución mínima no agrega ni elimina paquetes. No cambia
composer.json. cross-spawn 7.1.2 admite Node >=8 y minimatch 11.0.10 Node 20 o
>=22; Node 22.17.0 satisface ambos. Solo cambian esas cinco versiones en los
lockfiles. Vue, Vite, TypeScript y el resto del framework de frontend permanecen
fijados. El override sigue siendo fuera del rango transitivo upstream y se
verifica mediante la prueba real de projectService, lint, tipos y build.

Fuentes primarias consultadas: [Laravel 12.74.0](https://github.com/laravel/framework/releases/tag/v12.74.0),
[validación numérica de Laravel](https://github.com/laravel/framework/security/advisories/GHSA-c25c-x5r7-2v5m),
[CBOR](https://github.com/Spomky-Labs/cbor-php/security/advisories/GHSA-38w6-mw8w-m6fx),
[PKI](https://github.com/Spomky-Labs/pki-framework/security/advisories/GHSA-xmjr-hx87-4x33),
[cross-spawn](https://github.com/moxystudio/node-cross-spawn/releases/tag/v7.1.1) y
[caché de minimatch](https://github.com/isaacs/minimatch/security/advisories/GHSA-3924-r96c-gp9w).
La primera candidata minimatch 11.0.8 corrigió los avisos altos, pero su auditoría
reveló el aviso de caché de severidad baja aplicable a 11.0.6–11.0.9. Se usa
11.0.10 para cubrirlo también. La resolución final se comprueba con auditoría,
sin excepciones. Estos resultados no prueban explotación previa ni la seguridad
futura de un lockfile; la revalidación sigue siendo parte de CI.


Con las cinco versiones finales, `composer run ci:check` y build se ejecutaron
el 7 de diciembre con PHP 8.4: 221 pruebas / 3759 aserciones, Pint, lint, formato,
tipos y tooling aprobados; auditorías Composer/npm sin avisos, sin excepciones.
Composer validate --strict y check-platform-reqs también aprobaron. PHP 8.3 se
verifica en CI. Las comprobaciones funcionales cubren aislamiento, revocación,
MFA y el nuevo recurso Work sin inferir que toda función vulnerable tuviera
exposición real. No hay cambios de producción ni requisitos de hosting nuevos.
