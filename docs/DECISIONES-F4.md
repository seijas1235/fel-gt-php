# Decisiones de la fase F4 (driver Digifact)

Documento de trabajo de la fase F4 de `docs/SPEC.md`. Recoge lo que la spec, los hallazgos y los repos
de referencia no fijan. Las marcadas «SAT/Digifact» solo se resuelven con la documentación oficial o
el ambiente de pruebas de Digifact. Ningún endpoint ni campo se inventó: cada uno sale de
`aalonzolu-digifact` (AL, `php/src/DigifactClient.php` y `DteBuilder.php`) o de `waguilar33-kakaw`
(WK, `docs/digifact.md`, que indica qué verificó en pruebas el 2026-10-12).

## Alcance del driver

Tipos con soporte en `DigifactProvider::supports()`: **FACT, FCAM, FESP, NCRE, NDEB, FPEQ, NABN y RECI**.
Con IVA afecto (unidad gravable 1), salvo FPEQ, NABN y RECI, que van sin impuesto en la línea
(`Item::$withoutTax`, solo admitido en esos tipos).

| Tipo | Estado | Motivo |
|---|---|---|
| FACT | Soportado | JSON NUC; WK lo verificó en pruebas. |
| FCAM | Soportado | Abonos del complemento `Cambiaria` → `AditionalData` `FCAMB` (AL). |
| FESP | Soportado | Retenciones del complemento `Especial` → `FESP` (AL). Sin frases (ver abajo). |
| NCRE / NDEB | Soportado | Complemento `COMPLEMENTO` con datos del origen (AL). |
| NCRE total | Operación propia (`DigifactProvider::creditNoteTotal`) | `cert/ncredtotal`; WK lo verificó. Fuera del contrato `Provider`. |
| FPEQ | **Soportado** | Régimen simplificado sin IVA: el ítem va con `withoutTax` (sin bloque de impuestos) y exige frase 3/1. |
| FCAP | **No cubierto** | Digifact no lo soporta (AL §7.1: sin rama en el switch). |
| NABN | **Soportado** | Sin IVA. Exige al menos un ítem (sin impuesto, `withoutTax`); `GrandTotal` sale de los ítems. Validado contra `NUCSchema.json`; sin ejemplo NUC que lo confirme (duda 5). |
| RECI | **Soportado** | Sin IVA. Frase 4/x obligatoria (`PhraseRules`). Exige al menos un ítem sin impuesto. Validado contra `NUCSchema.json`; sin ejemplo NUC que lo confirme (duda 5). |
| RDON | **No cubierto** | Exige `TipoPersoneria` (R 2.5.9 #1) y el DTO no tiene ese dato. Decisión del orquestador. |
| FEXP | No aplica | No es tipo de DTE; la exportación es FACT/FCAM con complemento (R p.81). |

Complementos y elementos no soportados (`UnsupportedOperationException`, antes de cualquier HTTP):
complemento `Exportacion`, adenda libre (`addenda`), impuestos distintos del IVA (IDP, timbre, turismo,
bebidas…), IVA exento (unidad gravable 2), frases con atributos (resolución 1/3), tipos de
identificación distintos de NIT, CUI y CF.

## Autenticación (por emisor)

- Login: `POST login/get_token` con cuerpo `Username = GT.<NIT 12 dígitos>.<usuario>` y `Password`
  (AL y WK coinciden).
- Respuesta: `Token` y `expira_en` (`n/j/Y g:i:s A`, hora de Guatemala; WK). Sin `expira_en` el token se
  supone válido 1 hora. Se guarda hasta 5 minutos antes del vencimiento.
- Login rechazado: WK observó HTTP 200 sin token y con `response` («Credenciales incorrectas»); el
  driver lanza `AuthenticationException` con ese texto. HTTP 401 también.
- Cabecera `Authorization` con el token **crudo, sin «Bearer»** (AL y WK).
- Caché: clave `fel-gt:digifact:token:<sha256(ambiente|URL base|NIT|usuario)>`. La URL base forma parte de la
  clave: un token de pruebas nunca se usa contra producción ni contra una URL por llamada distinta. Nunca hay token global. Con
  `fel-gt.token_cache_store` se usa el `Cache` de Laravel; sin él, memoria del proceso (`TokenStore`).
- Un 401 en una llamada autenticada renueva el token **una vez** y repite la llamada; si vuelve a
  fallar, `AuthenticationException`.
- `checkCredentials()` hace login (con caché) y devuelve `true`. Sí contacta al certificador, a
  diferencia de Infile.

## Operaciones y rutas

| Operación | Ruta | Estado en la fuente |
|---|---|---|
| Login | `POST /login/get_token`, JSON `{Username, Password}` | Documentación oficial. Verificada en pruebas (WK). |
| Certificar | `POST /v2/transform/nuc_json` (JSON NUC; el XML va a `v2/transform/nuc`), query `TAXID` (12 dígitos), `FORMAT=XML`, `USERNAME` (usuario plano) | Documentación oficial. Verificada en pruebas (WK). Con `Content-Type` incorrecto el servicio responde 415. El driver envía `application/json`. |
| Anular | `POST /CancelFelGT` | Documentación oficial. **No verificada**: WK recibió código 9019 en pruebas con todas las formas probadas. |
| Consultar | `GET /GetDocument` con `AUTHNUMBER`, `TAXID`, `FORMAT=XML` y usuario completo | Documentación oficial. Verificada en pruebas (WK). Ver hallazgo 12 sobre el nombre del parámetro. |
| NCRE total | `POST /cert/ncredtotal` | Verificada en pruebas (WK). |
| Estado compartido | `GET Shared` con `DATA1=SHARED_GETDTEINFO` | **No implementada** en F4 (ver «Pendientes fuera de F4»). |

### URLs base (documentación oficial de Digifact)

- Pruebas: `https://testnucgt.digifact.com/api/`
- Producción: `https://nucgt.digifact.com/gt.com.apinuc/api/`

Estas URLs y las rutas están en `config/fel-gt.php` (`drivers.digifact`) como **valores por defecto**. No son
secretos y no dependen de `.env`. Cada llamada puede sustituirlas con `DigifactCredentials::$baseUrl` y
`DigifactCredentials::$paths` (claves: `login`, `certify`, `void`, `document`, `credit_note_total`).

Usuario de login: `GT.<NIT con 12 dígitos y ceros a la izquierda>.<usuario>`.

Infile usa las rutas documentadas en su manual de consumo (`docs/DECISIONES-F3.md`).

### Configuración por llamada (URL base y rutas)

- `InfileCredentials` y `DigifactCredentials` aceptan, al final y de forma opcional, `?string $baseUrl = null` y
  `array $paths = []`. Sin ellos se usa `config/fel-gt.php`, así que las llamadas antiguas siguen funcionando.
- Validación en el constructor (`Support\Endpoint`), antes de cualquier HTTP:
  - Solo `https`. `http` se admite únicamente en ambiente `pruebas` y hacia `localhost` o dominios `.invalid`.
  - Sin credenciales embebidas (`usuario:clave@`), sin consulta (`?`) ni fragmento (`#`).
  - Las claves de `paths` deben ser operaciones conocidas. Cada ruta es relativa, empieza por `/` y no contiene `..`.
- Redactor: el `var_dump` y la serialización muestran `baseUrl` (no lleva secretos, por la validación anterior).
  Los logs siguen siendo solo metadatos.

## Respuestas y errores

- Éxito de certificación: `code = 1`, `authNumber` (UUID), `batch` (serie), `serial` (número),
  `enrolledTimeStamp` y `responseData1` (XML en base64). Sin `authNumber` o sin `responseData1` se trata
  como rechazo (WK).
- Rechazo: cualquier `code` distinto de 1 → `RejectedByCertifierException` con `description`, pasado
  por `Redactor`. WK señala que el certificador usa `code`, no HTTP, para los rechazos.
- Referencia duplicada: `code 9022`, `codeError` con `BUS-003` o mensaje «ENVIADA A CERTIFICAR» (AL)
  → `DuplicateReferenceException`: la referencia ya fue enviada. El driver no la reintenta. Consultar
  el documento por referencia (`SHARED_GETDTEINFO_BY_INTERNALID`, AL) queda **fuera de F4**.
- Anulación: éxito `Codigo = 1` (WK).
- Consulta: `RESPONSE[0].ResponseData1` (base64). Si falta, `DocumentStatus` con `NotFound`. El estado
  `Voided` no se puede leer de `GetDocument`; queda para una consulta de `SHARED_GETDTEINFO` (WK lo
  muestra con `ESTATUS`, pero sin verificar en el ambiente de pruebas de anulación).
- Claves de respuesta sin distinguir mayúsculas (WK: el portal y producción no coinciden).
- HTTP 5xx, conexión y respuesta no JSON → `ServiceUnavailableException`. 401/403 → `AuthenticationException`.
  4xx con cuerpo no JSON → `RejectedByCertifierException`.

## Reintentos e idempotencia

- Reintento solo ante error de conexión o 5xx, hasta `retries` veces, **con el mismo cuerpo**. La
  referencia interna va en la adenda con `VALIDAR_REFERENCIA_INTERNA = VALIDAR`, de modo que un segundo
  envío con la misma referencia lo rechaza el certificador (`DuplicateReferenceException`) en vez de
  duplicar el DTE. WK usa `NO_VALIDAR` con GUID nuevo; AL usa `VALIDAR` solo con opción. **Por
  confirmar en pruebas**: que `VALIDAR` con la referencia del DTE se comporte así (SAT/Digifact).
- 401 con token vencido: renovación del token, una vez, sin nuevo reintento de transporte.

## Cuerpo NUC

- Cabecera: `Version 1.00`, `CountryCode GT`, `Header` (`DocType`, `IssuedDateTime` con offset
  `-06:00`, `Currency`).
- `Seller`: `TaxID` (dígitos sin guion, sin relleno), `TaxIDAdditionalInfo` (`AfiliacionIVA`),
  `Name`, `BranchInfo` (código y nombre de establecimiento, `AddressInfo`), `Contact` si hay correo,
  `AdditionlInfo` con las frases (`TipoFrase`/`Escenario` por grupo). Nombres `AdditionlInfo`,
  `AditionalInfo` y `AditionalData` se envían **literales**, como en AL y WK.
- `Buyer`: `TaxID` (NIT en dígitos, `CF`, o CUI con `TaxIDType = CUI`), `Name`, `AddressInfo` si hay
  dirección (WK: se acepta sin ella), `Contact` si hay correo.
- `Items`: `Qty`, `Price` y `Discounts` a 6 decimales; `Taxes.Tax` con `Code 1`, `Description IVA`,
  `TaxableAmount` y `Amount` de `TaxCalculator`; `Totals.TotalItem` = total de línea.
- `Totals`: `TotalTaxes.TotalTax` (IVA) y `GrandTotal.InvoiceTotal`.
- `AdditionalDocumentInfo.AdditionalInfo`: la adenda de referencia siempre, más `COMPLEMENTO`
  (NCRE/NDEB origen, FCAM abonos `FCAMB`, FESP `FESP`).

**Decisiones propias y dudas:**
- `Type` de ítem: `Bien` / `Servicio` (AL usa `Servicio` por defecto). Por confirmar.
- `Price` se envía tal cual viene del `Item`; si Digifact espera precio con o sin IVA depende de la
  política de precio. Por confirmar.
- `AddressInfo`: `City` y `District` = municipio, `State` = departamento. Por confirmar; AL usa
  `01010` y «GUATEMALA» como valores fijos.
- Mayor precisión: `TaxCalculator` redondea líneas a 6 decimales y totales a 2. WK envía 6 decimales y
  la SAT mantiene 4 (WK). Sin cambio.
- Los NIT del emisor y del receptor se envían sin guion. WK y AL no lo dejan claro. Por confirmar.

## Anulación

- Cuerpo: `TaxId` (dígitos del emisor), `Autorizacion`, `IdReceptor`, `FechaEmisionDocumentoAnular`
  (`Y-m-d\TH:i:s`), `MotivoAnulacion`, `Username` (usuario plano). El portal documenta `Taxid` y WK
  envía `TaxId` por lo que observó en producción: se usa `TaxId`. **Por confirmar** (SAT/Digifact).
- Validación local antes de enviar: NIT del emisor válido, `IdReceptor` y fecha de emisión original
  presentes (igual que Infile).
- **Sin verificar**: la anulación falló con código 9019 en las pruebas de WK. Hasta confirmarla en el
  ambiente de pruebas, el soporte de anulación es solo de código.
- Digifact no exige firma local (la firma va en el NUC); no hay firma de anulación.

## Frases

- Todos los tipos: se validan con `PhraseRules`, que desde F4 vive en el núcleo (`src/Catalogs/PhraseRules.php`,
  matriz R p.28). FPEQ exige 3/1. **Reutilización entre
  drivers**: candidato a moverse a un espacio común del núcleo; se deja así para no ampliar el alcance.
- FESP: **no se envían frases**; si el documento las trae, `ValidationException`. AL marca el error
  «FRASES» para FESP con `TipoFrase`. Por confirmar.
- NCRE/NDEB: sin frases obligatorias en R (duda 4 de `HALLAZGOS-REGLAS-FEL.md`); se validan con la
  matriz, igual que Infile.

## Logs

- Solo metadatos: `driver`, `operation`, `http_status`, `attempts`, `duration_ms`, `document_type` y
  `authorization_uuid`. Nunca credenciales, token, NIT, correo ni XML/JSON completos (prueba
  `test_logs_contain_metadata_only_and_no_secrets`).
- Sin `logging.channel` no se registra nada (como Infile).

## Dudas que solo SAT o Digifact pueden resolver

1. Ruta, cuerpo y respuesta reales de `CancelFelGT` (WK: código 9019 con todas las formas probadas).
2. Clave del NIT en `CancelFelGT` (`Taxid` del portal o `TaxId` de producción) y si va con ceros.
3. Si `VALIDAR_REFERENCIA_INTERNA = VALIDAR` rechaza duplicados (idempotencia real) o solo es un
   flag de AL.
4. `TipoPersoneria` para RDON: de dónde sale (datos del emisor o del documento).
5. ~~Si Digifact acepta NABN y RECI sin ítems~~ Resuelta: todos los tipos exigen al menos un ítem (NUCSchema de
   Digifact). Queda abierto el JSON NUC de FPEQ (AL advierte que su ejemplo trae `DocType = FACT`).
6. Tipo de ítem (`Bien`/`Servicio`), precio con o sin IVA y formato del NIT (con o sin guion) en
   `Buyer` y `Seller`.
7. Si la consulta por autorización debe ser `GetDocument` (usuario completo, según WK) o usar
   `Username` plano (según AL).
8. Cómo se representa el IVA exento (unidad gravable 2) y el complemento Exportación en NUC.
9. Consulta de estado `Voided` (`SHARED_GETDTEINFO`, `ESTATUS`) y de documento por referencia
   (`SHARED_GETDTEINFO_BY_INTERNALID`, AL).
10. Si `frases` en FESP las rechaza el certificador.
11. Ítems sin impuesto (FPEQ, NABN, RECI): aquí `Taxes` va a `null` y `TotalTaxes` lleva IVA `0.00`. Sin ejemplo
    NUC que confirme ninguna de las dos formas. Documentos sin ítems: retirados; todos los tipos exigen ítems.

### Hallazgos de la comparación con la documentación oficial (F4, revisión de rutas)

Las URLs, rutas y tipos de esta revisión se tomaron de la indicación de la documentación oficial que aportó el
responsable del proyecto (https://documentacion.digifact.com/gt/api). No se consultó el sitio en línea en esta
revisión; cualquier discrepancia de detalle debe contrastarse con el portal antes de producción.

12. **Consulta (`GetDocument`):** la documentación lista el parámetro `USERNAME`. El driver envía `Username` con el
    usuario completo `GT.<NIT>.<usuario>` (WK). La clave en mayúsculas y el formato del valor se dejan como están
    hasta confirmarlos en pruebas. Pendiente de confirmar.
13. **Certificación en producción:** según la documentación recibida, en producción la certificación exige
    **firma electrónica del emisor**; en pruebas no. El driver no firma (la spec dice que el paquete no firma
    localmente y que ambos certificadores firman por su API). **Riesgo alto:** sin firma, una emisión en producción
    puede rechazarse. No se implementó: requiere decidir quién firma (la aplicación entregando el NUC firmado o el
    paquete con certificado) y no hay formato de firma en la fuente. Decisión del orquestador.
14. **Tipos de la documentación:** la lista oficial incluye `FACM` y no `FCAM`. El driver usa `FCAM` (abonos
    `FCAMB`, de AL). Tampoco se cambió el comportamiento: no hay evidencia del formato JSON de `FACM`. Pendiente de confirmar.
15. **`FCAP`:** la documentación lo lista como soportado por Digifact; el driver no lo soporta (AL §7.1). No se cambió
    por la misma razón: sin evidencia del JSON, no se añade.
16. **`RDON`:** la documentación lo lista; el driver no lo cubre por el dato `TipoPersoneria` (ver «Pendientes»).
17. **Anulación (`CancelFelGT`):** sigue sin verificarse en pruebas (código 9019). La documentación no se pudo contrastar
    campo por campo para `TaxId` frente a `Taxid`.
18. **Token:** la documentación pide pedir un token nuevo ante 401. Ya está implementado (`DigifactClient::call`), con una
    renovación por llamada.

## Validación contra el esquema oficial NUC (2026-12-17)

Suite `Schema` (`tests/Schema/DigifactNucSchemaTest.php`): valida el JSON que genera `DigifactJsonBuilder`
contra `NUCSchema.json` (JSON Schema draft-04, validador `justinrainbow/json-schema` como dependencia de
desarrollo). El esquema no se versiona en el repositorio: se descarga de
https://documentacion.digifact.com/gt/nuc/esquemas y se apunta con `FEL_GT_NUC_SCHEMA_JSON`. Sin la variable
la suite se omite.

Casos: FACT, FCAM, FPEQ, FESP, NCRE, NDEB, NABN y RECI (con ítems sin impuesto en FPEQ, NABN y RECI), más una
FACT con descuento y consumidor final (`CF`) y una FACT con varias líneas y CUI. Un caso negativo comprueba que el
validador rechaza un `Seller` sin `Name`. No cubre el NCRE total (`cert/ncredtotal`) ni la anulación
(`CancelFelGT`): no son JSON NUC y el esquema no los describe.

Resultado: los 11 casos pasan con el esquema oficial. No se cambió el driver ni el esquema.

Hallazgos del esquema:

1. **Obligatorios:** raíz (`Version`, `CountryCode`, `Header`, `Seller`, `Buyer`, `Items`, `Totals`),
   `Header` (`DocType`, `IssuedDateTime` date-time), `Seller` (`TaxID`, `Name`), `Seller.BranchInfo`
   (`AddressInfo`), `AddressInfo` (`Country`), `Items[]` (`Price`, `Totals`), `Totals` (`TotalItem`), `Totals`
   raíz (`GrandTotal`), `GrandTotal` (`InvoiceTotal`). El builder los envía todos.
2. **Enumeraciones:** el esquema **no define ninguna**. `DocType`, `Currency`, `TaxIDType`, `Code` y `Type` son
   `string` libres. El XSD tampoco (`DocType` es `xs:string`). Por eso el esquema no resuelve **FACM frente a
   FCAM**: el driver usa `FCAM` (`DocumentType::CambiariaInvoice`), como indica la sección de alcance. Sigue
   pendiente de confirmar con Digifact o el ambiente de pruebas. Sin cambios.
3. **Impuestos:** `Items[].Taxes`, `Totals.TotalTaxes` y `Discounts` aceptan `null`. `Tax` y `Discount` tienen
   `minItems 1` y `TotalTax` `minItems 0`. Los ítems sin impuesto (FPEQ, NABN, RECI) van con `Taxes: null`, y el
   total lleva IVA `0.00`: el esquema lo admite. Coincide con el XSD (`Taxes minOccurs=0`).
4. **Ítems:** `Items` tiene `minItems 1` y `maxItems 2000`. **Defecto real sin resolver:** NABN y RECI sin
   ítems (`Items: []`) incumplen el esquema (verificado: `/Items | There must be a minimum of 1 items`). El
   driver los admite en `Document` y en `certify()`. Corregirlo exige una decisión de producto (qué enviar
   cuando no hay ítems), no un ajuste de formato. Queda como duda 5 y como pendiente.
5. **Longitudes:** los `maxItems` que importan (`AdditionlInfo` 50, `AdditionalInfo` del documento 25,
   `Discount` 5, `Tax` 15, `Charge` 10) no se alcanzan con el builder actual. `Items` (2000) tampoco, aunque
   no se valida el máximo de líneas en el dominio.
6. **Importes y fechas:** `Money` del XSD es `\d*\.\d{2,6}` con mínimo 0; `Qty` tiene mínimo exclusivo 0. El
   JSON solo exige `number|string` y mínimo 0 en los montos. Los importes que genera el builder cumplen el XSD
   (2 decimales en totales y 6 en líneas, `Money::round`). `IssuedDateTime` lleva offset (`-06:00`) y pasa
   `format: date-time`.
7. **Otros:** `CountryCode` lleva `"maximum": 1`, que no aplica a cadenas. Los nombres `AdditionlInfo`,
   `AditionalInfo` y `AditionalData` figuran en el esquema tal cual, así que el envío literal es correcto.

Defectos corregidos en el driver: ninguno (el esquema no mostró campos faltantes, tipos ni enumeraciones
incorrectos en los casos cubiertos).

## Revisión de diciembre de 2026 (primer consumidor: TechPOS)

- **UUID de anulación:** `VoidResult::$voidUuid` toma `Autorizacion` de la respuesta de `CancelFelGT` (null si falta).
  `VoidRequest::$identifier` no se usa en Digifact (su anulación no lleva identificador de idempotencia).
- **XML certificado:** Digifact responde con `responseData1` (base64) al certificar con `FORMAT=XML`; el driver lo
  decodifica en `IssueResult::$certifiedXml`. Sin XML la respuesta es un rechazo. No hay diferencia con Infile para el
  consumidor salvo el tipo de excepción (aquí `RejectedByCertifierException`).
- **Redondeo:** ver `docs/DECISIONES-F2.md`. El modo por línea cambia `TaxableAmount`, `Amount` y `TotalItem` a 2
  decimales; `Qty` y `Price` siguen a 6 y `Discounts` usa el descuento de línea redondeado. Validado contra `NUCSchema.json`.
- **Precios sin IVA incluido** (`PricePolicy::VatExcluded`): cubiertos por prueba contra `NUCSchema.json`. **Ítems con IVA
  exento: siguen sin soporte** (`UnsupportedOperationException`): falta confirmar su representación en NUC (duda 8).

## Pendientes fuera de F4

- Parte A de F3 (ítems sin impuesto): resuelta con `Item::$withoutTax` y `DocumentType::allowsItemsWithoutTax()`.
  La prueba `DtoValidationTest::test_item_rejects_invalid_quantities_prices_and_taxes` no cambió.
- FCAP en Digifact: sigue sin rama en el switch de AL (§7.1); no se soporta.
- RDON (pendiente, decisión del orquestador): exige `TipoPersoneria` (R 2.5.9 #1) y el DTO no tiene ese dato.
  Para habilitarlo hace falta añadir el dato a `Document`; hasta entonces `supports()` lo rechaza.
- Consulta de NIT y CUI (`lookupTaxId`, `lookupCui`): no implementada; `TaxpayerLookup` es opcional
  por driver según la spec.
