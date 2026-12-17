# Esquemas XSD de prueba (Infile / SAT Guatemala)

Usados por `tests/Schema/InfileXsdTest.php` para validar el XML que genera `XmlBuilder`.

| Archivo | Qué es | Versión | Origen |
|---|---|---|---|
| `GT_Documento-0.2.0.xsd` | Esquema del documento FEL (`GTDocumento`, `targetNamespace` `http://www.sat.gob.gt/dte/fel/0.2.0`) | 0.2.0 (`xs:schema version="2.0"`; atributo `Version` fijado a `0.1`) | Copia de `tests/Fixtures/sat/GT_Documento-0.2.0.xsd` del repositorio `schoolaid/fel` (MIT, autor schoolaid), en `C:\Users\Public\fel-analisis\schoolaid-fel`. |
| `xmldsig-core-schema.xsd` | Esquema XML Signature (`xmldsig#`), importado por el anterior con `schemaLocation` relativo | 0.1 (W3C) | Copia de `tests/Fixtures/sat/xmldsig-core-schema.xsd` del mismo repositorio. Es un estándar W3C. |

SHA-256:

- `GT_Documento-0.2.0.xsd`: `2CB8B8D7ACFFED5DE259E8A99C06292519CAD72BFC3AD7EA823D0017650C24C4`
- `xmldsig-core-schema.xsd`: `7BE365871D74713A8BDB0937FE08A33441D420F27727D287A620FF9FCB990ECB`

## Licencia y dudas

- El repositorio de origen es MIT. Esa licencia cubre su código, no necesariamente el XSD, que es
  un documento de la SAT. No hay un archivo de licencia separado para estos XSD en el origen.
  Se incluyen para pruebas, como indica la sección de material copiado de `NOTICE`.
- No se ha verificado contra el XSD publicado por la SAT. El origen no indica la fecha ni el sitio
  de descarga. Antes de usar estas pruebas como evidencia de cumplimiento, cotejar los dos archivos
  con la versión oficial vigente.
- Los XSD del repositorio `rodmarzavala/infile-php` no están incluidos: su carpeta `spec/xsd`
  contiene sólo un `.gitkeep`.
- `realsoftgt/realsoft-fel` contiene un `GT_Documento.xsd` de 168 bytes (sólo una cabecera), así
  que no sirve como fuente.

## Defectos o diferencias observadas en el XSD 0.2.0 (no se corrigen)

Se documentan en `tests/Schema/InfileXsdTest.php` y en `docs/DECISIONES-F3.md`.

1. Los patrones de `NITEmisor` e `IDReceptor` terminan en `$` y contienen `^` dentro de la
   alternativa. En XSD esos caracteres son literales, así que ningún NIT pasa. Esos dos errores se
   excluyen en la prueba.
2. `ds:Signature` (`FirmaEmisor`) es obligatoria. El XML sin firmar que genera el driver no la
   incluye, porque la firma la añade Infile. La prueba inserta una firma ficticia mínima.
3. `NombreCorto` no incluye «BEBIDAS NO ALCOHOLICAS», que el driver sí emite.
4. `Items` es obligatorio antes de `Totales`. El driver exige al menos un ítem en todos los tipos (NABN, RECI y RDON
   validan con un ítem sin impuesto).
5. Los complementos (`cfe`, `cfc`, `cex`, `cno`) están dentro de un wildcard `strict`. Sus XSD
   propios no están en el repositorio, así que sus elementos se excluyen de la validación.
