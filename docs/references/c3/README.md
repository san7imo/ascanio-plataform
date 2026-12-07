# C3 — Evidencia local de releases

Fecha: 7 de diciembre de 2026, America/Bogota. Base main a6d82f2, C2 integrado;
C3 en feat/catalog-releases. Datos sintéticos de la demo local, sin producción.

El [informe](review.json) registra ocho vistas a 1440/390 px: alta, edición,
detalle, lista, gate MFA y portal compartido. Comprueba crear dos releases que
reutilizan la misma grabación, tres ocurrencias en el primero, cambio de orden
con IDs/nombres conservados, dos revisiones, historial por teclado, búsqueda
vacía y raíz pública sin props de cuenta/catálogo. Sin overflow horizontal ni
excepciones JavaScript en todo el recorrido.

| Muestra de viewport | Referencia |
|---|---|
| Release de escritorio con pistas e historial | [Captura](release-show-desktop.jpg) |
| Detalle móvil | [Captura](release-show-mobile.jpg) |
| Formulario de edición móvil | [Captura](release-edit-mobile.jpg) |

Los [hashes](SHA256SUMS) cubren informe y tres imágenes originales. Las ocho
capturas locales permanecen en .local/c3-review, ignorado por Git. Las muestras
versionadas son de viewport, no de página completa ni una auditoría WCAG.

La fuente fonts.bunny.net se bloqueó solo en el perfil exclusivo de QA por
latencia; las capturas muestran fallback. No se cambió runtime para ocultarla.
No se activó MFA en la demo ni hubo correo real, audio, distribución o compras.
Las invitaciones/proyecciones/revocación se comprueban con fixtures PostgreSQL,
sin acreditar SMTP, Kroma o publicación. [Entrega C3](../../implementation/c3-releases.md).
