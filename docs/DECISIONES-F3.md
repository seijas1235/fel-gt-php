# Decisiones de la fase F3 (driver Infile)

Documento de trabajo de la fase F3 de `docs/SPEC.md`. Recoge lo que la spec y los hallazgos no fijan,
los cambios mínimos hechos en F2 y las dudas abiertas. Las marcadas «SAT/Infile» solo se resuelven
con el manual vigente, los XSD o el ambiente de pruebas del certificador.

## Cambios mínimos en F2 (anotados)

- `Enums\DocumentType::allowsWithoutItems()`: NABN, RECI y RDON pueden emitirse sin ítems (ejemplos
  oficiales sin `Items`; autorizado en el encargo).
- `Data\Document`: nuevo parámetro final opcional `?string $grandTotal`. Sin ítems, el total es obligatorio
  (decimal > 0); con ítems, no se admite. Sin este dato un documento sin ítems no tendría importe.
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

- **Unificado** (por defecto): un POST con `xml_dte` (XML sin firmar en base64), `nit_emisor` y
  `correo_copia`. El cuerpo se asume igual al de certificación (duda Infile).
- **Separado**: firma (`es_anulacion = N`) y luego certificación con el archivo firmado.
- **Anulación**: firma con `es_anulacion = S` (como `TechPOS`; la regla 4.6.6 de R exige firma del emisor;
  RM la envía sin firmar, lo que contradice R). Luego POST al servicio de anulación. Identificador
  `ANUL-<uuid>` (decisión propia).
- Rutas en `drivers.infile.paths`. Las de `unified`, `sign` y `certify` son **placeholders
  «por-confirmar»**; `void` (`/fel/anulacion/v2/dte/`) viene del manual de consumo (M p.2 y p.5).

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
- Documentos sin ítems: `TotalImpuestos` vacío. Duda SAT/Infile sobre si el XSD lo admite.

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

## Dudas abiertas

1. Rutas reales de firma, certificación y proceso unificado de Infile, y cuerpo del unificado (SAT/Infile).
2. Namespace y versión de `GTAnulacionDocumento` (0.1.0 o 0.2.0) y nombres de atributos (SAT/Infile).
3. Escala de `MontoGravable` e `MontoImpuesto` (6 o 2 decimales) y método del IVA (SAT).
4. Si Infile acepta anulación sin firma (RM) o exige firma (R 4.6.6 y TechPOS).
5. Namespaces y `Version` de los complementos Exportacion, Cambiaria, Especial y ReferenciasNota (SAT/Infile).
6. Formato de fechas (con o sin offset) en emisión, referencia y anulación (SAT).
7. Si `TotalImpuestos` vacío es válido para NABN, RECI y RDON sin ítems (SAT/Infile).
8. Si el receptor NIT va con o sin guion en `IDReceptor` (SAT/Infile).
9. Respuesta de Infile ante una anulación ya hecha, y su UUID de respuesta (M p.11, SAT/Infile).
10. Si existe un endpoint de prueba de credenciales (`checkCredentials`) (SAT/Infile).
11. FPEQ y FCAP: si se emiten sin IVA, cómo modelarlo sin tocar `Item` (decisión del orquestador).
12. Frases opcionales y matriz «0»: si la SAT rechaza frases no requeridas (R 2.6.6, SAT).
13. Exportación: obligatoriedad de cada campo del complemento y si el receptor CF es obligatorio (SAT).
