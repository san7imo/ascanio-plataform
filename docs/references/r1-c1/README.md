# Revisión visual R1-C.1

Fecha: 7 de diciembre de 2026, America/Bogota. Chromium y servidor de pruebas
127.0.0.1:8004, PostgreSQL ascanio_test. [Reporte](review.json),
[checksums](SHA256SUMS).

| Captura | Vista |
|---|---|
| [Crear borrador](administration-create-desktop.jpg) | 1440 × 1000, selección expresa de interés fuente y administrador |
| [Edición móvil](administration-edit-mobile.jpg) | 390 × 844, fuente conservada y porcentaje del interés |
| [Detalle](administration-show-desktop.jpg) | 1440 × 1000, equivalente derivado y evidencia independiente |
| [Detalle móvil](administration-show-mobile.jpg) | 390 × 844, sin acciones de confirmación/activación |

El fixture crea una titularidad sintética activada mediante su revisión independiente
y evidencia de prueba. El navegador prepara después un mandato con 50% de un
interés del 60%, comprueba el equivalente del 30%, edita a 33.333333% y verifica
19.99999980000000% derivado y dos revisiones inmutables. También prueba límites
de precisión/territorio, búsqueda acotada, historial por teclado y navegación
Inertia al público sin conservar props privados.

Se ejecutó el recorrido y se inspeccionaron las cuatro capturas. El reporte
registra cuatro vistas sin desbordamiento horizontal y ninguna excepción
JavaScript. Se bloquearon fuentes remotas en ese perfil. No equivale a una
auditoría completa de accesibilidad o validez legal.
Solo el montaje aislado usa adaptadores/DocumentVersions sintéticos; el servidor
de pruebas mantiene cargas deshabilitadas. La demo local conserva sus datos/MFA,
sin fabricar una titularidad activada ni habilitar cargas reales. Kroma no se operó.
