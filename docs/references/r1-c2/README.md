# Revisión visual R1-C.2

Fecha: 10 de diciembre de 2026, America/Bogota. Chromium y servidor local de pruebas
127.0.0.1:8005, PostgreSQL ascanio_test. [Reporte](review.json),
[checksums](SHA256SUMS).

| Captura | Vista |
|---|---|
| [Revisión documental](review-desktop.jpg) | 1440 × 1000, revisión independiente del mandato exacto |
| [MFA móvil](review-mfa-mobile.jpg) | 390 × 844, credenciales vacías y controles accesibles |
| [Mandato activado](active-desktop.jpg) | 1440 × 1000, administración parcial y activación separada |

Se prepara un mandato sintético al 50% sobre un interés exacto del 60%, con
DocumentVersion propia elegida expresamente. El recorrido contempla login/MFA de
dos cuentas, prohibición de autoaprobación, descarga autenticada del archivo
exacto, observaciones que mantienen borrador, confirmación que congela sin activar,
espera de otro paso TOTP y activación separada. El equivalente calculado conserva
30% de la obra sin modificar ownership.

También comprueba campos sensibles vacíos, historial por teclado, nuevo borrador
de corrección sin retirar el mandato activo y navegación Inertia al público sin
props de administración/documentos/revisiones. Las capturas y el reporte se
incorporan después de ejecutar e inspeccionar el recorrido; no se presentan como
una auditoría completa de accesibilidad o validez jurídica.

Reporte: 7 vistas inspeccionadas, 9 interacciones aprobadas, cero desbordamientos horizontales y cero excepciones JavaScript. El flujo del navegador pasó el 10 de diciembre de 2026. Solo el montaje aislado usa adaptadores/documentos sintéticos. El servidor web de
pruebas conserva cargas deshabilitadas y el adaptador real por defecto sigue
cerrado. La demo ascanio conserva sus datos y su MFA, sin fuentes activadas
fabricadas ni cargas reales. Kroma no se operó.
