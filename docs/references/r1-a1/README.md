# Referencia local R1-A.1

7 de diciembre de 2026, America/Bogota. Datos sintéticos sobre la demo local;
ningún archivo real, producción, envío de correo o cambio de MFA.

- [Creación móvil](ownership-create-mobile.jpg), viewport 390 × 844.
- [Detalle de escritorio](ownership-show-desktop.jpg), viewport 1440 × 1000.
- [Detalle móvil](ownership-show-mobile.jpg), viewport 390 × 844.
- [Resultados de interacción](review.json) y [checksums](SHA256SUMS).

Se verificaron seis vistas sin desbordamiento horizontal: creación, edición,
detalle e índice; una declaración parcial con 33.333333%, países CO/MX e inicio
explícito/fin abierto; edición a 100% que permanece en borrador; dos revisiones;
apertura de historial con teclado; error de precisión desde el servidor;
búsqueda vacía y navegación Inertia autenticada a pública sin datos privados.
Sin excepciones JavaScript de la aplicación en el recorrido.

Las capturas muestran viewports, no el formulario entero. Se inspeccionaron las
imágenes de creación móvil y detalle de escritorio; la medición de ancho cubre
las seis vistas. Las peticiones a fonts.bunny.net se bloquearon únicamente en el
perfil aislado de QA: se revisó el fallback local, no su carga externa ni una
auditoría WCAG completa. El fixture parcial no acredita titularidad legal. La
evidencia documental se probó en PostgreSQL aislado; en demo las cargas reales
permanecen deshabilitadas. Revisión/activación son R1-A.2, todavía pendientes.
