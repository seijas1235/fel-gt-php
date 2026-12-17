# Catálogo de ejemplos XML FEL de INFILE (estructura, sin datos reales)

Fuente: carpeta `EJEMPLOS XML FEL 1.5.3` (46 XML) y su subcarpeta `EJEMPLOS XML FEL 1.5.4` (3 XML) del paquete de documentación de INFILE. Se catalogan solo nombres de elementos, atributos, códigos y tipos. No se copian NIT, nombres, direcciones, correos, UUID ni montos.

Método: lectura de estructura con análisis tolerante (expresiones regulares sobre etiquetas). Hay 23 archivos que el parser estricto de .NET no puede cargar (ver capítulo 7 y 8), así que su estructura se infiere de las etiquetas y no de un árbol XML validado.

Convenciones usadas:
- `UG` = `CodigoUnidadGravable`: 1 = afecto (gravable), 2 = exento. Es la convención habitual de SAT Guatemala; los ejemplos la usan así en todos los casos.
- `Frase` = `TipoFrase/CodigoEscenario`, tal como aparecen en el ejemplo.
- Namespace `dte` = `http://www.sat.gob.gt/dte/fel/0.2.0` salvo que se indique 0.1.0.

---

## 1. Tabla de archivos de ejemplo

Nota: el atributo `Version` del nodo raíz `GTDocumento` es 0.1 en casi todos; 0.4 en 3 archivos. En `GTAnulacionDocumento` es siempre 0.1. Los nombres de archivo traen caracteres corruptos en algunos casos (aparecen como `ANULACIa╠ÇN`, `PEQUEõ╗ñ`, etc.); se reportan con el nombre legible.

| Archivo | Tipo | Moneda | Version | Namespace dte | Afecto / exento (UG) | Complementos | Frases (Tipo/Escenario) | Observaciones |
|---|---|---|---|---|---|---|---|---|
| ANULACIÓN.xml (y su duplicado con nombre corrupto, mismo tamaño) | Anulación | n/a | 0.1 | 0.1.0 | n/a | ninguno | n/a | Posible duplicado |
| EJEMPLO XML ANULACION.xml | Anulación | n/a | 0.1 | 0.1.0 | n/a | ninguno | n/a | Ver capítulo 5 |
| CONTINGENCIA.xml | FACT | GTQ | 0.1 | 0.2.0 | 1 | ninguno | 1/1, 2/1 | Trae `NumeroAcceso`. Ver capítulo 6 |
| Ejemplo Bebidas No Alcoholicas.xml | FACT | GTQ | 0.1 | 0.2.0 | 1 | ninguno | 1/1 | Impuesto especial por unidad (bebidas) |
| FACT Ejemplo Bebidas Alcoholicas .xml | FACT | GTQ | 0.1 | 0.2.0 | 1 | ninguno | 1/1 | Impuesto especial por unidad (alcohol) |
| EJEMPLO PEQUEÑO CONTRIBUYENTE.xml | FPEQ | GTQ | 0.1 | 0.2.0 | sin UG | ninguno | 3/1 | Emisor `AfiliacionIVA=PEQ`. No carga en parser estricto |
| FACT DOLARES EXENTA.xml | FACT | USD | 0.1 | 0.2.0 | 2 | ninguno | 1/1, 4/10 | No carga en parser estricto |
| FACT QUETZALES AFECTA.xml | FACT | GTQ | 0.1 | 0.2.0 | 1 | ninguno | 1/1 | No carga en parser estricto |
| FACT EXPORTACION DOLARES EXENTA.xml | FACT | USD | 0.1 | 0.2.0 | 2 | Exportacion | 1/1, 4/1 | `Exp=SI`, INCOTERM. No carga en parser estricto |
| FACT EXPORTACION QUETZALES EXENTO.xml | FACT | GTQ | 0.1 | 0.2.0 | 2 | Exportacion | 1/1, 4/1 | Igual que el anterior en GTQ. No carga en parser estricto |
| FACTURA_EXPORTACIÓN.xml | FACT | GTQ | 0.1 | 0.2.0 | 2 | Exportacion | 1/1, 2/1, 4/1 | INCOTERM con valor de prueba |
| FACT TARIFA PORTUARIA .xml | FACT | GTQ | 0.1 | 0.2.0 | 1 (+ "TARIFA PORTUARIA") | ninguno | 1/1 | Segundo impuesto por cantidad |
| FACT TARIFA PORTUARIA DOLARES.xml | FACT | USD | 0.1 | 0.2.0 | 1 (+ "TARIFA PORTUARIA") | ninguno | 1/1 | Igual en USD |
| FACTURA.xml | FACT | GTQ | 0.1 | 0.2.0 | 1 | ninguno | 1/1 | Factura básica con adenda |
| FACTURA - FRASE 1-3 ISR.xml | FACT | GTQ | 0.1 | 0.2.0 | 1 | ninguno | 1/1, 1/3 | Frase 1/3 con `FechaResolucion` y `NumeroResolucion` |
| FACT_TIMBRE_PRENSA.xml | FACT | GTQ | 0.1 | 0.2.0 | 1 (+ "TIMBRE DE PRENSA") | ninguno | 1/1, 2/1 | Impuesto de timbre de prensa |
| FACTURA_TIMBRE_PRENSA.xml | FCAM | GTQ | 0.4 | 0.1.0 | 1 (+ "TIMBRE DE PRENSA") | Cambiaria (IDComplemento=FCAM) | 1/1, 2/1 | Versión 0.4 y namespace 0.1.0 |
| FACTURA ESPECIAL.xml | FESP | GTQ | 0.1 | 0.2.0 | 1 | Especial, RetencionesFacturaEspecial | ninguna | Receptor con `TipoEspecial` |
| FESP QUETZALES.xml | FESP | GTQ | 0.1 | 0.2.0 | 1 | Retenciones (complemento con nombre TEXT) | 5/1 | No carga en parser estricto |
| FESP DOLARES.xml | FESP | USD | 0.1 | 0.2.0 | 1 | Retenciones (TEXT) | 5/1 | No carga en parser estricto |
| FESP EXENTA 1.5.4.xml (1.5.4) | FESP | GTQ | 0.1 | 0.2.0 | 2 | Retenciones (TEXT) | 5/1, 4/11 | Ver capítulo 7 |
| FACTURA_CAMBIARIA.xml | FCAM | GTQ | 0.1 | 0.2.0 | 1 | Cambiaria (AbonosFacturaCambiaria) | 1/1, 2/1 | Abonos con fecha, monto y número |
| FCAM QUETZALES AFECTA.xml | FCAM | GTQ | 0.1 | 0.2.0 | 1 | Cambiaria (TEXT) | 1/1 | No carga en parser estricto |
| FCAM DOLARES EXENTA.xml | FCAM | USD | 0.1 | 0.2.0 | 2 | Cambiaria (TEXT) | 1/1, 4/10 | No carga en parser estricto |
| FCAM EXPORTACION DOLARES EXENTA.xml | FCAM | USD | 0.1 | 0.2.0 | 2 | Cambiaria (TEXT) + Exportacion | 1/1, 4/1 | No carga en parser estricto |
| FCAM EXPORTACION QUETZALES EXENTO.xml | FCAM | GTQ | 0.1 | 0.2.0 | 2 | Cambiaria (TEXT) + Exportacion | 1/1, 4/1 | No carga en parser estricto |
| XML Con adenda correlativo interno.xml | FCAM | GTQ | 0.1 | 0.2.0 | 1 | Cambiaria (URI cambiaria.xsd) | 1/1 | Adenda con `CorrelativoInterno`. Trae bloque `Signature` |
| XML FACTURA CAMBIARIA PEQUEÑO CONTRIBUYENTE.xml | FCAP | GTQ | 0.1 | 0.2.0 | sin UG | ComplementoCambiaria (URI relativa #) | 3/1 | Factura cambiaria de pequeño contribuyente |
| XML FACT EXPORTACION CON ADENDAS.xml | FCAM | GTQ | 0.1 | 0.2.0 | 2 | Exportacion (text) | 1/1, 4/1 | `AfiliacionIVA=GN`. Adenda con orden y fecha |
| XML CON ADENDA NIT EXTRANJERO.xml | FACT | USD | 0.4 | 0.1.0 | 1 | ninguno | 1/1, 2/1 | Trae `Certificacion`. Adenda `CORRELATIVO_INTERNO`. No carga en parser estricto |
| XML CON IMPUESTO INGUAT.xml | FACT | GTQ | 0.4 | 0.1.0 | 1 (+ "TURISMO HOSPEDAJE") | ninguno | 1/1, 2/1 | Impuesto de turismo. No carga en parser estricto |
| XML PETROLEO COMPLETO.xml | FACT | GTQ | 0.1 | 0.2.0 | 1, 2, 4 y 9 en un mismo documento | ninguno | 1/1 | Varias UG e impuesto por cantidad (combustibles). No carga en parser estricto |
| Ejemplo Cobro Cuenta Ajena.xml (1.5.4) | FACT | GTQ | 0.1 | 0.2.0 | 1 | CobroXCuentaAjena | 1/1 | Cobro por cuenta ajena |
| NCRE QUETZALES AFECTA.xml | NCRE | GTQ | 0.1 | 0.2.0 | 1 | ReferenciasNota | ninguna | No carga en parser estricto |
| NCRE DOLARES EXENTA.xml | NCRE | USD | 0.1 | 0.2.0 | 2 | Complemento (TEXT) + ReferenciasNota | ninguna | No carga en parser estricto |
| NCRE 1.5.4.xml (1.5.4) | NCRE | GTQ | 0.1 | 0.2.0 | 2 | Notas (URI notas.xsd) + ReferenciasNota | 4/1 | `Exp=SI` |
| NOTA DE CRÉDITO A FACE.xml | NCRE | GTQ | 0.1 | 0.2.0 | 1 | Notas (nombre Notas) + ReferenciasNota con `RegimenAntiguo` | ninguna | Adenda con un elemento `factura` |
| NOTA_CREDITO_FEL_FACE.xml | NCRE | USD | 0.1 | 0.2.0 | 1 | Complemento con atributos vacíos + ReferenciasNota con `RegimenAntiguo` | ninguna | Complemento mal formado (ver capítulo 3) |
| NOTA_CREDITO_TABACO.xml | NCRE | GTQ | 0.1 | 0.2.0 | 1 (+ "TABACO") | Complemento NCRE (URI NCRE) + ReferenciasNota | ninguna | Trae `SAT_Respuesta` embebido. No carga en parser estricto |
| NDEB QUETZALES AFECTA.xml | NDEB | GTQ | 0.1 | 0.2.0 | 1 | ReferenciasNota | ninguna | No carga en parser estricto |
| NDEB DOLARES EXENTA.xml | NDEB | USD | 0.1 | 0.2.0 | 2 | ReferenciasNota (TEXT) | ninguna | No carga en parser estricto |
| NABN QUETZALES.xml | NABN | GTQ | 0.1 | 0.2.0 | n/a | ninguno | ninguna | Sin ítems ni impuestos. No carga en parser estricto |
| NABN DOLARES.xml | NABN | USD | 0.1 | 0.2.0 | n/a | ninguno | ninguna | Sin ítems ni impuestos. No carga en parser estricto |
| RECIBO.xml | RECI | GTQ | 0.1 | 0.2.0 | n/a | ninguno | 4/6 | Adenda con Codigo_cliente y Observaciones |
| XML EJEMPLO DE RECIBO.xml | RECI | GTQ | 0.1 | 0.2.0 | n/a | ninguno | 4/5 | Adenda dentro de DTE (ver capítulo 3). No carga en parser estricto |
| RECIBO DE DONACION.xml | RDON | GTQ | 0.1 | 0.2.0 | n/a | ninguno | 4/4 | Emisor `AfiliacionIVA=EXE` |
| RECIBO_DONACIÓN.xml | RDON | GTQ | 0.1 | 0.2.0 | n/a | ninguno | 4/4 | Con `TipoPersoneria` (código 725) |
| FACTURA_TABACO.xml | FACT | GTQ | 0.1 | 0.2.0 | 1 (+ "TABACO") | ninguno | 1/1 | Trae `SAT_Respuesta` embebido. No carga en parser estricto |
| FESP EXENTA 1.5.4.xml (1.5.4) | FESP | GTQ | 0.1 | 0.2.0 | 2 | Retenciones (TEXT) | 5/1, 4/11 | |
| NCRE 1.5.4.xml (1.5.4) | NCRE | GTQ | 0.1 | 0.2.0 | 2 | Notas | 4/1 | |

Archivos no XML que están en la carpeta y no se analizaron: `DOCUMENTOS DE EJEMPLO FEL 1.5.3.xlsm` (libro de documentos de ejemplo, fuera del alcance de este catálogo) y `EJEMPLOS XML FEL 1.5.3.zip` (copia comprimida de la carpeta).

Resumen de tipos presentes: FACT, FCAM, FCAP, FESP, NCRE, NDEB, NABN, RECI, RDON, FPEQ (1 archivo), anulación (3 archivos), contingencia (1 archivo, marcado como FACT). No hay ejemplos de FEXP como tipo propio: la exportación se modela como FACT o FCAM con el complemento Exportacion.

---

## 2. Elementos observados por tipo de documento

Rutas simplificadas (sin prefijos). `SAT` es el nodo contenedor dentro de `GTDocumento`.

### Todos los DTE (FACT, FCAM, FESP, NCRE, NDEB, NABN, RECI, RDON, FPEQ, FCAP)

Obligatorios observados en prácticamente todos los archivos:
- `GTDocumento/@Version`, `SAT/@ClaseDocumento="dte"`
- `SAT/DTE/DatosEmision/DatosGenerales/@CodigoMoneda`, `@FechaHoraEmision`, `@Tipo`
- `DatosEmision/Emisor/@AfiliacionIVA`, `@CodigoEstablecimiento`, `@NITEmisor`, `@NombreComercial`, `@NombreEmisor` (y `@CorreoEmisor` en la mayoría)
- `Emisor/DireccionEmisor/` con `Direccion`, `CodigoPostal`, `Municipio`, `Departamento`, `Pais`
- `DatosEmision/Receptor/@IDReceptor`, `@NombreReceptor` (y `@CorreoReceptor` en la mayoría; en algunos ejemplos no aparece)
- `Receptor/DireccionReceptor/` con los mismos cinco hijos
- `DatosEmision/Frases/Frase/@TipoFrase`, `@CodigoEscenario` (ausente en FACTURA ESPECIAL y NABN)
- `DatosEmision/Items/Item/@BienOServicio`, `@NumeroLinea`; hijos `Cantidad`, `UnidadMedida`, `Descripcion`, `PrecioUnitario`, `Precio`, `Descuento`, `Total`
- `Item/Impuestos/Impuesto/` con `NombreCorto`, `CodigoUnidadGravable`, `MontoGravable`, `MontoImpuesto` (y `CantidadUnidadesGravables` en impuestos por cantidad)
- `DatosEmision/Totales/GranTotal`, `Totales/TotalImpuestos/TotalImpuesto/@NombreCorto`, `@TotalMontoImpuesto`
- `SAT/Adenda/` (hijos libres, ver capítulo 3)
- Bloque `Signature` (ds): aparece en un solo ejemplo (XML Con adenda correlativo interno). El resto de ejemplos no lo trae; no se puede concluir si la firma va fuera del ejemplo.

Por tipo:
- **FACT / FCAM:** igual que el bloque general. FCAM agrega `Complementos/Complemento` con `AbonosFacturaCambiaria/Abono/` (`NumeroAbono`, `FechaVencimiento`, `MontoAbono`).
- **FESP:** `Receptor/@TipoEspecial`; `Complemento` con `RetencionesFacturaEspecial/` (`RetencionISR`, `RetencionIVA`, `TotalMenosRetenciones`). No trae `Frases` en FACTURA ESPECIAL.
- **NCRE / NDEB:** `Complementos/Complemento/ReferenciasNota/` (ver capítulo 4). Los ítems traen impuestos igual que FACT.
- **NABN:** sin `Items`, sin `Impuestos`, sin `Frases`. Solo emisor, receptor y totales.
- **RECI / RDON:** sin `Items` en el ejemplo; `Frase` con escenario de recibo (4/4, 4/5, 4/6). `RDON` usa `Emisor/@AfiliacionIVA="EXE"`.
- **FPEQ / FCAP:** emisor `AfiliacionIVA="PEQ"`; sin `Impuestos` en el ejemplo FPEQ.

### Complementos (nodo `Complementos/Complemento`)

| `IDComplemento` / `NombreComplemento` | URI usada | Hijos observados |
|---|---|---|
| Exportacion | `http://www.sat.gob.gt/fel/exportacion.xsd` (el ejemplo de exportación 1.5.3 usa namespace cex) | `NombreConsignatarioODestinatario`, `DireccionConsignatarioODestinatario`, `CodigoConsignatarioODestinatario`, `NombreComprador`, `DireccionComprador`, `CodigoComprador`, `OtraReferencia`, `INCOTERM`, `NombreExportador`, `CodigoExportador`. Atributo `Version=1` |
| Cambiaria | `http://www.sat.gob.gt/fel/cambiaria.xsd` | `AbonosFacturaCambiaria` (`Version=1`) con `Abono` |
| Especial | `http://www.sat.gob.gt/fel/especial.xsd` | `RetencionesFacturaEspecial` (`Version=1`) |
| Notas | `http://www.sat.gob.gt/fel/notas.xsd` | `ReferenciasNota` (namespace cno) |
| CobroXCuentaAjena | `http://www.sat.gob.gt/face2/CobroXCuentaAjena/0.1.0` | `ItemCuentaAjena` con `BaseImponible`, `Descripcion`, `FechaDocumento`, `MontoCobroDAI`, `MontoCobroIVA`, `MontoCobroOtros`, `MontoCobroTotal`, `NITtercero`, `NumeroDocumento` |
| ComplementoCambiaria | `#ComplementoCambiaria` (URI relativa, no válida como URI oficial) | `AbonosFacturaCambiaria` |
| FCAM (en TIMBRE_PRENSA) | `#AbonosFacturaCambiaria` (URI relativa) | `AbonosFacturaCambiaria` |
| NCRE (en TABACO) | `NCRE` (URI sin esquema) | `ReferenciasNota` |
| TEXT (placeholder) | `TEXT` | Sin hijos. Aparece en 13 archivos 1.5.3 y en 2 de 1.5.4 |

Varios complementos tienen `IDComplemento`, `NombreComplemento` o URI con valores de prueba (`TEXT`, `text`, `NCRE`, `Notas`, `ComplementoCambiaria`) o vacíos. Ver capítulo 8.

### Impuestos y unidades gravables (valores observados)

| `NombreCorto` | `CodigoUnidadGravable` | Uso observado |
|---|---|---|
| IVA | 1 o 2 | Todo documento afecto (1) o exento (2) |
| BEBIDAS NO ALCOHOLICAS | 1 | Impuesto por cantidad (`CantidadUnidadesGravables`) |
| BEBIDAS ALCOHOLICAS | 1 | Impuesto por cantidad |
| TARIFA PORTUARIA | 1 | Impuesto por cantidad, en GTQ y USD |
| TIMBRE DE PRENSA | 1 | Impuesto por cantidad |
| TABACO | 1 | Impuesto por cantidad (en factura y en nota de crédito) |
| TURISMO HOSPEDAJE | 1 | Impuesto de turismo (archivo con emisor 0.4) |
| PETROLEO | 1, 2, 4 y 9 | Varias unidades gravables en un mismo ítem (archivo PETROLEO COMPLETO) |

Frases observadas (notación Tipo/Escenario, es decir TipoFrase/CodigoEscenario):
- 1/1: régimen general (presente en casi todos los documentos).
- 1/3: régimen especial de ISR, con FechaResolucion y NumeroResolucion (FACTURA - FRASE 1-3 ISR).
- 2/1: documentos cambiarios, timbre de prensa, contingencia y algunos documentos 0.4 (escenario a confirmar con la tabla de SAT).
- 3/1: factura cambiaria de pequeño contribuyente (FCAP) y FPEQ.
- 4/1: exportación (FACT y FCAM de exportación) y nota de crédito 1.5.4.
- 4/4, 4/5, 4/6: recibos y donaciones (RDON, RECI).
- 4/10: documentos exentos en USD (FACT y FCAM). Significado a confirmar.
- 4/11: FESP exenta de 1.5.4.
- 5/1: factura especial (FESP).

---

## 3. Capítulo especial: Adendas

Las adendas están en `GTDocumento/SAT/Adenda` (hermana de `DTE`). Son hijos libres definidos por el emisor. El SAT no valida su contenido en estos ejemplos; sirven para datos internos del emisor.

Hijos observados por archivo (solo nombres):
- `Codigo_cliente`, `Observaciones`: el patrón más común (6 archivos: CONTINGENCIA, FACTURA, FACTURA - FRASE 1-3 ISR, FACTURA_CAMBIARIA, RECIBO y RECIBO_DONACIÓN). `Codigo_cliente` parece código de cliente interno. `Observaciones` es texto libre.
- `Observaciones` solo: en varias facturas de bebidas, tarifa portuaria, timbre, cobro por cuenta ajena y tabaco.
- `CorrelativoInterno` (con prefijo `dte:`): ejemplo "XML Con adenda correlativo interno". Va dentro de `Adenda` y su texto es el número correlativo interno del emisor. Es el ejemplo de correlativo interno que se pidió revisar.
- `CORRELATIVO_INTERNO`: variante en mayúsculas en XML CON ADENDA NIT EXTRANJERO. El archivo tiene un cierre de etiqueta que no coincide (`CORRELATIVO_INTERNO` se cierra como `CORRELATIVO`), por eso no carga en parser estricto.
- `NUMERO_ORDEN`, `FECHA`, `CANTIDAD_ORDEN`, `OBSERVACIONES`: exportación con adenda (XML FACT EXPORTACION CON ADENDAS).
- `factura`: NOTA DE CRÉDITO A FACE, con un valor que parece ser la referencia a la factura de origen (no se detalla).
- `Codigo_socio`, `Numero_episoio`: aparecen dentro de `DTE/Adenda` (no dentro de `SAT/Adenda`) en XML EJEMPLO DE RECIBO. Es una ubicación distinta de la que usan los demás ejemplos. Probablemente sea un error del ejemplo.

Para el correlativo interno, la estructura observada es:

```
dte:SAT
  dte:DTE
    ...
  dte:Adenda
    dte:CorrelativoInterno  (texto: número correlativo)
```

Nota para el diseño: el ejemplo de correlativo está dentro de un documento FCAM con firma. Eso sugiere que la adenda se firma junto con el DTE, aunque el ejemplo no lo confirma de forma explícita.

---

## 4. Capítulo: Notas de crédito (NCRE, NDEB)

Archivos: NCRE QUETZALES AFECTA, NCRE DOLARES EXENTA, NDEB QUETZALES AFECTA, NDEB DOLARES EXENTA, NOTA DE CRÉDITO A FACE, NOTA_CREDITO_FEL_FACE, NOTA_CREDITO_TABACO, NCRE 1.5.4.

Estructura común:
- `DatosGenerales/@Tipo="NCRE"` (o `NDEB` para nota de débito).
- Ítems con `Impuestos` igual que una factura.
- Complemento de referencia al documento de origen:
  - `Complementos/Complemento` con `IDComplemento`/`NombreComplemento` = `Notas` (o `TEXT`, o vacío según el archivo).
  - `ReferenciasNota` con los atributos:
    - `FechaEmisionDocumentoOrigen`
    - `NumeroAutorizacionDocumentoOrigen` (UUID de autorización del documento original)
    - `NumeroDocumentoOrigen`
    - `SerieDocumentoOrigen`
    - `MotivoAjuste` (texto libre: por ejemplo "Descuento", "Devolución de Producto", "DATOS INCORRECTOS" o un texto de muestra)
    - `RegimenAntiguo="Antiguo"` (solo en NOTA DE CRÉDITO A FACE y NOTA_CREDITO_FEL_FACE, para notas que refieren facturas del régimen antiguo)
    - `Version="0.0"`
- En 1.5.4 el complemento `Notas` lleva URI `http://www.sat.gob.gt/fel/notas.xsd` y `ReferenciasNota` va con namespace `cno` (`http://www.sat.gob.gt/face2/ComplementoReferenciaNota/0.1.0`).
- `NCRE 1.5.4` trae `Exp=SI` en `DatosGenerales` y `Frase 4/1`.

Hallazgos:
- En NOTA_CREDITO_FEL_FACE, `Complemento` tiene `IDComplemento`, `NombreComplemento` y `URIComplemento` vacíos. Eso no es válido contra el esquema de complementos.
- En NOTA_CREDITO_TABACO el complemento es `NCRE` con URI `NCRE`, y el documento trae un bloque `SAT_Respuesta` embebido (no es una nota de crédito pura). El archivo tiene espacios antes de la declaración XML.
- Varias notas de 1.5.3 usan `TEXT` como nombre de complemento, no `Notas`. La versión 1.5.4 sí usa `Notas`.
- El `MotivoAjuste` de algunas notas es el texto "DOCUMENTO DE MUESTRA", que es un placeholder.

---

## 5. Capítulo: Anulación

Archivos: ANULACIÓN.xml, ANULACIa╠ÇN.xml (mismo tamaño, probablemente duplicado con nombre corrupto), EJEMPLO XML ANULACION.xml.

Estructura:
- Raíz `GTAnulacionDocumento`, `Version="0.1"`, namespace `http://www.sat.gob.gt/dte/fel/0.1.0`, con `xsi:schemaLocation` a `GT_AnulacionDocumento-0.1.0.xsd`.
- `SAT/AnulacionDTE/@ID="DatosCertificados"`.
- `AnulacionDTE/DatosGenerales` con atributos:
  - `ID="DatosAnulacion"`
  - `FechaEmisionDocumentoAnular` (fecha de emisión del DTE a anular)
  - `FechaHoraAnulacion`
  - `IDReceptor`
  - `MotivoAnulacion` (texto libre)
  - `NITEmisor`
  - `NumeroDocumentoAAnular` (UUID del DTE a anular)
- No se observa bloque `Signature` en los tres ejemplos de anulación. La firma de la anulación no está cubierta por ningún ejemplo.

Hallazgo: los tres archivos usan la versión de esquema 0.1 y el namespace 0.1.0, pero el DTE de los ejemplos de factura usa 0.2.0. Confirmar qué namespace acepta el certificador para anulaciones.

---

## 6. Capítulo: Contingencia

Archivo: CONTINGENCIA.xml.

- Es un DTE `FACT` con `Version="0.1"` y namespace 0.2.0.
- En `DatosGenerales` aparece el atributo `NumeroAcceso` (valor de prueba de 9 dígitos). Ningún otro ejemplo trae `NumeroAcceso`.
- Frases 1/1 y 2/1. La frase 2/1 también aparece en documentos cambiarios y de timbre, así que el ejemplo no permite confirmar que 2/1 signifique contingencia.
- Tiene `Adenda` con `Codigo_cliente` y `Observaciones`.
- No trae bloque `Signature`.

Duda: el ejemplo no muestra cómo se marca el documento como contingencia más allá de `NumeroAcceso`. Tampoco se observa respuesta de certificación ni un ejemplo de contingencia para anulación o nota de crédito.

---

## 7. Diferencias entre 1.5.3 y 1.5.4

Carpeta 1.5.4 (3 archivos):
- Ejemplo Cobro Cuenta Ajena: introduce el complemento `CobroXCuentaAjena` con URI `face2/CobroXCuentaAjena/0.1.0`. No aparece en 1.5.3.
- FESP EXENTA 1.5.4: usa `Frase 4/11` (escenario 11, tipo 4) y `UG=2`. En 1.5.3 no hay frase 4/11 ni FESP exenta en la misma forma.
- NCRE 1.5.4: `Exp=SI` en `DatosGenerales` (indicador de exportación en la nota), `Frase 4/1`, `Notas` con URI `notas.xsd` y `ReferenciasNota` con namespace `cno` (face2). En 1.5.3 el complemento de notas usa `Notas` o `TEXT`.

Diferencias generales observadas:
- Namespaces: 1.5.3 mezcla 0.1.0 y 0.2.0 en el mismo lote (ver tabla). 1.5.4 usa 0.2.0 en los tres archivos.
- Complementos: 1.5.3 tiene muchos complementos con nombre `TEXT` o vacío; 1.5.4 usa nombres y URIs reales.
- Versión del atributo raíz: 0.1 en casi todos, 0.4 en tres archivos de 1.5.3 (timbre, nit extranjero, impuesto INGUAT). No hay ejemplos de 0.4 en 1.5.4.

---

## 8. Elementos o escenarios que NO parecen cubiertos por ningún ejemplo

Sobre la calidad de los ejemplos:
- 23 de los 49 XML no cargan en un parser XML estricto (cierres de etiqueta desalineados, por ejemplo `dte:DatosEmision` que no coincide con el cierre de `dte:DTE` alrededor de la línea 54; declaraciones XML precedidas de espacios; `CORRELATIVO_INTERNO` cerrado como `CORRELATIVO`). Varios ejemplos de contribuyente, NCRE, NDEB, NABN, FCAM y FESP pertenecen a este grupo. Hay que validarlos antes de usarlos como referencia de esquema.
- Hay complementos con `TEXT` como nombre y como URI en 13 archivos 1.5.3 y 2 de 1.5.4, y un complemento de notas con atributos vacíos. No son referencia válida.
- AfiliacionIVA `GN` (en la factura de exportación con adendas) no aparece en otro archivo; los valores usuales son GEN, PEQ y EXE. Confirmar si `GN` es un error.
- INCOTERM `ZZZ` (FACTURA_EXPORTACIÓN) es un valor de prueba. Solo `EXW` aparece en el resto.

Escenarios sin ejemplo válido:
- Anulación de notas de crédito, notas de débito, facturas especiales, recibos o exportaciones. Todos los ejemplos de anulación son de un DTE FACT (solo se observa `NumeroDocumentoAAnular`).
- Anulación con firma (no hay bloque `Signature` en ningún ejemplo de anulación).
- Contingencia con firma, con NCRE o con FESP. Solo hay un ejemplo, de FACT.
- Respuesta de certificación del SAT (`SAT_Respuesta`) como archivo independiente con error. Solo aparece embebida en dos archivos de tabaco, y uno de ellos tiene `CodError` repetido.
- Certificación completa con `NumeroAutorizacion` válido: el único ejemplo es XML CON ADENDA NIT EXTRANJERO, que no carga.
- Factura de exportación en moneda extranjera con `AbonosFacturaCambiaria` (FCAM con Exportacion): existe (FCAM EXPORTACION DOLARES EXENTA) pero no carga en parser estricto.
- Factura de pequeño contribuyente con impuestos o con exportación (solo hay FPEQ sin impuestos y FCAP sin ítems visibles).
- Nota de crédito 1.5.4 con ítems de exportación o con complemento Exportacion.
- Documentos con varios impuestos por ítem de tipo cantidad y exento a la vez: solo PETROLEO, que no carga.
- Recibos (RECI/RDON) con ítems o con impuestos.
- Correlativo interno en otros tipos distintos de FCAM (por ejemplo FACT o NCRE).
- Documentos con firma (`Signature`) distinta del ejemplo de correlativo: en los demás ejemplos no hay firma.
- Escenarios de frase distintos de los listados (por ejemplo 2/x distintos de 2/1, 3/x distintos de 3/1, 4/x distintos de 4/1, 4/4 a 4/11 y 5/x distintos de 5/1).
- Adenda con la misma estructura en 1.5.4: ninguno de los tres ejemplos de 1.5.4 trae un bloque de adenda estructurado, salvo Observaciones en Cobro Cuenta Ajena.

---

## Resumen de hallazgos

- Carpeta con 49 XML: 46 en 1.5.3 y 3 en 1.5.4. Cubre FACT, FCAM, FCAP, FESP, NCRE, NDEB, NABN, RECI, RDON, FPEQ, anulación y contingencia.
- 23 XML no cargan en parser estricto. Hay que validarlos antes de usarlos como referencia de esquema.
- Adendas: el correlativo interno está en `SAT/Adenda/CorrelativoInterno` (un solo ejemplo, con firma). Hay variantes de nombre y ubicación.
- Notas de crédito: `ReferenciasNota` con atributos de origen, `MotivoAjuste` y `RegimenAntiguo` (solo régimen antiguo).
- Anulación: estructura mínima (`GTAnulacionDocumento`, 0.1 / 0.1.0), sin firma en los ejemplos.
- Dudas: significado exacto de las frases 2/1, 4/x y 1/3 según la tabla de SAT; si `GN` en AfiliacionIVA es válido; namespace correcto para anulación; cómo se marca la contingencia más allá de `NumeroAcceso`.
