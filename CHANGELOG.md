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
  PHP 8.2/8.3/8.4 y Laravel 11/12/13, y plantillas de issues y de pull request.

### Cambiado

- **Laravel 13:** `illuminate/support`, `illuminate/http` y `orchestra/testbench` (^9|^10|^11) admiten Laravel 11, 12 y 13.
  La suite pasa en Laravel 11.57, 12.77 y 13.48; la matriz de CI cubre las tres.
- **Redondeo por línea por defecto** (`fel-gt.rounding` / `FEL_GT_ROUNDING`, `Rounding::PerLine`): cada línea a 2
  decimales, `MontoGravable = round((P-D)/1.12, 2)`, `MontoImpuesto = round(MontoGravable x 0.12, 2)`, totales como
  suma de líneas redondeadas. Sustituye el cálculo a 6 decimales con redondeo al final, que queda como
  `Rounding::PerDocument`. Los importes de línea salen con 2 decimales en lugar de 6. Aplica a ambos drivers.
- `TaxCalculator` recibe el modo de redondeo; `InfileProvider::fromConfig()` y `DigifactProvider::fromConfig()` aceptan
  `?Rounding`.
- Todos los tipos de documento exigen al menos un ítem (XSD SAT y `NUCSchema.json` de Digifact). Se retiran
  `DocumentType::allowsWithoutItems()` y el parámetro `Document::$grandTotal`: NABN, RECI y RDON sin ítems dejan
  de emitirse. Su total sale siempre de los ítems; los ítems pueden seguir sin impuesto (`withoutTax`).
- Infile: `dte:TotalImpuestos` ya no se escribe vacío cuando el documento no tiene impuestos (el XSD exige al menos un `TotalImpuesto` si el elemento existe). Afecta a NABN, RECI, RDON, FPEQ y FCAP sin IVA.

- `InfileCredentials::$urls`: URL completa por operación (`unified`, `sign`, `certify`, `void`) con prioridad sobre
  `baseUrl` + `paths`, validada con `Endpoint` (hosts distintos para firmar, certificar y anular).
- `VoidResult::$voidUuid`: UUID/autorización de la anulación devuelto por el certificador (Infile `uuid`, Digifact
  `Autorizacion`); `null` si la respuesta no lo trae.
- `VoidRequest::$identifier` y `effectiveIdentifier()`: identificador de idempotencia de la anulación del consumidor
  (por defecto `ANUL-{uuid}`; lo usa Infile).
- `IssueResult::$certifiedXml` en Infile: obligatorio en una respuesta exitosa; sin él se lanza la nueva
  `InvalidResponseException`. `FakeProvider` devuelve un XML certificado ficticio y un `voidUuid` ficticio.
- Pruebas de XSD para precios sin IVA incluido, ítem exento (Infile) y redondeo por línea con varias líneas.

- Infile: hosts y rutas tomados del manual de consumo de Infile. Certificación y anulación en
  `https://certificador.feel.com.gt` (`/fel/certificacion/v2/dte/`, `/fel/anulacion/v2/dte/`, mismas URL para pruebas
  y producción) y firma en `https://signer-emisores.feel.com.gt/sign_solicitud_firmas/firma_xml`, con la nueva clave
  `drivers.infile.sign_urls`. El flujo por defecto pasa a `separado`; el proceso unificado no figura en el manual y
  `paths.unified` queda vacío. Las pruebas de integración de Infile ya no requieren URL base ni rutas por variable.

### Limitaciones conocidas

- No certificado ni validado contra Infile ni contra Digifact por sus autores originales.
- Infile: proceso unificado sin ruta documentada; la certificación `v2` por confirmar con el ambiente de pruebas.
- Anulación de Digifact (`CancelFelGT`) no verificada en el ambiente de pruebas.
- Digifact no soporta ítems con IVA exento (unidad gravable 2): lanza `UnsupportedOperationException`
  (representación en NUC por confirmar, `docs/DECISIONES-F4.md` punto 8).
- Sin contingencia, sin XSD oficial y sin consulta de NIT o CUI en el certificador.

## Pendiente antes de publicar

Datos que deben confirmarse antes de crear el repositorio público o publicar en Packagist. No están en
`composer.json` porque todavía no son definitivos:

- URL del repositorio: `https://github.com/techpos/fel-gt` (**por confirmar**).
- Página de soporte y de inicio del paquete (**por confirmar**): se añadirán a `composer.json` cuando exista la URL.
- Nombre final del paquete y del namespace (`techpos/fel-gt`, `TechPos\FelGt`) (**por confirmar**).
- Registro en Packagist (**pendiente**).
- Revisión de `NOTICE` y de las atribuciones antes de la 1.0 (**pendiente**).
