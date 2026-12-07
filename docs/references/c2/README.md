# C2 — Evidencia local de grabaciones y perfiles artísticos

Fecha: 7 de diciembre de 2026, America/Bogota. Base main d8e5fec con C1 integrado;
entrega C2 en feat/catalog-recordings-artists. Solo datos sintéticos en demo local.

El [informe](review.json) registra 14 vistas a 1440/390 px, sin overflow horizontal
ni excepciones JS, y los recorridos de alta, edición, búsqueda vacía, historial
por teclado, gate MFA, portales separados y raíz pública sin props privadas.
La grabación final tiene dos créditos, dos obras vinculadas y dos revisiones;
el grupo tiene dos integrantes declarados. No hay archivos de audio ni shares.

| Muestra de viewport | Referencia |
|---|---|
| Perfil artístico móvil, grupo con dos integrantes | [Captura](artist-show-mobile.jpg) |
| Grabación de escritorio, metadata/créditos/vínculos e historial | [Captura](recording-show-desktop.jpg) |
| Alta de grabación móvil, campos opcionales | [Captura](recording-create-mobile.jpg) |

Los [hashes SHA-256](SHA256SUMS) incluyen informe y tres imágenes originales.
Las 14 capturas completas del recorrido permanecen en .local/c2-review, ignorado
por Git; las tres versionadas son muestras de viewport, no de página completa.

La fuente fonts.bunny.net se bloqueó solo en el perfil exclusivo de QA por
latencia; se muestra fallback. No se alteró runtime ni se verificó esa carga
externa. La demo conservó su configuración MFA: se comprobó el gate sin
activarlo ni enviar correo. La colaboración y sus denegaciones se prueban con
fixtures PostgreSQL; esto no acredita SMTP, WCAG completo o producción/Kroma.
Ver [entrega y checks de C2](../../implementation/c2-recordings-artists.md).
