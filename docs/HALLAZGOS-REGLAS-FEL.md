# Hallazgos: reglas FEL (SAT 1.7.1) frente a paquetes de referencia y TechPOS

Fecha: 2026-12-17. Investigación de solo lectura. No se modificó ningún otro archivo ni el repositorio `pos`.

## Fuentes y convenciones

- **R**: `FEL-Reglas-y-validaciones-1.7.1.pdf` (SAT, noviembre 2021, 110 páginas). Cito "R p.N" con el número de página del PDF.
- **M**: `MANUAL DE CONSUMO.pdf` (guía de consumo del web service de Infile, 01-06-2021). Cito "M p.N".
- **X**: `DETALLES DE FACTURACION.xlsx` (formulario de Infile). Cito la hoja.
- **C**: `docs/CATALOGO-EJEMPLOS-INFILE.md`. **S**: `docs/SPEC.md`.
- Repos (MIT, solo lectura): **SA** = schoolaid-fel, **RM** = rodmarzavala-infile-php (packages/core), **AL** = aalonzolu-digifact, **WK** = waguilar33-kakaw. realsoftgt-realsoft-fel no se usó.
- **TT** = código TechPOS: `app\Services\FelXmlBuilder.php`, `FiscalDocumentService.php`, `FiscalSettingsService.php`, `InfileFiscalProvider.php`.
- Certeza: **alta** = texto literal de fuente oficial o de código verificado; **media** = inferido de ejemplos o de una sola fuente; **baja** = conjetura. **NO ENCONTRADO** = sin base en las fuentes permitidas.
- Versiones: R es 1.7.1 (2021). SA cita reglas v1.7.6 (2023) y AL cita "Reglas y Validaciones FEL v2.0". Donde difieren, se marca.
- Ningún NIT, nombre, correo, UUID real ni clave de los archivos se copia aquí.

## 0. Correcciones al catálogo C (antes de usarlo como referencia)

| # | Lo que dice C | Lo que dicen las fuentes | Certeza |
|---|---|---|---|
| 1 | Frase 2/1 = «contingencia», «cambiarios», «timbre» | 2/1 = **Agente de retención del IVA** (R p.33, 2.6.11; X hoja FRASES). La contingencia no se marca con frases; se marca con `NumeroAcceso` (ver 4). | Alta |
| 2 | Frase 4/10 = «documentos exentos en USD» | 4/10 = **Vehículos**: vehículo de dos o más años anteriores al actual, «no incluye IVA» (R p.34-35, 2.6.13 #10). No tiene relación con moneda. | Alta |
| 3 | Frase 4/11 en factura especial exenta | 4/11 = **Ventas maquila** (decreto 29-89) (X hoja FRASES). No verificado en R p.35. | Media |
| 4 | INCOTERM `ZZZ` = «valor de prueba» | `ZZZ` = «Otros, especificar en la transmisión electrónica» está en la tabla oficial (R p.82). Es válido. | Alta |
| 5 | Frase 1/1 = «régimen general» | 1/1 = «Régimen sobre las utilidades de actividades lucrativas. No sujeto a pagos trimestrales ISR» (R p.33, 2.6.10). | Alta |
| 6 | `AfiliacionIVA=GN` en un ejemplo | `GN` no aparece en R, AL ni S (ver 2). | Alta (ausencia) |

## 1. Frases (TipoFrase / CodigoEscenario)

### 1.1 Significado y uso

| Frase | Significado (R salvo indicación) | Dónde se exige | Certeza |
|---|---|---|---|
| **1/1** | Régimen sobre utilidades, no sujeto a pagos trimestrales ISR. Texto automático del RTU. | Requerida en FACT y FCAM (R p.28, fila 1 = 1; regla 2.6.6 #1, p.29). Fuera de FACT/FCAM no aplica. | Alta |
| **1/2** | Sujeto a retención definitiva ISR (opcional simplificado sin resolución de pago directo). | Automática por RTU, opcional en FACT/FCAM (R p.33). | Alta |
| **1/3** | Sujeto a pago directo ISR (XXXX - dd/mm/aaaa). Obliga **NumeroResolucion** y **FechaResolucion** (R p.31, 2.6.7 y 2.6.8; p.33). | Solo con resolución de afiliación especial. C la ejemplifica bien. | Alta |
| **2/1** | Es agente de retención del IVA. | Opcional en FACT/FCAM, **pero obligatoria** si el NIT emisor es agente en el RTU (regla 2.6.6 #5, R p.29). | Alta |
| **3/1** | No genera derecho a crédito fiscal del IVA. | Requerida en FPEQ, FCAP y en regímenes agropecuarios y electrónicos (R p.28, fila 3). | Alta |
| **4/1** | Exportaciones, exento (art. 7 num. 2 Ley IVA). | Obligatoria en FACT/FCAM/NCRE/NDEB con exportación (regla 2.6.6 #6, p.29). Con `Exp` solo se admite escenario 1 (regla 2.6.6 #7). | Alta |
| **4/2 a 4/9** | Exentos: supervisadas por Superintendencia de Bancos, cooperativas, donaciones (4/4), cuotas de membresía (4/5), servicios exentos de asociaciones (4/6), venta de activos bancarios (4/7), centros educativos (4/8), medicamentos (4/9). | R p.34 (2.6.13). Restricciones por tipo y personería, reglas 2.6.6 #8 a #16 (p.29-30). | Alta |
| **4/10** | Vehículo con modelo de dos o más años anteriores; no incluye IVA. | R p.35 (2.6.13 #10). | Alta |
| **4/11** | Ventas maquila (decreto 29-89). | X hoja FRASES. | Media |
| **4/12 a 4/20** | Zonas francas, vivienda, títulos, mercados (menudeo ≤ Q100), universidades, ZOLIC, exentos por disposición específica, faltantes de inventario, aportes a emprendimiento. | X hoja FRASES. R p.34-35 los lista. | Media (X) |
| **4/16 y RECI** | RECI solo admite 4/2, 4/3, 4/5, 4/6, 4/8, 4/16 y 4/20 (regla 2.6.6 #11, p.30). | R p.30. | Alta |
| **4/17 a 4/19** | ZOLIC, venta de vivienda, títulos, mercados, universidades, faltantes de inventario (X). El extracto de R no trae reglas de restricción por tipo para estos escenarios. | X hoja FRASES; R p.34-35 los lista. | Media |
| **4/21** | Otros cargos e impuestos a otros países en boleto aéreo, no sujetos a IVA. Solo FACT, FCAM, NCRE, NDEB (regla 2.6.6 #17, R p.30). | R p.30, p.36. | Alta |
| **4/22** | NC y ND no llevan IVA cuando el documento origen tampoco lo lleva. | R p.36. | Alta |
| **4/23, 4/24** | Aportes de bienes muebles; servicios no afectos fuera del territorio. Solo FACT, FCAM, NCRE, NDEB (4/23, regla 2.6.6 #18) y también RECI (4/24, regla #19) (R p.30). | R p.30, p.36. | Alta |
| **5/1** | Factura especial: el vendedor se negó a emitir la factura (art. 52). Solo FESP. | R p.36 (2.6.14). | Alta |
| **6/1, 6/2** | Régimen especial de contribuyente agropecuario: pago sobre ventas brutas (6/1, R p.36) o sobre utilidades (6/2, X). | R p.36 (2.6.15) para 6/1. | Alta (6/1), media (6/2) |
| **7/1, 7/2** | Régimen electrónico pequeño contribuyente (7/1) y agropecuario especial (7/2). | X hoja FRASES; R p.37 (2.6.16) no leído en detalle. | Media |
| **8/1 a 8/5** | Exento de ISR: universidades (8/1), centros educativos privados (8/2), iglesias (8/3), entes no lucrativos (8/4), cooperativas (8/5). Restringidas por régimen y personería (reglas 2.6.6 #12 a #16, R p.30). | R p.37 (2.6.17), reglas p.30. | Alta |
| **9/x** | Frases especiales (por ejemplo subsidio gas propano). | R p.38 (2.6.18) no leído en detalle. | Baja |

### 1.2 Matriz tipo de DTE x frase (R p.28, fila «requerido», 1 = requerido, 2 = opcional, 0 = no)

| Tipo | 1 ISR | 2 Agente IVA | 3 No crédito | 4 Exento | 5 Especial | 6 Agro | 7 Régimen elec. | 8 Exento ISR | 9 Especiales |
|---|---|---|---|---|---|---|---|---|---|
| FACT | 1 | 2 | 0 | 2 | 0 | 0 | 0 | 2 | 2 |
| FCAM | 1 | 2 | 0 | 2 | 0 | 0 | 0 | 2 | 2 |
| FPEQ | 0 | 0 | 1 | 0 | 0 | 0 | 0 | 0 | 0 |
| FCAP | 0 | 0 | 1 | 0 | 0 | 0 | 0 | 0 | 0 |
| RDON | 0 | 0 | 0 | 1 | 0 | 0 | 0 | 2 | 0 |
| RECI | 0 | 0 | 0 | 1 | 0 | 0 | 0 | 2 | 0 |
| FESP | 0 | 0 | 0 | 2 | 2 | 0 | 0 | 0 | 0 |
| NABN | 0 | 0 | 0 | 0 | 0 | 0 | 0 | 0 | 0 |
| NCRE | 0 | 0 | 0 | 2 | 0 | 0 | 0 | 0 | 0 |
| NDEB | 0 | 0 | 0 | 2 | 0 | 0 | 0 | 0 | 0 |
| Agro (FACA/FCCA) | 0 | 0 | 1 | 0 | 0 | 1 | 0 | 0 | 0 |
| Agro RE (FAAE/FCAE) y PEQ RE | 0 | 0 | 1 | 0 | 0 | 0 | 1 | 0 | 0 |

Lectura: la columna 1 (ISR) no es requerida en NCRE ni NDEB según R. **SA afirma lo contrario** («para NCRE la frase tipo 1 es requerida»), citando v1.7.6. Ver dudas. Las columnas 6 y 7 se leen con la tabla de la página 28; la fila de agro RE aparece con 7 en las columnas 13 a 16.

Nota de lectura: en R p.28, la regla 2.6.6 (p.29) marca la mayoría de incumplimientos de frase como **«Informa (EC)»** en la columna de aplicación, no «Rechaza». El significado exacto de «Informa» frente a «Rechaza» no está en el extracto. Certeza de esa lectura: media.

### 1.3 Regímenes (R p.25-26, 2.5.6)

Columnas de la matriz 2.5.6 (interpretación de certeza media, porque el encabezado está desordenado en el PDF): General, Pequeño contribuyente, Pequeño contribuyente régimen electrónico, Agropecuario, Agropecuario régimen electrónico especial, Sin afiliación al IVA.

- Factura (1) solo en General. Factura cambiaria (2) solo en General.
- Factura pequeño contribuyente (3) y cambiaria (4) solo en Pequeño contribuyente.
- Factura especial (5) en General, Pequeño, Pequeño RE, Agropecuario y Agropecuario RE; no en Sin afiliación.
- NDEB (9) y NCRE (10) solo en General.
- Recibo por donación (7) en General y Sin afiliación (en la matriz 2.5.6, columna sin afiliación).
- Recibo (8) en General, Pequeño, Pequeño RE y Sin afiliación.

## 2. AfiliacionIVA (pregunta 2)

- **Valores válidos según las fuentes**: `GEN`, `PEQ`, `EXE` (AL, doc §6.3 y §8.8, legacy GT-Documento 0.1.0; S línea 72; TT `FiscalSettingsService.php:61` usa `GEN`). R p.27 (2.5.8, observación) indica que, si no puede consignarse la afiliación, se consigna **`EXE`**.
- **Regímenes en R** (sin código explícito en el texto extraído): sin afiliación, General, pequeño contribuyente, pequeño contribuyente régimen electrónico, contribuyente agropecuario, agropecuario régimen electrónico especial (R p.25). **NO ENCONTRADO** el código exacto de agropecuario y régimen electrónico.
- **`GN`**: NO ENCONTRADO en ninguna fuente. Certeza alta de que no está en R, AL ni S. Tratarlo como error (probablemente un typo de `GEN`).
- Restricciones: RECI y RDON con AfiliacionIVA vacía exigen complemento de referencias de constancias o personería 735/736/740/2744 (R p.27, 2.5.8 #3). RDON exige `Personería` (R p.27, 2.5.9 #1).

## 3. Anulación (pregunta 3)

### 3.1 Namespace y versión

- **NO ENCONTRADO** en R: R no publica el XSD de `GTAnulacionDocumento` ni su versión.
- Evidencia de ejemplos y código:
  - **0.1.0 con `Version="0.1"`**: C (ejemplo EJEMPLO XML ANULACION, sección 5), SA (`CancellationGenerator.php`), TT (`FelXmlBuilder::buildVoid`, línea 78). Es la versión mayoritaria.
  - **Namespace 0.2.0 con `Version="0.1"`**: RM (`InfileClient.php`, líneas 404-407, usa `NS_DTE` = 0.2.0). Discrepancia.
- Certeza de que la combinación 0.1.0 + Version 0.1 es la del certificador: media.

### 3.2 Estructura

- Raíz `dte:GTAnulacionDocumento` > `dte:SAT` > `dte:AnulacionDTE ID="DatosCertificados"` > `dte:DatosGenerales ID="DatosAnulacion"` con atributos: `NumeroDocumentoAAnular`, `NITEmisor`, `IDReceptor`, `FechaEmisionDocumentoAnular`, `FechaHoraAnulacion`, `MotivoAnulacion` (usados por C, SA y TT).
- Nombres de R (validaciones 3.8 y datos de 4.6.7-4.6.8, p.96-103): `NumeroDocumentoAAnular` (3.8.6), `NITEmisorDocumentoAnular` (3.8.7), `IDReceptorDocumentoAnular` (3.8.8), `NITCertificadorDocumentoAnular` (3.8.9), `FechaEmisionDocumentoAnular` (3.8.10), `FechaAnulacion` (3.8.11), más motivo (4.6.7 f), firma emisor (4.6.7 g), NIT certificador, fecha certificación y firma certificador (4.6.8).
- **Discrepancia a resolver**: R nombra `FechaAnulacion` y `NITEmisorDocumentoAnular`, mientras los ejemplos usan `FechaHoraAnulacion` y `NITEmisor`. Certeza alta de la discrepancia; cuál es el válido: NO ENCONTRADO.

### 3.3 Firma

- R 4.6.6 a) y c): la anulación **debe contar con firma electrónica del emisor y con firma del certificador**. R 4.6.7 g) lista la firma del emisor. Certeza alta.
- M p.3: el servicio de firma acepta `es_anulacion` con valores `"N"` (documento) y, por lógica del campo, `"S"` para anulación. M no documenta el valor `"S"` de forma explícita. Certeza media.
- TT firma la anulación con `isVoid=true` (`InfileFiscalProvider::sign`, `es_anulacion` = `S`). Coherente con R.
- **RM** envía la anulación **sin firmar** al endpoint unificado (`InfileClient::cancel`, usa `endpointUnified` y no llama a `sign`). Contradice R 4.6.6. Certeza alta de la contradicción textual.

### 3.4 Endpoints

- **Infile**: anulación `https://certificador.feel.com.gt/fel/anulacion/v2/dte/` (M p.2 y p.5). POST, cabeceras de usuario, llave e identificador; cuerpo JSON con `nit_emisor`, `correo_copia`, `xml_dte` en base64 (M p.5-6). El identificador sirve para reintentos durante 24 h (M p.11, nota 2). Un documento ya anulado se rechaza indicando la fecha de anulación (M p.11, nota 1).
- **Digifact**: `POST {base}/CancelFelGT`, JSON con `Taxid`, `Autorizacion` (UUID), `IdReceptor`, `FechaEmisionDocumentoAnular` (`Y-m-d\TH:i:s`), `MotivoAnulacion`, `Username` (AL `docs/documentacion_sat.md` §5.3, líneas 366-392; WK `docs/digifact.md`). **No es XML**. WK indica que la anulación **no ha sido verificada en pruebas**.

### 3.5 Condiciones (R 4.6.6 y 3.8)

- Solo el emisor puede pedirla (4.6.6 a). Solo DTE del régimen FEL (d). No vale para períodos de IVA prescritos (b). Requiere acuse de recibo de la SAT antes de entregarse (f).
- Rechazos SAT: UUID inexistente o no vigente (3.8.6 #1); **no se puede anular si tiene NC o ND vigentes** (3.8.6 #2); no se puede anular si tiene constancias vigentes (3.8.6 #3); NIT emisor, ID receptor o fecha no coinciden con SAT (3.8.7 a 3.8.10); fecha de anulación fuera de 4 años desde el vencimiento del IVA del período (3.8.11 #1).
- El NIT certificador **no** se valida contra el original (3.8.9 N/A), por lo que puede anular un certificador distinto (R p.97).

## 4. Contingencia (pregunta 4)

- **Declaración**: el DTE lleva un **Número de Acceso** aleatorio de 9 dígitos entre 100000000 y 999999999 (R 4.5, p.102-103). Se usa para consultar el DTE certificado en el sitio SAT sin contraseña.
- **Ubicación en el XML**: R no la ubica. C (CONTINGENCIA.xml) la pone en `DatosGenerales` como atributo `NumeroAcceso`. Certeza media. Es el único ejemplo de contingencia.
- **Contenido**: cumple todos los datos del DTE menos número de autorización, serie, número y fecha de certificación (R 5.7.4 1.c, p.107). Debe generarse desde el sistema, no de formularios preimpresos (5.7.4 #2).
- **Representación gráfica**: título «Documento en contingencia» (5.7.4 1.b) y pie «Emisión en contingencia, obtenga su DTE certificado en el sitio www.sat.gob.gt/fel» (5.7.4 1.e).
- **QR**: `tipo=contingencia`, `numero` = número de acceso, `emisor` = NIT emisor, `receptor` = ID receptor, `monto` = gran total (R 4.7, p.104-105).
- **Aviso a SAT al cerrar la contingencia**: fecha y hora de inicio y fin, establecimiento, motivo y cantidad de documentos (R 5.7.4 #3, p.107). Se hace en la Agencia Virtual o por correo.
- **Envío posterior**: al recuperar conexión, el sistema debe enviar todos los documentos de contingencia al certificador (R 5.7.4, último párrafo, p.107).
- **Riesgo de fecha**: R 2.2.1 (p.15) rechaza si la fecha de emisión dista más de 5 días de la fecha de certificación (salvo CIVA y CAIS). Una contingencia larga enviada tarde puede quedar rechazada. Certeza alta de la regla; aplicación a contingencias: media.
- **Consulta**: Digifact tiene consulta por contingencia (`SHARED_GETDTEINFO_BY_CONTINGENCIA`, AL §5.4.6, legacy). M no trata contingencia. NO ENCONTRADO en Infile.
- **Repos y TT**: SA no implementa contingencia. RM solo declara excepciones y eventos de fallback (`CafeGenerationException`, `FallbackActivated`), sin generador. **TT no tiene contingencia**: no hay `NumeroAcceso` en `app\` (búsqueda negativa). TT usa documentos internos cuando FEL está apagado (`FiscalSettingsService.php:14`), que no equivalen a contingencia SAT.

## 5. Notas de crédito y débito (pregunta 5)

- **Referencia única**: cada NC o ND referencia **un solo DTE**. Para ajustar varios DTE se emiten varias notas (R p.85, nota 10).
- **Complemento**: `Complementos/Complemento` con `ReferenciasNota` (complemento 4, código 2 = requerido para NCRE y NDEB; R p.80 y p.85). Atributos en R: `NumeroAutorizacionDocumentoOrigen` (3.6.6), `FechaEmisionDocumentoOrigen` (3.6.7), `SerieDocumentoOrigen` (3.6.8, solo régimen antiguo), `NumeroDocumentoOrigen` (3.6.9, solo régimen antiguo), `RegimenAntiguo` (3.6.6). Los nombres coinciden con los de SA y C.
- **MotivoAjuste**: **NO ENCONTRADO** en las validaciones de R. SA dice que es obligatorio por el XSD y que el sandbox lo exige (SA `docs/seguimiento/notas-credito-investigacion.md`, sección 1.2). Certeza media.
- **RegimenAntiguo**: valor `"Antiguo"` según SA y C. R 3.6.6 #3 y #7 lo validan contra un «Código Tipo» de resolución (1, 2, 7, 8, 9, 30, 32, 37, 38, 53, 57, 60, 62, 63, 66, 67, 68, 69, 72). Certeza alta de la validación; valor literal: media.
- **Qué puede referenciar**: solo FACT o FCAM vigente (3.6.6 #2). Con régimen antiguo, una resolución de los códigos anteriores (3.6.6 #3). Otro tipo, por ejemplo FPEQ, RECI o FESP, se rechaza.
- **NIT emisor, ID receptor y fecha** deben coincidir con el origen registrado en SAT (3.6.6 #4, #5; 3.6.7). El certificador puede ser distinto (3.6.6 #6, N/A).
- **Moneda**: la NC debe ir en la moneda del origen (SA, regla 2.2.7; no verificada en R).
- **Exportación**: si el origen fue exportación, la NC debe llevar `Exp` y si no, no debe llevarla (2.2.5 #3 y #4, p.19). Una NC no admite el complemento Exportación (matriz de complementos, fila 1, columnas 9 y 10 = 0; R p.80).
- **Plazo**: se registran dentro de los dos meses que fija la Ley del IVA (R p.42, nota 2 de 2.7). Certeza alta de la existencia del plazo; el texto completo de la nota no se extrajo.
- **Monto**: no hay tope de NC sobre el origen más allá de: el total de impuestos y el gran total no pueden ser mayores que los del origen registrado en SAT (R 2.7.10 #2 p.41; 2.14.7 #2 p.79). Sin régimen antiguo, la comparación es contra el origen. SA observa que la SAT **acepta varias NC sobre la misma factura** en sandbox (media, no es regla de R).
- **Impuestos**: NC y ND admiten IVA como FACT (matriz 2.4.6, p.23). Sin IVA si el origen no lo lleva (frase 4/22, R p.36).
- **Frase 1 en NC y ND**: R la marca no requerida (ver 1.2). **Conflicto con SA** (ver dudas).

## 6. Correlativo interno (pregunta 6)

- **SAT no lo exige**: la autorización es un UUID generado por el certificador. Serie y número se derivan del UUID y no son correlativos (R 4.4, p.102).
- **C**: el ejemplo «XML Con adenda correlativo interno» (FCAM) usa `dte:SAT/dte:Adenda/dte:CorrelativoInterno`. El ejemplo «NIT extranjero» usa `CORRELATIVO_INTERNO`, con etiqueta de cierre que no coincide (no carga). Certeza alta de la variación; cuál es correcta: NO ENCONTRADO.
- **TT** (`FelXmlBuilder.php:58-61`): solo para FCAM, con `dte:Adenda` > `Correlativo-Interno`. El nombre con guion no coincide con los ejemplos.
- **SA**: no implementa correlativo; usa identificador por transacción.
- **AL**: usa `ReferenciaInterna` (en consulta `Shared`, `GetDocument` y `cert/ncredtotal`) y `InternalReferenceOptions` en C#. No es correlativo SAT.
- **Infile**: el identificador de la transacción (cabecera `Identificador`, M p.6-7) es el **código interno de la factura** y sirve para no duplicar documentos. Es el lugar natural del correlativo interno. Certeza alta.
- **Recomendación**: el correlativo interno es dato propio del emisor, no requisito SAT. Guardarlo como campo de negocio con unicidad por empresa, tipo de documento y serie interna (`UNIQUE(company_id, tipo, serie_interna, numero_interno)`), asignarlo con bloqueo en la misma transacción que la venta, y enviarlo también como identificador de idempotencia del certificador. Formato sugerido: `{TIPO}-{SERIE}-{NNNNNNNNN}` (ceros a la izquierda). El formato es decisión de diseño, no de SAT.

## 7. Exportación (pregunta 7)

- **Complemento Exportación**: aplica a FACT, FCAM, FPEQ, FCAP y regímenes agro (matriz de complementos, fila 1, R p.80). **No** aplica a NC ni ND (0).
- **Campos**: R solo define la tabla de INCOTERM y la obligatoriedad de `Exp` (3.3, 3.3.6, p.81-82). Los nombres de los campos vienen de C §2 (ejemplos 1.5.3 y 1.5.4): `NombreConsignatarioODestinatario`, `DireccionConsignatarioODestinatario`, `CodigoConsignatarioODestinatario`, `NombreComprador`, `DireccionComprador`, `CodigoComprador`, `OtraReferencia`, `INCOTERM`, `NombreExportador`, `CodigoExportador`. Certeza media. **Obligatoriedad de cada campo**: NO ENCONTRADO en R (está en el XSD).
- **INCOTERM válidos** (R p.81-82): `EXW`, `FCA`, `FAS`, `FOB`, `CFR`, `CIF`, `CPT`, `CIP`, `DDP`, `DAP`, `DAT`, `ZZZ` (otros, especificar en la transmisión electrónica). Certeza alta.
- **Reglas**:
  - `Exp` no es válido en NABN, RDON, RECI, FESP, CIVA ni CAIS (2.2.5 #1, p.19).
  - `Exp` con complemento: si se usa uno, el otro es obligatorio (2.2.5 #2; 3.3.6 #1).
  - Receptor `CF` obligatorio con `Exp` (2.2.4 #5, p.18; regla tipo «Informa»).
  - Unidad gravable `2` obligatoria (2.7.7 #2, p.40).
  - Frase 4/1 obligatoria, y solo escenario 1 con `Exp` (2.6.6 #6 y #7, p.29).
  - Moneda extranjera: R no fija regla de moneda para exportación (NO ENCONTRADO). C tiene ejemplos en USD.
- **Estado en TT**: no implementado (sin `Exp`, sin complemento, sin frase 4/1).

## 8. Impuestos, orden y redondeo (pregunta 8)

### 8.1 Orden de cálculo para IVA (R 2.3, 2.7, 2.14; ejemplo p.39-42)

1. `Precio` = `Cantidad` × `PrecioUnitario` (2.3.6). Con `Cantidad` = 1 si hay complemento de espectáculos (2.3.0.2).
2. `Descuento` ≤ `Precio` (2.3.7).
3. Base neta = `Precio` − `Descuento`.
4. **IVA afecto (unidad gravable 1, 12 %)**: `MontoGravable` = round(base neta / 1.12, 2) (2.7.6 #2). `MontoImpuesto` = round(MontoGravable × 0.12, 2) (2.7.9 #1). Ejemplo R p.41 («Sillas»): 625.00 − 65.00 = 560.00; gravable 500.00; IVA 60.00; total 560.00.
5. **IVA exento (unidad gravable 2)**: `MontoGravable` = base neta (2.7.6 #3); `MontoImpuesto` = 0 (ejemplo R p.41, «Medicina genérica»: total 560.00, IVA 0.00). Los precios no incluyen IVA.
6. **Regímenes simplificados** (FPEQ, FCAP y agro): `MontoGravable` = base neta; **sin IVA** (ejemplo R p.42). La matriz 2.4.6 (R p.23) marca IVA = **NO** para FPEQ y FCAP. Esto resuelve la duda de SA: no debe emitirse el bloque IVA con unidad 2 y monto 0, sino ningún IVA. Certeza alta por la matriz; SA la trataba como «verificar».
7. **Otros impuestos** (petróleo, timbre, turismo, bomberos, tasa municipal, bebidas, tabaco, cemento, tarifa portuaria): ver matriz 2.4.6 y 2.4.8 (R p.23-24). Fuera de alcance de este informe; el cálculo por cantidad está en 2.8 a 2.13.
8. `Total` del ítem = base neta + MontoImpuesto de los impuestos sumables **distintos de IVA** (2.14.6, p.79). Para IVA ya está incluido en el precio.
9. `TotalMontoImpuesto` por impuesto = suma de MontoImpuesto (2.7.10, p.41). `GranTotal` = suma de `Total` (2.14.7, p.79).

### 8.2 Decimales y redondeo

- **Tolerancia**: 1 centavo absoluto en ítems y en totales verticales (R 4.3.6 y 4.3.7, p.101). R da ejemplos con dos decimales: 2,142.857143 se redondea a 2,142.86 y se acepta entre 2,142.85 y 2,142.87.
- **Método de redondeo**: R no lo prescribe. Los ejemplos usan redondeo al centavo más cercano. NO ENCONTRADO un método explícito.
- **Decimales de Cantidad y PrecioUnitario**: **NO ENCONTRADO** en R (estaría en el XSD). S dice 6 decimales en el DTE y 2 en totales (S línea 41-42), sin fuente en R.
- **Diferencia en TT**: `calculate()` (`FelXmlBuilder.php:94-119`) usa `round()` sobre floats. Calcula `tax = total − round(total/1.12, 2)`, es decir, IVA como residuo y no como MontoGravable × 12 %. La diferencia es de ≤ 1 centavo, dentro de tolerancia, pero R prescribe la fórmula de 2.7.9. S prohíbe floats. Certeza alta del método; impacto: medio.
- **Conflicto de SA**: SA calcula `MontoImpuesto = Total − MontoGravable` sin `round()` (SA `taxes-and-totals.md`). Es el mismo residuo; SA lo marca como riesgo.

## 9. Digifact: tipos realmente soportados (pregunta 9)

Fuente: `aalonzolu-digifact\php\src\DigifactClient.php` (switch de `invoice()` líneas 569-625; `cancel()` línea 806; `creditNote()` 754; `debitNote()` 781; `creditNoteTotal()` 823), confirmado con `dotnet\DigifactClient.cs` (comentario línea 420) y README (líneas 91-103).

| Código | Operación en AL | Estado |
|---|---|---|
| FACT | `invoice()` por defecto; incluye CF y CUI en el comprador | Soportado |
| FCAM | `invoice()` con `PaymentTerms` obligatorio | Soportado |
| FPEQ | `invoice()` | Soportado (AL advierte que el ejemplo oficial trae `DocType = FACT`, §10.3 y §15.12) |
| FESP | `invoice()` | Soportado |
| NABN | `invoice()` | Soportado |
| RDON | `invoice()` con personería | Soportado |
| RECI | `invoice()` | Soportado (JSON inferido a partir de XML, §15.9) |
| NCRE | `creditNote()` | Soportado |
| NDEB | `debitNote()` | Soportado |
| FACT + CCA | `ccaInvoice()` | Soportado |
| FACT + combustible (IDP) | `fuelInvoice()` | Soportado |
| Anulación | `cancel()` → `CancelFelGT` | Soportado en código; no verificado en pruebas según WK |
| NCRE total | `creditNoteTotal()` → `cert/ncredtotal` | Soportado |
| FCAP | Sin rama en el switch | No soportado (AL §7.1: sin ejemplo) |
| FACA, FCCA, FAPE, FCPE, FAAE, FCAE, FARP, FCRP, FPEC, FCPC, FEPE, CIVA, CAIS, NEV, RANT, FACP | Solo aparecen en el catálogo «SAT v2.0» de AL §7.1 | No soportados |
| FEXP | No es tipo de DTE. La exportación es FACT o FCAM con complemento (R p.81) | No aplica (AL, SA lo señalan igual) |

- **WK** (`waguilar33-kakaw`) cubre **FACT** y **NCRE** (total), y la anulación no está verificada (S línea 247).
- Matriz «Por verificar» del README: FACT, FCAM, FESP, NABN, RDON, RECI, NDEB y NCRE tienen ejemplo NUC en AL. FPEQ tiene ejemplo con `DocType` erróneo. FCAP no tiene ejemplo.

## 10. Validaciones locales priorizadas (pregunta 10)

Orden por impacto de rechazo y de facilidad:

1. **Frases por tipo y régimen** según la matriz 1.2 (faltan requeridas, sobran no requeridas, escenario fuera de catálogo). Incluir 2/1 si el NIT es agente y 4/x si hay ítems sin IVA.
2. **AfiliacionIVA** en catálogo cerrado (GEN, PEQ, EXE y códigos de agro/electrónico pendientes) y compatibilidad tipo x afiliación (2.5.6, p.25).
3. **Matriz de impuestos por tipo** (2.4.6, p.23): ningún IVA en FPEQ, FCAP, NABN, RDON, RECI; IVA permitido en FACT, FCAM, FESP, NCRE, NDEB.
4. **Cálculo IVA**: MontoGravable = round2((P−D)/1.12) y MontoImpuesto = round2(MontoGravable × 0.12), tolerancia de 0.01 (4.3).
5. **Precio** = Cantidad × PrecioUnitario (±0.01); **Descuento** ≤ Precio.
6. **Exportación**: `Exp` solo en tipos permitidos; complemento obligatorio con `Exp`; INCOTERM de la lista; IDReceptor CF; UG = 2; frase 4/1 escenario 1.
7. **NC/ND**: un único origen; origen FACT o FCAM (o régimen antiguo); NIT y receptor iguales; `Exp` espejo del origen; fecha de origen igual a la de SAT; dentro del plazo de dos meses.
8. **Anulación**: UUID propio, fecha, motivo y firma; no anular si hay NC o ND vigentes; plazo de cuatro años.
9. **Fecha de emisión** a ≤ 5 días de la certificación (2.2.1), relevante para contingencia y reenvíos.
10. **Espectáculos**: cantidad = 1 y precio igual a precio de admisión (2.3.0.2 y 2.3.0.3, p.21-22). Solo si el paquete los soporta.

## 11. Brechas de TT frente a R (resumen para la spec)

- **Frases**: `FelXmlBuilder.php:41-45` emite **una sola** `Frase` con `TipoFrase` y `CodigoEscenario` de configuración (por defecto 1/1). No hay matriz por tipo ni régimen. FPEQ, FCAP, agente de retención, exento, exportación y agro quedan mal.
- **IVA fijo**: `calculate()` aplica 12 % a todos los ítems (`FelXmlBuilder.php:94-119`). No hay exento, ni régimen simplificado, ni matriz de impuestos.
- **Floats**: el cálculo usa `round()` sobre floats. S exige bcmath (S línea 41). Incumplimiento de la propia spec.
- **AfiliacionIVA**: default `GEN` (`FiscalSettingsService.php:61`); no valida valores ni tipo.
- **Anulación**: estructura 0.1.0 razonable. Falta validar nombres de atributos contra R (`FechaAnulacion`, `NITEmisorDocumentoAnular`).
- **Correlativo**: `Correlativo-Interno` solo en FCAM (`FelXmlBuilder.php:58-61`). Nombre no coincide con ejemplos.
- **FCAM abono**: solo `MontoAbono` (`FelXmlBuilder.php:245`). C muestra `NumeroAbono` y `FechaVencimiento`. R 3.5 (p.84) no añade validaciones fuera del XSD. Certeza media.
- **Tipos fuera de alcance**: NCRE, NDEB, NABN, FESP, RECI (`FiscalSettingsService.php:40`, `UPCOMING_TYPES`). Sin `ReferenciasNota`, `Exp`, contingencia.

## 12. Decisiones recomendadas para la spec

1. **Frases como datos**: tabla `tipo_documento x régimen x operación -> frases` derivada de R 2.6 (matriz 1.2), en catálogo versionado (no en código). Una frase fija no es válida.
2. **AfiliacionIVA cerrado**: `GEN`, `PEQ`, `EXE` como mínimo. Rechazar `GN`. Códigos de agro y régimen electrónico, pendientes (ver dudas).
3. **Cálculo de IVA** según R 2.7 (MontoGravable = round2(base/1.12); IVA = round2(MG × 0.12); exento = unidad 2 con IVA 0; simplificado = sin IVA). Sin floats: bcmath como exige S.
4. **Tipos del primer alcance**: FACT y FCAM (con 1/1 o 1/2 o 1/3, 2/1 si es agente, 4/x exento, 4/1 exportación). FPEQ y FCAP solo tras confirmar la matriz de IVA (ver dudas).
5. **Anulación**: `GTAnulacionDocumento` 0.1.0 `Version="0.1"`, firmada con `es_anulacion=S` por el servicio de firma de Infile. No enviar sin firma (contradice R 4.6.6). Validar NC/ND vigentes antes de enviar.
6. **Contingencia**: fuera de la primera entrega. Si se hace, en spec propia con `NumeroAcceso` (9 dígitos aleatorios), aviso a SAT y reenvío dentro del plazo de 2.2.1.
7. **NC/ND**: fase propia. Requiere origen FACT o FCAM certificado, `ReferenciasNota`, `Exp` espejo, plazo de dos meses y `MotivoAjuste`. Confirmar la frase 1 antes de implementar.
8. **Correlativo interno**: campo propio con unicidad por `company_id`, tipo y serie, asignado en la misma transacción de la venta. Enviarlo también como identificador de idempotencia del certificador (M p.6-7).
9. **Exportación**: solo FACT y FCAM en el primer alcance; complemento con INCOTERM de la lista de R; receptor CF; UG = 2; frase 4/1.
10. **Digifact**: AL cubre el mayor número de tipos. Si se usa, verificar la anulación en pruebas antes de declarar soporte (WK).

## 13. Dudas que solo SAT o Infile pueden resolver

1. Namespace y `Version` exactos de `GTAnulacionDocumento` (0.1.0 o 0.2.0) y nombres de atributos (`FechaAnulacion` o `FechaHoraAnulacion`; `NITEmisor` o `NITEmisorDocumentoAnular`).
2. ¿La anulación exige firma del emisor en el flujo de Infile? ¿Es `es_anulacion="S"` el valor correcto? (RM envía sin firma; TT firma.)
3. Códigos exactos de AfiliacionIVA para agropecuario y régimen electrónico; ¿existe alguna variante `GN`? ¿Es `EXE` el valor para sin afiliación?
4. Frase 1 en NCRE y NDEB: R 1.7.1 dice «no requerida»; SA (v1.7.6) dice «requerida». ¿Qué versión rige hoy?
5. FPEQ y FCAP: R 1.7.1 (matriz 2.4.6) dice **sin IVA**. SA pide un IVA con unidad 2 y monto 0 «verificar con INFILE». ¿Qué acepta la SAT hoy?
6. Ubicación del `NumeroAcceso` en el XML y del marcador de contingencia; plazo práctico para reenviar contingencias frente a la regla de 5 días.
7. Campos, tipos y obligatoriedad del complemento Exportación (XSD); uso y texto asociado a INCOTERM `ZZZ`.
8. `MotivoAjuste`: ¿obligatorio? ¿Valores o longitud? `RegimenAntiguo`: ¿valor literal `Antiguo`? ¿Serie y número son obligatorios con UUID? (SA dice sí por XSD; R solo los valida en régimen antiguo.)
9. Decimales permitidos en Cantidad, PrecioUnitario y montos, y método de redondeo que aplica la SAT (R solo fija tolerancia de 0.01).
10. Versión vigente de las reglas: R 1.7.1 (2021), SA cita 1.7.6 (2023), AL cita «v2.0». Confirmar la vigente en diciembre de 2026 y si hay cambios en frases o en FPEQ.
11. Infile: límites y ambiente de anulación en producción; qué devuelve el servicio si el documento ya está anulado (M p.11 nota 1 dice que informa la fecha).
12. Digifact: anulación real en pruebas (WK no la verificó). Ejemplo oficial FPEQ con `DocType = FACT` (AL §10.3): ¿cuál es el correcto?
13. Significado exacto de «Informa» frente a «Rechaza» en las validaciones de frase (R 2.6.6): ¿el documento se certifica con esas advertencias?
