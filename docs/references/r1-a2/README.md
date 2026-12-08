# Revisión local R1-A.2

7 de diciembre de 2026, America/Bogota. Dos cuentas verificadas distintas con
MFA y evidencia sintética, exclusivamente en APP_ENV=testing / ascanio_test,
servidor loopback 127.0.0.1:8002. El capturista de la demo habitual y su MFA no
se modificaron. No hay datos/archivos reales, correo enviado ni producción.

- [Formulario de revisión móvil](review-form-mobile.jpg), 390 × 844.
- [Campos sensibles vacíos](review-mfa-mobile.jpg), 390 × 844.
- [Expediente activado](active-desktop.jpg), 1440 × 1000.
- [Resultado del recorrido](review.json) y [checksums](SHA256SUMS).

El recorrido comprueba que el preparador no puede revisar; un segundo operador
inicia sesión con MFA real, guarda observaciones sin congelar, confirma mediante
decisiones expresas y otro código, y activa con una tercera operación/código.
Se esperó un paso TOTP nuevo entre operaciones; no se aceptan códigos repetidos.
El formulario limpia contraseña/código y sus defaults tras guardar. La revisión
detectó y corrigió esa limpieza antes de repetir el recorrido completo aprobado.

Se verificaron siete vistas sin desbordamiento horizontal, apertura de historial
con teclado, preparación de una corrección que no retira la activación anterior,
y navegación Inertia a la web pública sin props Rights/reviews. Sin excepciones
JavaScript de aplicación. Otras dos capturas enfocan campos y matriz de decisiones;
se inspeccionaron visualmente las tres imágenes versionadas.

Las imágenes son viewports, no páginas completas. Bunny Fonts se bloqueó solo en
el perfil aislado de QA: se revisó fallback local, no carga externa o auditoría
WCAG completa. La evidencia sintética fue creada por adaptadores protegidos para
testing; el servidor de revisión mantuvo uploads=false y los adaptadores normales
cerrados. Al terminar se cerraron ese servidor y el navegador, conservando la
demo habitual 8000 con sus datos y cargas reales deshabilitadas. No se acredita
validez jurídica, disponibilidad Kroma, firma o recepción por un tercero.
