# P2 — Evidencia local de relaciones y afiliaciones

Fecha: 7 de diciembre de 2026, America/Bogota. Base main a087f7f, C3 integrado;
P2 en feat/party-representation. Solo datos sintéticos de la demo local.

El [informe](review.json) registra 12 vistas a 1440/390 px: altas, ediciones,
detalles y listas de ambos tipos. Comprueba una relación con alcance Work,
facultades/territorio/vigencia declarados, una afiliación a organización local,
referencia con ceros iniciales, fechas opcionales, dos revisiones conservadas,
historial por teclado, búsquedas vacías y raíz pública sin props privadas.
Sin overflow horizontal ni excepciones JavaScript.

| Muestra de viewport | Referencia |
|---|---|
| Relación con alcance y facultades declaradas | [Escritorio](relationship-show-desktop.jpg) |
| Afiliación privada provisional | [Móvil](affiliation-show-mobile.jpg) |
| Edición de relación | [Móvil](relationship-edit-mobile.jpg) |

Los [hashes](SHA256SUMS) cubren informe y tres capturas originales. Las 12
capturas locales permanecen en .local/p2-review, ignorado por Git. Las muestras
son de viewport, no de página completa ni una auditoría WCAG.

fonts.bunny.net se bloqueó solo en el perfil exclusivo de QA por latencia; las
capturas muestran fallback. No se cambió runtime para ocultarlo. El navegador
no subió archivos: O1 sigue pendiente y uploads reales deshabilitados. Evidencia,
versiones exactas, permisos y descargas se comprueban con archivos/adaptadores
sintéticos aislados en ascanio_test. No se certificó representación/afiliación,
SMTP, Kroma o producción. [Entrega P2](../../implementation/p2-representation-affiliations.md).
