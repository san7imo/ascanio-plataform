# Revisión visual R1-B.1

Fecha: 7 de diciembre de 2026, America/Bogota. Chromium local, demo sintética,
localhost:8000. [Reporte de interacción](review.json) y [checksums](SHA256SUMS).

| Captura | Vista |
|---|---|
| [Crear](master-create-desktop.jpg) | 1440 × 1000, selección explícita de Recording y borrador parcial |
| [Editar móvil](master-edit-mobile.jpg) | 390 × 844, captura 60%/40% sin asignación automática |
| [Detalle](master-show-desktop.jpg) | 1440 × 1000, base total master y estado borrador |
| [Detalle móvil](master-show-mobile.jpg) | 390 × 844, navegación y lectura sin desbordamiento horizontal |

El recorrido crea una revisión con 33.333333%, la edita a dos titulares 60/40,
comprueba que el 100% permanece en borrador y conserva la primera revisión. Abre
historial con teclado, rechaza un séptimo decimal con errores de campo/resumen,
comprueba búsqueda vacía y navegación Inertia al sitio público sin props privados.
No se observaron excepciones JavaScript. Se inspeccionaron las capturas de detalle
escritorio y edición móvil. Las fuentes remotas se bloquearon en este perfil de
prueba; se usó el fallback local. No es una auditoría completa de accesibilidad.

No hay documentos reales: la demo mantiene cargas deshabilitadas y no se modifica
su MFA. Las pruebas de evidencia se ejecutan aparte en ascanio_test. Los nombres,
porcentajes, fechas e IDs son sintéticos y no acreditan titularidad real.
