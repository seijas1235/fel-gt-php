# Decisiones de la fase F3 (driver Infile)

Documento de trabajo de la fase F3 de `docs/SPEC.md`. Recoge lo que la spec y los hallazgos no fijan,
los cambios mínimos hechos en F2 y las dudas abiertas. Las marcadas «SAT/Infile» solo se resuelven
con el manual vigente, los XSD o el ambiente de pruebas del certificador.

## Actualización: todos los tipos exigen al menos un ítem

Decisión del usuario: el XSD de la SAT y `NUCSchema.json` de Digifact exigen al menos un ítem. Por eso se
retiró la excepción de documentos sin ítems (ver los puntos «Cambios mínimos en F2» y «Dudas abiertas» 7).
`DocumentType::allowsWithoutItems()` y el parámetro `Document::$grandTotal` se eliminan; `Document` rechaza
`items = []` en cualquier tipo, y el total se calcula siempre desde los ítems. Los ítems de NABN, RECI y RDON
siguen pudiendo ser sin impuesto (`withoutTax`).

## Cambios mínimos en F2 (anotados)

- `Enums\DocumentType::allowsWithoutItems()` y `Data\Document::$grandTotal`: **retirados** (ver la actualización
  de arriba). Eran la excepción de NABN, RECI y RDON sin ítems, que el XSD no admite.
- `Data\VoidRequest`: nuevos parámetros finales opcionales `issuerTaxId`, `receiverId`, `originIssuedAt`.
  La anulación de Infile exige NITEmisor, IDReceptor y FechaEmisionDocumentoAnular, que `VoidRequest` no
  llevaba. El driver valida su presencia antes de enviar nada.
- `Item` **no** cambia: sigue exigiendo al menos un impuesto. Lo prueba `DtoValidationTest`
  (`test_item_rejects_invalid_quantities_prices_and_taxes`) y no se debilita. Ver «No cubierto».

## Tipos cubiertos

FACT, FCAM, FESP, NCRE, NDEB, NABN, RECI, RDON (`InfileProvider::supports()`).

Actualizado en F4 (orquestador, opción b): FPEQ y FCAP también están soportados. `Item` admite
`withoutTax = true` (sin impuesto, `taxes = []`) solo en los tipos de `DocumentType::allowsItemsWithoutTax()`;
la prueba `test_item_rejects_invalid_quantities_prices_and_taxes` no cambió. FCAP exige el complemento
`Cambiaria` (catálogo: ejemplo con `ComplementoCambiaria`) y FPEQ/FCAP exigen la frase 3/1. `PhraseRules` se
movió a `src/Catalogs/`. El punto «FPEQ y FCAP» de «No cubierto» queda superado.

## No cubierto (con motivo)

- **FPEQ y FCAP**: el régimen simplificado no lleva IVA (hallazgos 2.4.6 y 8.1 #6), pero `Item` exige un
  impuesto. Emitirlos exige decidir si `Item` admite cero impuestos (cambia una prueba existente) o si se
  usa un impuesto exento, que la duda 5 de los hallazgos deja sin resolver. Decisión para el orquestador.
- **FEXP**: no es un tipo de DTE; la exportación es FACT o FCAM con complemento `Exportacion`.
- **CIVA, CAIS, NEV, RANT, FACA/FCCA y demás agro**: fuera de la matriz de la spec.
- **Consulta (`find`)**: no hay endpoint de consulta por UUID documentado para Infile. Lanza
  `UnsupportedOperationException`.
- **Contingencia** (`NumeroAcceso`), **RegimenAntiguo** de las notas (la `ReferenceNote` del DTO no lo
  lleva), **Cobro por cuenta ajena**, **espectáculos**, **combustibles (IDP)** y **turismo/timbre/bebidas**
  salvo el impuesto por cantidad genérico (`perUnitAmount`).
- **Firma local**: no aplica; Infile firma por su servicio.

## Autenticación y sesión

- Cabeceras por llamada: `Usuario` (usuario), `Llave` (llave API), `Identificador` (idempotencia).
  Son las de `TechPOS` (`InfileFiscalProvider::post`). El servicio de firma recibe `llave` (llave de
  firma) y `alias` (usuario) en el cuerpo, como en `TechPOS`.
- **Sin token ni caché**: Infile no usa token. No hay estado entre emisores; cada llamada lleva sus
  credenciales. La regla «caché de token por emisor» no aplica.
- `checkCredentials()` valida la forma de las credenciales y que exista URL para el ambiente. **No
  contacta al certificador** (no hay endpoint de prueba documentado). Duda SAT/Infile.

## Flujos

- **Separado** (por defecto, el documentado): firma (`es_anulacion = N`) y luego certificación con el archivo firmado.
- **Unificado** (opcional, sin ruta documentada): un POST con `xml_dte` (XML sin firmar en base64), `nit_emisor` y
  `correo_copia`. El cuerpo se asume igual al de certificación (duda Infile).
- **Anulación**: firma con `es_anulacion = S` (como `TechPOS`; la regla 4.6.6 de R exige firma del emisor;
  RM la envía sin firmar, lo que contradice R). Luego POST al servicio de anulación. Identificador
  `ANUL-<uuid>` (decisión propia).
- Rutas: ver «Rutas documentadas por Infile» más abajo (manual de consumo, diciembre de 2026). El flujo por
  defecto pasó a `separado` porque el proceso unificado no figura en el manual.

## Reintentos y errores

- Reintento solo ante error de conexión o 5xx, hasta `retries` veces, con la misma `Identificador`.
  Infile la usa como idempotencia durante 24 h (M p.11, nota 2).
- **401/403 no se reintentan** (sin token no hay renovación). Divergencia con la spec («401 con token
  renovable»), que solo aplica a drivers con token.
- Mapeo: 401/403 → `AuthenticationException`; 5xx, conexión, respuesta no JSON o sin `resultado` →
  `ServiceUnavailableException`; `resultado: false` o 4xx → `RejectedByCertifierException` con
  `certifierMessages()` (de `descripcion_errores[].mensaje_error`). Validación local →
  `ValidationException` (sin HTTP). `DuplicateReferenceException` no se usa: la repetición con la misma
  `Identificador` devuelve el resultado previo.
- Mensajes de error pasan por `Redactor::string()`.

## Logs

- Metadatos únicamente (driver, operación, código HTTP, intentos, duración, tipo de documento, UUID de
  autorización). Nunca credenciales, NIT, correos, XML ni JSON completos.
- Sin `logging.channel` no se registra nada (`FelGtServiceProvider::logger()`).

## XML y cálculo

- Estructura: `GTDocumento` (Version `0.1`, namespace 0.2.0) > `SAT` > `DTE` > `DatosEmision` (`DatosGenerales`,
  `Emisor`, `Receptor`, `Frases`, `Items`, `Totales`, `Complementos`); `SAT/Adenda` como hermana de `DTE`
  (hallazgos cap. 6; catálogo cap. 3).
- Todo el texto pasa por DOMDocument (escapado automático). Los caracteres no válidos en XML 1.0 se
  rechazan (`XmlHelper::isText`). Los nombres de adenda deben ser nombres XML válidos.
- Importes: `TaxCalculator` (bcmath). Escala de línea 6 decimales y de totales 2, como dice la spec (§2).
  **Conflicto a resolver**: hallazgos 8.1 #4 fija `MontoGravable = round2(base/1.12)` e
  `MontoImpuesto = round2(MontoGravable × 0.12)`, mientras F2 usa escala 6 y el IVA como residuo. Se
  mantiene F2 y se marca como duda; el orquestador debe decidir antes de producción.
- Orden de hijos de `Impuesto`: NombreCorto, CodigoUnidadGravable, MontoGravable, CantidadUnidadesGravables,
  MontoImpuesto (orden del XSD SAT; no verificado).
- `FechaHoraEmision` y fechas de anulación con offset (`2026-12-17T10:00:00-06:00`). Duda: formato exacto.
- `Receptor/@IDReceptor` se envía tal cual; `NITEmisor` y `NITEmisor` de anulación se normalizan (sin guion).
  Duda: si el NIT del receptor también va sin guion.
- `DireccionReceptor` se omite si el receptor no trae dirección.
- Documentos sin ítems: retirado (todos los tipos exigen ítems). `TotalImpuestos` con sus `TotalImpuesto`
  calculados desde los ítems; si el documento no tiene impuestos, el elemento se omite (el XSD no admite
  `TotalImpuestos` vacío). Evidencia: ejemplos oficiales de RECIBO, NABN, RECIBO DE DONACION y pequeño contribuyente.

## Frases

- `PhraseRules` (matriz R p.28, valor 1): FACT y FCAM requieren 1/x; RECI y RDON requieren 4/x.
- Restricciones: RECI solo 4/2, 4/3, 4/5, 4/6, 4/8, 4/16, 4/20 (regla 2.6.6 #11); 4/21 solo FACT, FCAM,
  NCRE, NDEB; 1/3 exige `NumeroResolucion` y `FechaResolucion`; exportación exige 4/1.
- **No se rechazan** frases opcionales ni las marcadas «0» en la matriz (no hay prueba de que sean
  prohibidas). Duda 13 de los hallazgos. SA exige frase 1 en NCRE/NDEB; R no (duda 4).

## Complementos

- `Exportacion`: solo FACT y FCAM; `Exp="SI"` en `DatosGenerales`; INCOTERM de la tabla R p.82 (incluido
  `ZZZ`); todos los ítems exentos (unidad 2); campos de los ejemplos (rechaza otros). Receptor CF no se
  exige (regla 2.2.4 #5 es de tipo «Informa»).
- `Cambiaria`: obligatorio en FCAM. Valores `NumeroAbono.n`, `FechaVencimiento.n`, `MontoAbono.n`.
- `Especial`: solo FESP. `RetencionISR`, `RetencionIVA` y `TotalMenosRetenciones` obligatorios. El tipo
  especial del receptor va en `TipoEspecial` dentro de los valores (atributo `Receptor/@TipoEspecial`);
  es decisión propia y obligatorio en FESP.
- `Notas` (automático): `ReferenceNote` en NCRE y NDEB con `NumeroAutorizacionDocumentoOrigen`,
  `SerieDocumentoOrigen`, `NumeroDocumentoOrigen`, `FechaEmisionDocumentoOrigen`, `MotivoAjuste`, `Version=0.0`.
  `MotivoAjuste` no es obligatorio según R (duda); SA dice que sí.
- Namespaces de complementos en `drivers.infile.namespaces.complementos`: **por verificar con los XSD**.

## Correlativo interno

- Va en `SAT/Adenda` como `dte:CorrelativoInterno` (clave `addenda['CorrelativoInterno']`). Es la
  ubicación del ejemplo oficial. Duda: el nombre exacto (`CorrelativoInterno` frente a `Correlativo-Interno`
  de TechPOS o `CORRELATIVO_INTERNO` del catálogo).

## Anulación

- `GTAnulacionDocumento` con namespace 0.1.0 y `Version="0.1"` (configurable). R 3.8 usa nombres distintos
  (`FechaAnulacion`, `NITEmisorDocumentoAnular`); se usan los de los ejemplos. Duda.
- Sin validar NC/ND vigentes ni plazo de 4 años (lo rechaza la SAT).

## Revisión de diciembre de 2026 (primer consumidor: TechPOS)

- **URLs por operación:** `InfileCredentials::$urls` (`unified`, `sign`, `certify`, `void`) fija una URL completa por
  operación y tiene prioridad sobre `baseUrl` + `paths`; el firmador y el certificador están en hosts distintos. Se
  validan con `Endpoint::urlErrors()` (https; http solo en pruebas hacia localhost/`.invalid`; sin credenciales, consulta
  ni fragmento). `checkCredentials()` no exige URL base si hay `urls`.
- **Anulación:** `VoidResult::$voidUuid` toma el `uuid` de la respuesta de anulación (null si falta);
  `VoidRequest::$identifier` opcional sustituye a `ANUL-{uuid}` en la cabecera `Identificador`.
- **XML certificado:** una respuesta exitosa sin `xml_certificado` lanza `InvalidResponseException` (no reintentable; el
  documento pudo certificarse). Se acepta texto XML o base64 de un XML (en cuyo caso se decodifica); otra cosa es respuesta
  inválida. Falta confirmar con Infile si el campo llega siempre como texto.
- **Redondeo:** ver `docs/DECISIONES-F2.md`, «Redondeo por línea».
- `CorrelativoInterno` y `CorreoEmisor` no se tocaron.

## Rutas documentadas por Infile (manual de consumo)

Fuente: «Consumo Web Service, Guía de uso» de Infile, 01-06-2021 (`MANUAL DE CONSUMO.pdf`, 11 páginas). Las
páginas citadas son las del PDF.

| Dato | Valor documentado | Página |
|---|---|---|
| Certificación | `POST https://certificador.feel.com.gt/fel/certificacion/v2/dte/` | 2, 5 |
| Anulación | `POST https://certificador.feel.com.gt/fel/anulacion/v2/dte/` | 2, 5 |
| Firma | `POST https://signer-emisores.feel.com.gt/sign_solicitud_firmas/firma_xml` | 3 |
| Pruebas y producción | Las URL son las mismas; cada emisor tiene un estado («Implementación») del lado del certificador | 2 |
| Firma, cabeceras | Ninguna; el servicio es público | 3 |
| Firma, cuerpo JSON | `llave` (llave de firma), `archivo` (XML en base64), `codigo` (código interno del sistema), `alias` (usuario de firma), `es_anulacion` (`N` o `S`) | 3-4 |
| Firma, respuesta | JSON con `resultado`, `descripcion` y `archivo` (XML firmado, base64) | 5 (imagen) |
| Certificación y anulación, cabeceras | `Usuario`, `Llave`, `Identificador` (código interno; reintentos durante 24 h) | 6-7, 11 |
| Certificación y anulación, cuerpo JSON | `nit_emisor`, `correo_copia`, `xml_dte` (XML firmado en base64) | 6-7 |
| Respuesta exitosa | JSON con `resultado: true`, `uuid`, `serie`, `numero`, `fecha`, `xml_certificado` **en base64** | 8 (imagen) |
| Respuesta con errores | JSON con `resultado: false`, `cantidad_errores`, `descripcion_errores[].mensaje_error`, `uuid` vacío y `xml_certificado` vacío | 9 (imagen) |
| Límite diario | 2000 llamadas por emisor en estado «Implementación» | 2 |
| Sandbox | Serie `** PRUEBAS **` y una `alerta_infile` indicando que no tiene validez fiscal | 8, 11 |

Cambios en el driver y la configuración a partir de esto:

- `config/fel-gt.php`: `urls` apunta a `certificador.feel.com.gt` (ambos ambientes), nueva clave `sign_urls` con
  `signer-emisores.feel.com.gt` y rutas `sign`, `certify` y `void` documentadas. `InfileSettings::operationUrl()` usa
  `sign_urls` para la firma cuando la llamada no trae su propia URL base. El flujo por defecto es `separado`
  (firma y luego certificación): es el único documentado.
- El proceso unificado **no figura en el manual**. `paths.unified` queda vacío; quien use el flujo `unificado` debe
  indicar la ruta (config o `InfileCredentials::$paths`/`$urls`). Sin ruta, el driver lanza `ConfigurationException`.
- `xml_certificado` llega en base64 (p. 8), cosa que `ResponseParser` ya decodificaba. También acepta texto XML.
- Las pruebas usan hosts ficticios `.invalid` con las rutas reales y una ruta propia para el flujo unificado.
  `InfileEndpointTest` verifica los hosts y rutas por defecto de la configuración.

Sigue dudoso:

- La captura de Postman de la página 7 muestra `https://certificador.feel.com.gt/fel/certificacion/dte/` (sin
  `v2`), mientras el texto de las páginas 2 y 5 dice `.../certificacion/v2/dte/`. Se adoptó `v2`, que figura dos
  veces en el texto y coincide con la anulación.
- El manual indica que Infile puede cambiar las URL de pruebas («consultar con su asesor», p. 2). El de 2021 pudo
  quedar desactualizado.
- `codigo` del servicio de firma: el manual dice «código interno del sistema de facturación» (p. 3) y el driver envía
  `0`. Falta confirmar si debe coincidir con `Identificador`.
- El manual no describe la respuesta de la anulación más allá de «mismo formato» (p. 8-9 y nota 1 de la p. 11). El
  driver lee `resultado`, `uuid` y `fecha` como en la certificación.
- En `informacion_adicional` y `numero` el tipo varía entre ejemplos (texto u objeto, texto o entero) (p. 8). El
  driver los convierte a texto cuando son escalares; `informacion_adicional` no se usa.

## Dudas abiertas

1. ~~Rutas reales de firma, certificación y proceso unificado de Infile~~ Resuelta salvo el proceso unificado (no
   documentado) y la variante `v2` de la certificación; ver «Rutas documentadas por Infile».
2. Namespace y versión de `GTAnulacionDocumento` (0.1.0 o 0.2.0) y nombres de atributos (SAT/Infile).
3. Escala de `MontoGravable` e `MontoImpuesto` (6 o 2 decimales) y método del IVA (SAT).
4. Si Infile acepta anulación sin firma (RM) o exige firma (R 4.6.6 y TechPOS).
5. Namespaces y `Version` de los complementos Exportacion, Cambiaria, Especial y ReferenciasNota (SAT/Infile).
6. Formato de fechas (con o sin offset) en emisión, referencia y anulación (SAT).
7. ~~Si `TotalImpuestos` vacío es válido para NABN, RECI y RDON sin ítems~~ Resuelta: no aplica, todos los tipos
   exigen al menos un ítem (XSD SAT y NUCSchema de Digifact).
8. Si el receptor NIT va con o sin guion en `IDReceptor` (SAT/Infile).
9. Respuesta de Infile ante una anulación ya hecha, y su UUID de respuesta (M p.11, SAT/Infile).
10. Si existe un endpoint de prueba de credenciales (`checkCredentials`) (SAT/Infile).
11. FPEQ y FCAP: si se emiten sin IVA, cómo modelarlo sin tocar `Item` (decisión del orquestador).
12. Frases opcionales y matriz «0»: si la SAT rechaza frases no requeridas (R 2.6.6, SAT).
13. Exportación: obligatoriedad de cada campo del complemento y si el receptor CF es obligatorio (SAT).

## Revisión de rodmarzavala/infile-php (FEL Studio, FelFake y catálogo de errores)

Copia local: `C:\Users\Public\fel-analisis\rodmarzavala-infile-php` (MIT, Copyright (c) 2024 Rodmar Zavala). No se
agrega como dependencia ni se sustituye nada de lo desarrollado; sólo se toman escenarios y referencias.

### Qué hay en el repositorio

- **FEL Studio** (`packages/laravel/src/Studio`, `packages/symfony/src/Studio`, interfaz en `packages/studio-ui`):
  panel local con Builder, Timeline e Interceptor. Su «validar» (`Studio/Http/Controllers/Api/BuilderController.php`,
  método `validate`) sólo llama a `Invoice::validate()` (receptor e ítems presentes) y genera el XML sin firmar. El
  propio código tiene un `TODO` para la validación XSD. Sólo soporta FACT. **No valida XML contra XSD.**
- **FelFake** (`packages/laravel/src/Testing/FelFake.php`, copia en `packages/symfony`): doble a nivel del SDK, no a
  nivel HTTP. Simula éxito, fallo siempre, fallo N veces (`failTimes`), contingencia CAFE y anulaciones. El error que
  lanza es `FAKE_ERROR`; no reproduce respuestas de Infile ni sus códigos.
- **Catálogo de errores** (`spec/errors.json`): ERROR_401, 403, 429, 471, 472, 501, 502, 503, 601 y 602, con una
  resolución para cada uno. Es un catálogo del autor, no un documento oficial de Infile.
- **Validadores locales** (`packages/core/src/Dte/*.php`): sólo estructura. Exigen receptor y al menos un ítem en FACT
  y FPEQ; `sourceInvoice` emitido y motivo en NCRE y NDEB. No validan NIT, frases, impuestos ni totales.
- **XSD**: `spec/xsd/` sólo contiene un `.gitkeep`. El paquete no incluye ningún esquema.

### XSD y validación del XML (suite `Schema`, `tests/Schema/InfileXsdTest.php`)

Esquema usado: `GT_Documento-0.2.0.xsd` más `xmldsig-core-schema.xsd`, copiados de `schoolaid/fel` (ver
`tests/Fixtures/xsd/README.md` y `NOTICE`). Origen y versión sin cotejar con la SAT.

| Tipo | Resultado |
|---|---|
| FACT, FCAM, FPEQ, FCAP, FESP, NCRE, NDEB, exportación, exento | Valida (tras excluir los hallazgos de la lista de abajo) |
| NABN, RECI, RDON con un ítem sin impuesto | Valida (antes: sin ítems fallaba sólo por `Items` faltante; la excepción se retiró) |
| USD con IVA | Valida |
| USD con «BEBIDAS NO ALCOHOLICAS» | Falla: el enumerado `NombreCorto` del XSD no la incluye; la prueba fija el hallazgo |

Cambio en el driver a partir de esta validación: `XmlBuilder` rechaza `TipoEspecial` fuera de `CUI` y `EXT`, que es el
enumerado del XSD. La prueba de FESP usaba `TIPO-FICTICIO`; se cambió a `CUI` y se añadió una prueba negativa en
`XmlBuilderTest`.

### Escenarios de error (`tests/Unit/Drivers/Infile/InfileCatalogoErroresTest.php`)

Cubiertos: ERROR_401 y 403 (autenticación, sin reintento), ERROR_601 (falla dos veces y luego éxito, con el mismo
`Identificador`), ERROR_602 (falla definitiva tras agotar reintentos, sin secretos en el mensaje), ERROR_501 y 502
(rechazo con mensajes del certificador, enmascaramiento del secreto en el eco), ERROR_471 y 472 (rechazo sin
reintento). Pendientes, marcados como incompletos: ERROR_429, ERROR_503 duplicado y código en cuerpo con HTTP 200.

### Reglas que el driver todavía no cubre (priorizadas, sin decidir)

1. **`CodigoPostal` es `xs:integer` en el XSD**, pero el driver emite `<dte:CodigoPostal></dte:CodigoPostal>` vacío
   cuando el receptor (o el emisor) no trae código postal. Corregirlo exige decidir si el código postal pasa a ser
   obligatorio en `Address` (cambia fixtures y pruebas existentes) o si el elemento se omite (el XSD lo exige).
2. ~~**`Items` es obligatorio en el XSD**, pero el driver omite `Items` en NABN, RECI y RDON sin detalle~~ Resuelta:
   todos los tipos exigen al menos un ítem; NABN, RECI y RDON validan con un ítem sin impuesto.
3. **Códigos del catálogo sin mapeo**: ERROR_429 debería ser `DailyLimitExceededException` (hoy es rechazo genérico);
   ERROR_503 ante duplicado debería devolver el UUID original (hoy es rechazo); un código en el cuerpo con HTTP 200 no
   se lee (el driver sólo mira HTTP y `resultado`). Requiere confirmar el contrato real de Infile.
4. **NC y ND**: el HALLAZGOS de la sección 7 pide origen FACT o FCAM, NIT y receptor iguales, y plazo de dos meses.
   `ReferenceNote` no lleva el tipo de origen, así que no se puede validar localmente sin cambiar el DTO.
5. **Patrones de NIT en el XSD copiado**: `NITEmisor` e `IDReceptor` llevan `$` y `^` como literales y rechazan
   cualquier NIT. Cotejar con la versión oficial; mientras tanto la prueba excluye sólo esos dos errores.
6. **Unidad gravable «BEBIDAS NO ALCOHOLICAS»**: el driver la emite, el XSD 0.2.0 copiado no. Confirmar la versión
   vigente del XSD y del catálogo de unidades gravables.
7. **Complementos** (`cfe`, `cfc`, `cex`, `cno`): sus XSD no están en el repositorio; no se validan.
8. **Firma `ds:Signature`**: obligatoria en el XSD (`FirmaEmisor`). El driver valida el XML sin firmar y Infile firma;
   la prueba inserta una firma ficticia mínima sólo para validar la estructura.

Validadores de `rodmarzavala/infile-php` frente a los nuestros: no hay reglas suyas que nos falten. Las que tienen
(receptor requerido, ítems no vacíos, origen emitido, motivo) ya están en `XmlBuilder`, `Receiver`, `Item` y
`ReferenceNote`. El descuento mayor que el precio ya lo rechaza `TaxCalculator`. No se añadieron reglas nuevas.