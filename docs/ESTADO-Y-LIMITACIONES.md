# Estado y limitaciones conocidas

Consulta la [matriz de tipos de DTE](../README.md#tipos-de-documento) para comprobar la compatibilidad de cada certificador.

## INFILE

- Por defecto usa el flujo `separado`, que firma y luego certifica. El flujo `unificado` necesita que
  configures la ruta `unified` que te proporcione INFILE.
- `InfileCredentials::$urls` permite indicar una URL completa para `sign`, `certify`, `void` o `unified`.
  Tiene prioridad sobre la combinación de `baseUrl` y `paths`. Sin una URL base por llamada ni una URL
  específica para `sign`, la firma usa el host del firmador configurado, independiente del certificador.
- Las URLs predeterminadas de certificación y anulación coinciden en los ambientes configurados.
  Antes de probar, confirma con INFILE que el emisor está habilitado en su ambiente de pruebas.
- `checkCredentials()` verifica la configuración local. La consulta de DTE por UUID mediante
  `find()` lanza `UnsupportedOperationException`.
- Para anular un DTE se requieren el UUID original, motivo, NIT del emisor, ID del receptor y fecha de
  emisión del documento original. `VoidRequest::$identifier` permite especificar una referencia propia
  para la anulación. Por defecto se usa `ANUL-{uuid}`.
- En facturas especiales (FESP), indica `TipoEspecial` en los valores del complemento `Especial`.
  El recibo por donación (RDON) se genera sin el atributo `TipoPersoneria`.
- Si la respuesta indica éxito y carece de XML certificado válido, la librería lanza
  `InvalidResponseException`. Consulta el estado del documento con INFILE antes de reintentar.
  La librería conserva el mismo identificador cuando reintenta una solicitud.

## Digifact

- La librería envía NUC JSON. La firma electrónica local del emisor queda fuera del flujo implementado.
  La operación de anulación `CancelFelGT` sigue pendiente de confirmación con un emisor de pruebas.
- La consulta por UUID interpreta documentos certificados y documentos no encontrados.
  Actualmente no identifica el estado de anulación.
- El driver admite IVA afecto e ítems sin impuesto en los tipos habilitados. Rechaza IVA exento,
  otros impuestos, exportación, adenda libre y frases con atributos de resolución.
- Una respuesta de certificación debe incluir un UUID y XML en Base64 para convertirse en un
  `IssueResult` exitoso. La librería rechaza las respuestas que faltan a esos requisitos.

## Validaciones y redondeo

- La librería valida el formato de NIT y CUI. La consulta de contribuyentes y el flujo de contingencia
  quedan fuera de la implementación.
- Las notas de crédito y débito requieren una referencia. El tipo del documento de origen y el plazo
  quedan fuera de la validación local.
- Con `FEL_GT_ROUNDING=per_line`, opción predeterminada, se redondea cada línea a dos decimales
  y se suman las líneas redondeadas. Con `per_document`, las líneas conservan seis decimales y
  se redondean los totales a dos.

## Alcance de las pruebas

Las pruebas unitarias usan datos ficticios y simulan las llamadas HTTP. Las pruebas de esquema
verifican los XML de INFILE y el JSON de Digifact. La suite XML usa una firma ficticia para validar
la estructura y excluye los diagnósticos de patrones de NIT y de esquemas de complementos externos.
La validez de esquema por sí sola no confirma la certificación de un DTE.

Las integraciones son opcionales y requieren las credenciales del ambiente de pruebas del certificador.
Consulta la [guía de esquemas](../tests/Fixtures/xsd/README.md) para preparar los recursos.
