# Changelog

Formato basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/). El versionado sigue
[SemVer](https://semver.org/lang/es/) con la salvedad de la serie 0.x: la API puede cambiar entre versiones menores.

## [0.1.0] - Sin publicar

Primera versión preparada para publicación. Todavía no está en Packagist ni en un repositorio público.

### Añadido

- Núcleo común: DTO inmutables, enums, catálogos, impuestos con `bcmath`, validadores de NIT y CUI, excepciones
  tipadas, `Redactor`, `FelGtManager`, `FelGtServiceProvider`, fachada `FelGt` y `FakeProvider` para pruebas.
- Driver Infile: XML SAT 0.2.0, flujos unificado y separado, anulación por XML, mapeo de errores.
- Driver Digifact: JSON NUC, login con caché de token por emisor, certificación, anulación, consulta y nota de crédito total.
- Modo de emisor `single` (opcional): un solo emisor leído de variables `FEL_GT_SINGLE_*`, con
  `ConfigIssuerResolver`. Por defecto el paquete sigue en modo `multi`, sin emisor global.
- Pruebas unitarias y de feature con `Http::fake()`, sin red.
- Pruebas de integración opcionales (`tests/Integration`) que se omiten sin variables `FEL_GT_INTEGRATION_*`.
- Documentación: README con estado de validación, SPEC de diseño, decisiones por fase y guía de uso como servicio
  independiente (`docs/SERVICIO-API.md`).
- Archivos de publicación: `CONTRIBUTING.md`, `SECURITY.md`, `CODE_OF_CONDUCT.md`, flujo de CI con matriz
  PHP 8.2/8.3/8.4 y Laravel 11/12, y plantillas de issues y de pull request.

### Cambiado

- Todos los tipos de documento exigen al menos un ítem (XSD SAT y `NUCSchema.json` de Digifact). Se retiran
  `DocumentType::allowsWithoutItems()` y el parámetro `Document::$grandTotal`: NABN, RECI y RDON sin ítems dejan
  de emitirse. Su total sale siempre de los ítems; los ítems pueden seguir sin impuesto (`withoutTax`).
- Infile: `dte:TotalImpuestos` ya no se escribe vacío cuando el documento no tiene impuestos (el XSD exige al menos un `TotalImpuesto` si el elemento existe). Afecta a NABN, RECI, RDON, FPEQ y FCAP sin IVA.

### Limitaciones conocidas

- No certificado ni validado contra Infile ni contra Digifact por sus autores originales.
- Rutas de Infile para firma, certificación y proceso unificado por confirmar.
- Anulación de Digifact (`CancelFelGT`) no verificada en el ambiente de pruebas.
- Sin contingencia, sin XSD oficial y sin consulta de NIT o CUI en el certificador.

## Pendiente antes de publicar

Datos que deben confirmarse antes de crear el repositorio público o publicar en Packagist. No están en
`composer.json` porque todavía no son definitivos:

- URL del repositorio: `https://github.com/techpos/fel-gt` (**por confirmar**).
- Página de soporte y de inicio del paquete (**por confirmar**): se añadirán a `composer.json` cuando exista la URL.
- Nombre final del paquete y del namespace (`techpos/fel-gt`, `TechPos\FelGt`) (**por confirmar**).
- Registro en Packagist (**pendiente**).
- Revisión de `NOTICE` y de las atribuciones antes de la 1.0 (**pendiente**).
