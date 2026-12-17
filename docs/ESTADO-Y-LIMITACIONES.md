# Estado y limitaciones conocidas

Complemento técnico del [README](../README.md). Versión 0.x: la API puede cambiar entre versiones menores
(ver el [CHANGELOG](../CHANGELOG.md)).

## Qué está validado y qué no

- Las pruebas unitarias y de feature usan datos ficticios y `Http::fake()`; no se ejecutan contra red.
- El XML de Infile se valida contra el XSD `GT_Documento 0.2.0` (suite `Schema`), con las exclusiones que se
  detallan en [DECISIONES-F3.md](DECISIONES-F3.md): patrones de NIT del XSD copiado, firma `ds:Signature` (la añade
  Infile) y complementos (sus XSD no están en el repositorio).
- El JSON de Digifact se valida contra `NUCSchema.json` (suite `Schema`, requiere `FEL_GT_NUC_SCHEMA_JSON`).
- Las pruebas de integración (`tests/Integration`) son opcionales y solo corren con credenciales propias del
  ambiente de pruebas del certificador. El paquete no se ha ejecutado contra los ambientes reales de Infile ni de
  Digifact por sus autores originales.
- Los catálogos (frases, regímenes, impuestos) deben verificarse con la documentación vigente de la SAT.

## Infile

- Las rutas de firma, certificación y anulación y sus cuerpos salen del manual de consumo de Infile (2021). Ese
  manual indica que las URL de pruebas y de producción son las mismas y que el ambiente lo decide el estado del
  emisor en Infile; confirme con su asesor si las de pruebas cambiaron. Detalle y dudas en
  [DECISIONES-F3.md](DECISIONES-F3.md).
- El proceso unificado (firma y certificación en un solo POST) no figura en ese manual. Por eso el flujo por
  defecto es `separado` y `paths.unified` viene vacío; el flujo `unificado` exige que usted indique la ruta.
- No hay consulta de DTE por UUID: `find()` lanza `UnsupportedOperationException`. `checkCredentials()` solo valida
  la forma de las credenciales y la URL; no contacta al certificador.
- Los namespaces de los complementos (`Exportacion`, `Cambiaria`, `Especial`, `ReferenciasNota`) y de
  `GTAnulacionDocumento` están por verificar con los XSD oficiales.
- RDON no lleva `TipoPersoneria`: la regla lo exige y el DTO no tiene ese dato.

## Digifact

- URLs y rutas vienen de la documentación oficial (`config/fel-gt.php`).
- La anulación (`CancelFelGT`) no está verificada: en las pruebas de referencia devolvió el código 9019 con las
  formas probadas. El estado `Voided` no se lee de `GetDocument`.
- En producción la certificación exige firma electrónica del emisor, que el driver todavía no realiza
  ([DECISIONES-F4.md](DECISIONES-F4.md)).
- No soporta ítems con IVA exento (unidad gravable 2): lanza `UnsupportedOperationException`.
- No soporta FCAP, RDON ni exportación.

## Comunes

- **Contingencia no implementada:** no hay flujo de contingencia ni de `NumeroAcceso`.
- **Consulta de NIT y CUI:** no implementada en ningún driver; solo se valida el formato.
- **Frases:** se validan las requeridas, las restricciones explícitas y la 4/1 de exportación. Las opcionales no se
  rechazan; si el certificador las rechaza, habrá que cambiarlo.
- **Notas de crédito y débito:** el DTO no lleva el tipo del documento de origen, así que no se valida
  localmente que sea FACT o FCAM ni el plazo.

## Redondeo

Por defecto (`FEL_GT_ROUNDING=per_line`) cada línea se redondea a 2 decimales
(`MontoGravable = round((P-D)/1.12, 2)`, `MontoImpuesto = round(MontoGravable x 0.12, 2)`) y los totales suman las
líneas ya redondeadas: dos líneas de 1.00 con IVA incluido dan IVA 0.22 y una línea de 122.00 da 13.07. Con
`per_document` las líneas conservan 6 decimales y solo los totales se redondean. Las diferencias entre ambos modos
son de centavos; verifique con su contador cuál corresponde. Ver [DECISIONES-F2.md](DECISIONES-F2.md).

## Otros detalles

- Si una respuesta exitosa de Infile no trae `xml_certificado`, el driver lanza `InvalidResponseException`: el
  documento pudo quedar certificado, consúltelo antes de reintentar. Digifact siempre entrega el XML al certificar.
- Los precios sin IVA incluido (`PricePolicy::VatExcluded`) se admiten en ambos drivers; los ítems exentos, solo en Infile.
- Las herramientas de terceros (FEL Studio, FelFake de `rodmarzavala/infile-php`) no se incluyen como dependencia;
  se revisaron como referencia en [DECISIONES-F3.md](DECISIONES-F3.md).

## Antes de publicar el repositorio

Pendiente de confirmar: URL del repositorio, página de soporte y de inicio en `composer.json`, nombre final del
paquete y del namespace, registro en Packagist y revisión de `NOTICE`.
