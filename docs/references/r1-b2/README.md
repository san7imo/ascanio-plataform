# Revisión visual R1-B.2

Fecha: 7 de diciembre de 2026, America/Bogota. Chromium y servidor de pruebas
127.0.0.1:8003, base PostgreSQL ascanio_test. [Reporte](review.json),
[checksums](SHA256SUMS).

| Captura | Vista |
|---|---|
| [Revisión documental](review-desktop.jpg) | 1440 × 1000, otro operador con fuente exacta autorizada |
| [MFA móvil](review-mfa-mobile.jpg) | 390 × 844, credenciales vacías y campos accesibles |
| [Activada](active-desktop.jpg) | 1440 × 1000, activación separada con fecha/vigencia visibles |

Recorrido ejecutado con dos cuentas sintéticas y TOTP real: login/MFA,
preparador sin autoaprobación, observaciones que mantienen el borrador, decisiones
expresas por fuente, confirmación que congela sin activar, espera de otro paso
TOTP y activación separada. Se comprueban campos sensibles vacíos tras observaciones,
historia con teclado, corrección por el capturista conservando el expediente
activo y navegación Inertia al público sin props de Rights/revisiones.

Se inspeccionaron las tres capturas. El reporte registra siete vistas de escritorio
/móvil sin desbordamiento horizontal observado y sin excepciones JavaScript.
Se bloquearon fuentes remotas en ese perfil y se usó el fallback local. Esta
revisión no es una auditoría completa de accesibilidad o validez jurídica.

Solo el montaje de la base de pruebas usa documentos/adaptadores sintéticos.
El servidor de pruebas mantiene las cargas deshabilitadas y lee el archivo exacto
preparado por el fixture. La demo local ascanio conserva sus datos y su MFA;
no se habilitaron cargas reales ni se operó sobre Kroma.
