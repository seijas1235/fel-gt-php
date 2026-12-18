# Esquemas oficiales para pruebas

Los XSD de SAT y W3C se incluyen íntegros en esta carpeta, con sus textos de
licencia. Las pruebas de XML de INFILE los leen localmente. El import de XML
Signature del XSD de SAT se resuelve desde el archivo local de W3C.

| Recurso | Versión o formato | Fuente y licencia |
|---|---|---|
| `GT_Documento-0.2.0.xsd` | Namespace `http://www.sat.gob.gt/dte/fel/0.2.0`, `xs:schema version="2.0"` | [Archivo original de SAT](https://github.com/fel-sat-gob-gt/cat/blob/3bbd78064708079cebd5180ba9d6f847d542879b/xsd/GT_Documento-0.2.0.xsd) · [GNU GPL v3](LICENSE-SAT-GPL-3.0.txt). |
| `xmldsig-core-schema.xsd` | XML Signature de febrero de 2002, XSD revisión 1.1 | [Archivo original de W3C](https://www.w3.org/TR/2002/REC-xmldsig-core-20020212/xmldsig-core-schema.xsd) · [W3C Software License de 1998](LICENSE-W3C-1998.html). |
| `NUCSchema.json` | JSON Schema draft-04, documentación NUC Guatemala v2.0.3 | [Digifact](https://documentacion.digifact.com/gt/nuc/esquemas) ofrece la descarga para validación local. La redistribución requiere confirmar sus términos. |

Desde la raíz, ejecute estos comandos para verificar las huellas de SAT y W3C
y preparar también el esquema JSON de Digifact. El paso de descarga usa cURL
de PHP y guarda el NUC en `tests/Fixtures/schemas/`, fuera de Git.

```sh
php tests/Schema/download-schemas.php --nuc
vendor/bin/phpunit --testsuite Schema
```

La integración continua no descarga el NUC; sus pruebas se omiten allí. Sin `--nuc`, el comando solo comprueba los XSD incluidos y puede ejecutarse
sin red. Para probar otra descarga oficial del NUC JSON, apunte
`FEL_GT_NUC_SCHEMA_JSON` a su ruta local. La suite NUC se omite si el archivo
seleccionado está ausente. El XSD de Digifact corresponde a su formato XML.

Consulte [NOTICE](../../../NOTICE) para los avisos de licencia y procedencia.
Las huellas SHA-256 que usa la suite están en el [script de verificación y descarga](../../Schema/download-schemas.php).
