# Decisiones de la fase F2 (núcleo)

Documento de trabajo de la fase F2 de `docs/SPEC.md`. Recoge lo que la spec no fija y las dudas
que quedan abiertas. Cualquier valor marcado «por verificar» debe contrastarse con el manual SAT
o con el certificador antes de usarse en producción.

## Ubicación de piezas

- Catálogos en `src/Catalogs/` y el cálculo de impuestos en `src/Tax/`: sigue la estructura de la
  spec (§4), no `src/Support/` como indicaba el encargo.
- Las interfaces `Credentials`, `Provider` y `TaxpayerLookup` están en `src/Contracts/`. Las credenciales
  concretas (`InfileCredentials`, `DigifactCredentials`) están en `src/Data/`.
- `Support\Validation` acumula errores y lanza `ValidationException` con todos ellos.

## Dinero y redondeo

- Todo importe es cadena decimal con bcmath. Operaciones internas a 20 decimales.
- Redondeo medio lejos de cero (en negativos, «medio hacia arriba» en valor absoluto).
- Escala de línea 6 decimales; escala de totales 2 decimales (`Money::LINE_SCALE`, `Money::TOTAL_SCALE`). Ver
  «Redondeo por línea» más abajo: desde la revisión de diciembre de 2026 la escala de línea por defecto es 2.
- Por defecto el precio unitario **incluye** IVA (`PricePolicy::VatIncluded`). Es una suposición de
  uso de punto de venta; por verificar con la aplicación anfitriona.

## Impuestos (TaxCalculator, régimen general)

- Un `Tax` es afecto con tasa porcentual (`rate`) o con monto por unidad (`perUnitAmount`), o exento
  (unidad 2, sin tasa ni monto). Un `Item` admite como máximo **un** impuesto porcentual; es una
  limitación de esta versión.
- IVA incluido: primero se restan los impuestos por unidad; la base es `neto / (1 + tasa)` a 6
  decimales y el impuesto porcentual es el remanente, para que base + impuestos cuadre con el neto.
- IVA excluido: base = neto; impuesto = base x tasa a 6 decimales; total de línea = base + impuestos.
- Descuento antes de impuestos en ambas políticas. Descuento mayor que el bruto: error de validación.
- En el documento, totales por impuesto agrupados por `NombreCorto`, redondeados a 2.
- Calculadoras especiales (exportación, donación, especial) quedan fuera de F2.

## Redondeo por línea (modo por defecto)

- **Decisión (orquestador, 2026-12-17):** `Rounding::PerLine` es el modo por defecto, configurable con
  `fel-gt.rounding` (`per_line` | `per_document`, variable `FEL_GT_ROUNDING`) o pasando el enum a `TaxCalculator`.
- **Razón:** R 2.7.6 #2 y 2.7.9 #1 (`docs/HALLAZGOS-REGLAS-FEL.md` punto 8) prescriben
  `MontoGravable = round(base neta / 1.12, 2)` y `MontoImpuesto = round(MontoGravable x 12 %, 2)` por línea, y el
  emisor actual de TechPOS, que certifica en producción, redondea por línea. Con redondeo al final, varias líneas
  pequeñas dan un IVA distinto del que suma la SAT (10 líneas de 1.00: 1.07 frente a 1.10 por línea).
- **Cálculo `per_line`:** bruto, descuento y neto a 2 decimales; con IVA incluido base = `round(neto / 1.12, 2)` e
  impuesto = `round(base x tasa, 2)` (ya no es el remanente: base + impuesto puede diferir 1 centavo del neto, dentro de
  la tolerancia de R 4.3.6); con IVA excluido impuesto = `round(base x tasa, 2)`. Impuestos por unidad a 2 decimales. Los
  totales por impuesto y el `GranTotal` suman valores de línea ya redondeados.
- **Ejemplos verificados en pruebas:** dos líneas de 1.00 con IVA incluido → IVA 0.11 + 0.11 = 0.22; una línea de
  122.00 → base 108.93, IVA 13.07.
- **`per_document`:** el comportamiento anterior (líneas a 6 decimales, impuesto como remanente, totales a 2), conservado
  como modo alterno; sus pruebas se mantienen en `TaxCalculatorTest` (que ahora fija ese modo en `setUp`).
- Ítems exentos (unidad 2, IVA 0) y precios sin IVA incluido (`PricePolicy::VatExcluded`) funcionan en ambos modos y
  están cubiertos por pruebas del calculador, del XML de Infile y del XSD; el driver Digifact valida precios sin IVA
  contra `NUCSchema.json` pero no admite exentos (`docs/DECISIONES-F4.md`).

## Enums y valores provisionales

- `DocumentType` incluye `FEXP` porque la spec lo lista; el catálogo de ejemplos no tiene un tipo FEXP
  (la exportación va como complemento sobre FACT/FCAM). Por verificar.
- `IdentificationType`: `PASAPORTE` y `EXT` son valores provisionales de `IDReceptor`. Por verificar.
- `ItemType` (`B`/`S`) es provisional. `TaxType` usa los `NombreCorto` observados en el catálogo;
  «TURISMO PASAJES» viene de la spec y no aparece en los ejemplos.
- No hay catálogo de unidades de medida: `Item::unit` es texto libre no vacío (no hay valores verificados).

## NIT y CUI

- NIT: cuerpo de 1 a 9 dígitos y dígito verificador por módulo 11 (pesos 2, 3, 4… desde la derecha;
  residuo 10 se escribe `K`). Se acepta con o sin guion y en minúsculas. Por verificar el rango de longitud.
- **Aviso sobre el NIT de prueba del encargo:** `1234567-8` no cumple este dígito verificador (el
  correcto es `1234567-9`). Los tests usan `1234567-9`.
- CUI: 13 dígitos; verificador (posición 9) = suma de los 8 primeros dígitos por 2..9 mod 11, con residuo
  10 inválido; departamento 01–22; municipio distinto de 00. No valida el catálogo de municipios. Por verificar.
- `CF` es un identificador válido solo para `IdentificationType::ConsumerFinal`.

## Documento, referencias y frases

- Un `Document` exige al menos un ítem para todos los tipos. El catálogo muestra NABN, RECI y RDON sin
  ítems en los ejemplos; esa excepción queda para F3 (por verificar). Resuelta en F3: se retiró; todos los tipos
  exigen al menos un ítem (XSD SAT y NUCSchema de Digifact).
- NCRE y NDEB exigen `ReferenceNote` (UUID, serie, número, fecha y motivo).
- La fecha se guarda en `America/Guatemala`.
- Las frases figuran en `Issuer::phrases` y en `Document::phrases`, como indica la spec. Solo `Document`
  es lo que se emite; si el driver necesita las del emisor, se decidirá en F3.
- `Catalogs\Phrases` solo conoce descripciones de algunas combinaciones observadas. Cualquier par
  numérico positivo se acepta; las descripciones marcadas «por confirmar» no son verificadas.

## Clave de idempotencia

- `IdempotencyKey`: 1 a 64 caracteres alfanuméricos, guion o guion bajo. Formato provisional.

## Credenciales y redacción

- `InfileCredentials` y `DigifactCredentials` ocultan secretos en `__debugInfo` y en `__serialize`.
  No se define `__unserialize`: la forma serializada no contiene secretos, pero no se pretende reconstruir la credencial.
- `Redactor` enmascara claves sensibles (nit, cui, correo, usuario, contraseña, llaves, tokens) en
  arrays y patrones `Bearer`/`password=` en texto.

## Manager, configuración y pruebas

- `FelGtManager` no registra drivers. `driver()` lanza `ConfigurationException` hasta F3/F4.
- Configuración: sin secretos. Las URLs de Infile eran placeholders `.invalid` en F2; hoy son las del manual de consumo (`DECISIONES-F3.md`).
- `FakeProvider` usa `PHPUnit\Framework\Assert`: requiere PHPUnit en el proyecto que lo use (está en require-dev).
- `ext-bcmath` añadido a `composer.json`: es obligatorio para el cálculo. Es un cambio de dependencias del paquete nuevo.
- Ejecución: `composer install` OK; `vendor/bin/phpunit` con 55 tests y 197 aserciones en verde. Se ejecutó
  con `error_reporting` sin E_DEPRECATED para silenciar avisos de dependencias de Symfony en PHP 8.4.

## Fuera de F2 (no implementado)

- Drivers Infile y Digifact, XML/JSON, HTTP, `TaxpayerLookup` concreto, `CatalogRepository`,
  calculadoras especiales, unidades de medida y validación de XSD.

## NIT de demostración de Infile

- `Nit::DEMO_NITS` acepta `1000000000K` (NIT del emisor de demostración de Infile) solo en `Nit::isValid`, para poder usar su ambiente de pruebas. No es un NIT real y no cambia `checkDigit`; un NIT real inválido se sigue rechazando.
