# Changelog

Formato basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/). El versionado sigue
[SemVer](https://semver.org/lang/es/) con la salvedad de la serie 0.x: la API puede cambiar entre versiones menores.

## [Sin publicar]

### Cambiado

- La instalación se documenta desde Packagist: `composer require technovation/fel-gt-php`.

## [0.2.0] - 2026-12-17

### Cambiado

- **Incompatible:** el paquete pasa a llamarse `technovation/fel-gt-php` y el namespace de `TechPos\FelGt` a
  `Technovation\FelGt`. Quien use 0.1.0 debe reemplazar el paquete y actualizar los `use` y la fachada.

## [0.1.0] - 2026-12-17

Primera versión pública de la librería PHP multicertificador para FEL Guatemala.

### Añadido

- **Núcleo común:** DTO inmutables, enums, catálogos, impuestos con `bcmath`, validadores de NIT y CUI, excepciones
  tipadas, `Redactor`, `FelGtManager`, `FelGtServiceProvider`, fachada `FelGt` y `FakeProvider` para pruebas.
- **Driver Infile:** XML SAT 0.2.0 con flujo separado (firma y certificación) y flujo unificado opcional,
  anulación por XML y mapeo de errores. Las URL por operación (`unified`, `sign`, `certify`, `void`) pueden
  indicarse por llamada en `InfileCredentials::$urls`. Los hosts y rutas por defecto siguen el manual de consumo de
  Infile y se configuran en `drivers.infile` (`urls`, `sign_urls`, `paths`).
- **Driver Digifact:** JSON NUC, inicio de sesión con token en caché por emisor, certificación, anulación, consulta
  por UUID y nota de crédito total.
- **Modo multiemisor (por defecto):** credenciales, URL base y rutas por llamada, con un resolver registrado por la
  aplicación (`FelGt::resolveIssuerUsing()`).
- **Modo de emisor único (opcional):** un solo emisor leído de variables `FEL_GT_SINGLE_*` mediante
  `ConfigIssuerResolver`.
- **Redondeo configurable** (`fel-gt.rounding` / `FEL_GT_ROUNDING`): `per_line` (por defecto) redondea cada línea a
  2 decimales y suma las líneas redondeadas; `per_document` conserva 6 decimales por línea y redondea los totales.
  Aplica a ambos drivers.
- **Resultados:** `IssueResult::$certifiedXml` (obligatorio en una respuesta exitosa; sin él se lanza
  `InvalidResponseException`) y `VoidResult::$voidUuid` (autorización de la anulación, si el certificador la
  entrega). `VoidRequest::$identifier` fija el identificador de idempotencia de la anulación (por defecto
  `ANUL-{uuid}`).
- **Reglas de documento:** todos los tipos exigen al menos un ítem, y los ítems pueden ir sin impuesto. Infile no
  escribe `dte:TotalImpuestos` cuando el documento no tiene impuestos.
- **Pruebas:** unitarias y de feature con `Http::fake()` y sin red; validación del XML de Infile contra los XSD de
  SAT y W3C, y del JSON de Digifact contra el esquema NUC oficial; pruebas de integración opcionales
  (`tests/Integration`) que se omiten sin variables `FEL_GT_INTEGRATION_*`.
- **Publicación:** README, `CONTRIBUTING.md`, `SECURITY.md`, `CODE_OF_CONDUCT.md`, `NOTICE`, flujo de CI con matriz
  PHP 8.2/8.3/8.4 y Laravel 11/12/13 (la suite pasa en Laravel 11, 12 y 13), y plantillas de issues y de pull request.

### Limitaciones conocidas

Consulta el [estado de las integraciones y las limitaciones por certificador](docs/ESTADO-Y-LIMITACIONES.md).

[Sin publicar]: https://github.com/seijas1235/fel-gt-php/compare/v0.2.0...HEAD
[0.2.0]: https://github.com/seijas1235/fel-gt-php/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/seijas1235/fel-gt-php/tree/v0.1.0
