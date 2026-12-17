# techpos/fel-gt

**Licencia:** MIT · **PHP:** 8.2+ · **Laravel:** 11 / 12 · **Versión:** 0.1.0 (sin publicar)

Paquete para Laravel que emite, anula y consulta Documentos Tributarios Electrónicos (DTE) de Guatemala
(FEL, esquema SAT `dte/fel/0.2.0`) a través de certificadores. Ofrece una sola API con dos drivers:
**Infile** y **Digifact**. Sirve tanto para una aplicación con varios emisores como para una con un solo emisor.

La facturación electrónica en Guatemala exige pasar cada documento por un certificador autorizado. Cada
certificador tiene su propio protocolo (XML en Infile, JSON NUC en Digifact). Este paquete concentra el armado
de documentos, los impuestos, los errores y los reintentos en un solo lugar, con un contrato común.

Documentación de diseño: [docs/SPEC.md](docs/SPEC.md). Uso como servicio aparte: [docs/SERVICIO-API.md](docs/SERVICIO-API.md).
Atribuciones: [NOTICE](NOTICE). Cambios: [CHANGELOG.md](CHANGELOG.md).

## Estado de validación

Lea esta sección antes de usar el paquete.

- **No está certificado ni validado** contra los certificadores (Infile, Digifact) por sus autores originales.
  Las rutas de Infile para firma, certificación y proceso unificado siguen **por confirmar**
  (`docs/DECISIONES-F3.md`). La anulación de Digifact (`CancelFelGT`) **no está verificada**.
- Las pruebas unitarias y de feature usan datos ficticios y `Http::fake()`. **No se ejecutan contra red.**
- Las **pruebas de integración son opcionales** (`tests/Integration/`). Solo corren con credenciales propias del
  **ambiente de pruebas** del certificador, en variables `FEL_GT_INTEGRATION_*` (ver [Pruebas](#pruebas)).
  Sin esas variables se omiten.
- **Quien integre el paquete debe validarlo** contra su certificador y con su contador antes de usarlo en
  producción. Los catálogos (frases, regímenes, impuestos) deben verificarse con la documentación vigente.
- **Versión 0.x: la API es inestable.** Los nombres de métodos y argumentos pueden cambiar entre versiones
  menores hasta la 1.0. Cada cambio se registra en el [CHANGELOG](CHANGELOG.md).
- El paquete **no está certificado por la SAT**, no es asesoría fiscal ni contable y no está afiliado a
  Infile ni a Digifact.

## Qué hace y qué no hace

**Hace:**

- Arma documentos con DTO tipados e inmutables (`readonly`) y genera el XML SAT (Infile) o el JSON NUC (Digifact).
- Autentica, certifica, anula y consulta según el driver. Ambos certificadores firman y certifican por su API.
- Maneja catálogos (tipos de DTE, frases, regímenes, impuestos, tipos de identificación) y cálculo de impuestos
  con aritmética decimal (`bcmath`, nunca `float`).
- Valida NIT y CUI en formato.
- Devuelve errores tipados, reintenta solo lo seguro y usa una clave de idempotencia para no duplicar DTE.
- Puede usarse con **varios emisores** (modo `multi`) o con **un solo emisor** configurado por `.env` (modo `single`).

**No hace:**

- No tiene base de datos, migraciones, colas ni rutas HTTP. La aplicación decide cómo persistir y encolar.
- No guarda XML ni PDF, no genera representación gráfica y no lleva libro de IVA ni contabilidad.
- No firma localmente con certificado propio; la firma la hace el certificador.
- No incluye interfaz de usuario.
- No consulta NIT ni CUI en el certificador (no implementado en ningún driver).

## Instalación

**Requisitos:** PHP 8.2 o superior, extensiones `bcmath`, `dom` y `json`, Laravel 11, 12 o 13 (probado con 11.57, 12.77 y 13.48; Laravel 13 exige PHP 8.3 o superior).

El paquete todavía no está publicado en Packagist. Cuando se publique:

```bash
composer require techpos/fel-gt
php artisan vendor:publish --tag=fel-gt-config
```

La configuración publicada define los valores por defecto: driver, modo de emisor, URLs base por ambiente,
rutas, timeouts, reintentos, flujo de Infile, caché de tokens y canal de log. **Ningún secreto viene de
fábrica:** los valores sensibles solo llegan por llamada o por las variables del modo `single`.

## Modos de configuración

El modo se elige con `fel-gt.mode` (variable `FEL_GT_MODE`). Por defecto es `multi`.

### Modo `multi` (por defecto): emisores leídos por la aplicación

No hay emisor global. La aplicación entrega el emisor y las credenciales en cada llamada, o registra un
resolver que los obtiene por clave (por ejemplo, el id de la empresa, desde su propia base de datos):

```php
use TechPos\FelGt\Data\DigifactCredentials;
use TechPos\FelGt\Enums\Environment;
use TechPos\FelGt\Facades\FelGt;

// Al arrancar la aplicación (por ejemplo, en un service provider). Datos ficticios.
FelGt::resolveIssuerUsing(function (string $companyId): array {
    $company = Company::findOrFail($companyId);

    return [$company->felIssuer(), $company->felCredentials()]; // Issuer + Credentials
});

// Al facturar. Las credenciales pueden traer baseUrl y paths leídos de la base de datos.
$resolved = FelGt::resolveIssuer((string) $company->id);
$driver = FelGt::driver($resolved->credentials->driver());

$result = $driver->issue($document, $resolved->credentials); // $document lleva $resolved->issuer
```

También puede pasarse el par directamente, sin resolver:

```php
$credentials = new DigifactCredentials(
    taxId: '1234567-9',
    user: 'usuario_ficticio',
    password: 'clave_ficticia_no_real',
    environment: Environment::Test,
    baseUrl: 'https://testnucgt.digifact.com/api/',   // opcional
    paths: ['certify' => '/v2/transform/nuc_json'],   // opcional
);
```

**URLs completas por operación (Infile).** El firmador y el certificador de Infile pueden estar en hosts
distintos. `InfileCredentials` acepta `urls`, un mapa `unified`, `sign`, `certify`, `void` → URL completa, que tiene
prioridad sobre `baseUrl` + `paths` (lo que no se indique cae a ellos). Se validan igual que la URL base: https
(http solo en pruebas hacia `localhost` o `.invalid`) y sin credenciales embebidas.

```php
$credentials = new InfileCredentials(
    user: $user, signingKey: $signingKey, apiKey: $apiKey, identifier: $identifier,
    environment: Environment::Test,
    urls: [
        'sign' => 'https://firmador.example.com/firma',
        'certify' => 'https://certificador.example.com/fel/certificacion/v2',
        'void' => 'https://certificador.example.com/fel/anulacion/v2/dte/',
    ],
);
```

### Modo `single`: un solo emisor desde `.env`

Para una aplicación con un solo emisor. Se activa con `FEL_GT_MODE=single` y las variables `FEL_GT_SINGLE_*`.
Todas son opcionales en el archivo; si falta un campo obligatorio, el paquete falla al usarlo y **nombra el
campo, nunca su valor**. La clave del emisor que se pase en `resolveIssuer()` se ignora, porque solo hay un emisor.

```dotenv
FEL_GT_MODE=single
FEL_GT_SINGLE_DRIVER=infile                 # infile | digifact
FEL_GT_SINGLE_ENVIRONMENT=pruebas           # pruebas | produccion (vacío = pruebas)
FEL_GT_SINGLE_NIT=1234567-9                 # datos ficticios
FEL_GT_SINGLE_LEGAL_NAME="EMISOR FICTICIO SOCIEDAD ANONIMA"
FEL_GT_SINGLE_TRADE_NAME="EMISOR FICTICIO"
FEL_GT_SINGLE_ESTABLISHMENT_CODE=1
FEL_GT_SINGLE_VAT_AFFILIATION=GEN           # GEN | PEQ | EXE
FEL_GT_SINGLE_ADDRESS_LINE="Calle ficticia 1-23"
FEL_GT_SINGLE_ADDRESS_MUNICIPALITY="Municipio ficticio"
FEL_GT_SINGLE_ADDRESS_DEPARTMENT="Departamento ficticio"
FEL_GT_SINGLE_ADDRESS_POSTAL_CODE=01001
FEL_GT_SINGLE_EMAIL=                        # opcional: copia del DTE
FEL_GT_SINGLE_BASE_URL=                     # opcional: sustituye la URL del ambiente
# Infile:
FEL_GT_SINGLE_USER=
FEL_GT_SINGLE_SIGNING_KEY=
FEL_GT_SINGLE_API_KEY=
FEL_GT_SINGLE_IDENTIFIER=
# Digifact:
FEL_GT_SINGLE_PASSWORD=
```

```php
use TechPos\FelGt\Facades\FelGt;

$resolved = FelGt::resolveIssuer('unico');        // la clave se ignora en modo single
$driver = FelGt::driver($resolved->credentials->driver());

$result = $driver->issue($document, $resolved->credentials);
```

Con el modo `single` las credenciales quedan en `.env`. Tenga en cuenta que `.env` es un archivo sensible:
no debe versionarse ni copiarse a logs.

## Uso rápido

Emitir una factura (FACT) con Infile:

```php
use TechPos\FelGt\Facades\FelGt;

$result = FelGt::driver('infile')->issue($document, $credentials);

$result->uuid;         // autorización del certificador
$result->series;
$result->number;
$result->certifiedXml; // XML certificado decodificado (para libros de IVA)
```

Infile: si una respuesta exitosa no trae `xml_certificado`, el driver lanza `InvalidResponseException` (el
documento pudo quedar certificado: consultarlo antes de reintentar). Digifact siempre entrega el XML al certificar
(`FORMAT=XML`); sin XML la respuesta se trata como rechazo. `FakeProvider` devuelve un XML certificado ficticio con
`dte:Totales/dte:GranTotal`, `TotalImpuesto NombreCorto="IVA"`, certificación y firma ficticias.

**Redondeo.** Por defecto (`FEL_GT_ROUNDING=per_line`) cada línea se redondea a 2 decimales
(`MontoGravable = round((P−D)/1.12, 2)`, `MontoImpuesto = round(MontoGravable × 0.12, 2)`) y los totales suman las
líneas ya redondeadas; dos líneas de 1.00 con IVA incluido dan IVA 0.22 y una línea de 122.00 da 13.07. Con
`per_document` las líneas conservan 6 decimales y solo los totales se redondean (ver `docs/DECISIONES-F2.md`). Se
admiten ítems exentos (unidad gravable 2) en Infile y precios sin IVA incluido (`PricePolicy::VatExcluded`) en ambos
drivers; Digifact todavía no soporta ítems exentos.

Anular un documento (Infile necesita los datos del DTE original):

```php
use TechPos\FelGt\Data\VoidRequest;

$result = FelGt::driver('infile')->void(
    new VoidRequest(
        uuid: $uuid,
        reason: 'Error en el monto',
        date: now('America/Guatemala'),
        issuerTaxId: '1234567-9',
        receiverId: '7654321-8',
        originIssuedAt: $originalIssuedAt,
        identifier: 'ANUL-EMPRESA-7-DOC-15', // opcional: idempotencia propia; por defecto ANUL-{uuid} (Infile)
    ),
    $credentials,
);

$result->uuid;     // UUID del documento original
$result->voidUuid; // UUID/autorización de la anulación que devuelve el certificador (null si no lo trae)
```

Consultar el estado (Digifact; Infile no ofrece consulta por UUID):

```php
$status = FelGt::driver('digifact')->find($uuid, $credentials);

$status->state; // Certified, Voided, NotFound o Pending
```

## Tipos de documento por driver

Estado real según el código de los drivers (`supports()`). **Soportado** significa que el driver arma el documento
y lo envía; las rutas y el formato de respuesta siguen por confirmar con las credenciales de pruebas de cada
certificador.

| Tipo | Código | Infile | Digifact |
|---|---|---|---|
| Factura | FACT | Soportado | Soportado |
| Factura cambiaria | FCAM | Soportado (complemento `Cambiaria`) | Soportado (abonos en `AditionalData` `FCAMB`) |
| Factura pequeño contribuyente | FPEQ | Soportado (sin impuesto; frase 3/1) | Soportado (sin impuesto; frase 3/1) |
| Pequeño contribuyente cambiaria | FCAP | Soportado (sin impuesto; frase 3/1; complemento `Cambiaria`) | No soportado |
| Factura especial | FESP | Soportado (complemento `Especial`) | Soportado (complemento `Especial`; sin frases) |
| Nota de abono | NABN | Soportado (ítems sin impuesto; validado contra XSD) | Soportado (ítems sin impuesto; por confirmar; validado contra NUCSchema) |
| Nota de crédito | NCRE | Soportado (referencia a la nota) | Soportado (referencia a la nota) |
| Nota de débito | NDEB | Soportado (referencia a la nota) | Soportado (referencia a la nota) |
| Recibo | RECI | Soportado (frase 4/x; ítems sin impuesto; validado contra XSD) | Soportado (frase 4/x; ítems sin impuesto; por confirmar; validado contra NUCSchema) |
| Recibo por donación | RDON | Soportado (frase 4/4; ítems sin impuesto; validado contra XSD), sin `TipoPersoneria` (ver limitaciones) | No soportado |
| Exportación (complemento, no es tipo) | FEXP | Complemento `Exportacion` sobre FACT y FCAM | No soportado |

Las notas de crédito y débito exigen la referencia al documento afectado (UUID, serie, número, fecha y motivo).
Los ítems sin impuesto (`Item` con `withoutTax`) solo se admiten en FPEQ, FCAP, NABN, RECI y RDON.
Todos los tipos exigen al menos un ítem: el XSD de la SAT y `NUCSchema.json` de Digifact lo exigen. El total
se calcula siempre desde los ítems (no hay total informado sin ítems).

## Estado actual y limitaciones conocidas

- **Rutas de Infile por confirmar:** firma, certificación y proceso unificado (y el cuerpo del unificado) son
  marcadores hasta probarlos con credenciales de pruebas. Infile no tiene consulta por UUID (`find()` lanza
  `UnsupportedOperationException`); `checkCredentials()` no contacta al certificador.
- **Digifact:** las URLs y rutas vienen de la documentación oficial (`config/fel-gt.php`). La anulación
  (`CancelFelGT`) **no está verificada**: en las pruebas de referencia devolvió código 9019 con las formas probadas.
  El estado `Voided` no se lee de `GetDocument`. En producción la certificación exige firma electrónica del emisor,
  que el driver todavía no realiza (`docs/DECISIONES-F4.md`).
- **Contingencia no implementada:** no hay flujo de contingencia ni de `NumeroAcceso`.
- **Redondeo:** por defecto por línea a 2 decimales (como la SAT y el emisor actual de TechPOS); el modo
  `per_document` (6 decimales por línea) sigue disponible. Verificar con el contador de cada consumidor.
- **Sin XSD oficial:** el XML de Infile no se valida contra XSD. Los namespaces de los complementos y de
  `GTAnulacionDocumento` están por verificar.
- **RDON sin `TipoPersoneria`:** la regla exige ese dato y el DTO no lo tiene. Pendiente de decisión.
- **Frases:** se validan las requeridas, las restricciones explícitas y la 4/1 de exportación. Las opcionales no se
  rechazan; si el certificador las rechaza, habrá que cambiarlo.
- **Consulta de NIT y CUI:** no implementada en ningún driver.

## Pruebas

- **Unitarias y de feature** (`tests/Unit`): PHPUnit y Testbench, sin red y sin credenciales.
- **Integración opcional** (`tests/Integration`): emiten una FACT de prueba y la anulan en el ambiente de pruebas
  del certificador. Se omiten si falta alguna variable. Variables de Infile:

  | Variable | Uso |
  |---|---|
  | `FEL_GT_INTEGRATION_INFILE_BASE_URL` | URL base del ambiente de pruebas |
  | `FEL_GT_INTEGRATION_INFILE_NIT` | NIT del emisor de prueba |
  | `FEL_GT_INTEGRATION_INFILE_USER`, `_SIGNING_KEY`, `_API_KEY`, `_IDENTIFIER` | Credenciales de pruebas |
  | `FEL_GT_INTEGRATION_INFILE_PATH_UNIFIED`, `_PATH_SIGN` | Rutas por confirmar |

  Variables de Digifact: `FEL_GT_INTEGRATION_DIGIFACT_NIT`, `_USER`, `_PASSWORD` y, opcional,
  `FEL_GT_INTEGRATION_DIGIFACT_BASE_URL`. Opcional para ambos: `FEL_GT_INTEGRATION_ISSUER_NAME` (razón social
  registrada en el certificador para ese NIT).

Las variables se exportan en el entorno de la shell; nunca se guardan en el repositorio.

```bash
vendor/bin/phpunit                       # unitarias; las de integración se omiten sin variables
vendor/bin/phpunit --testsuite=Unit      # solo unitarias
```

- **Validación contra el esquema oficial NUC** (`tests/Schema`, suite `Schema`): valida el JSON que genera el
  driver Digifact contra `NUCSchema.json`. El esquema no viene en el repositorio. Descárguelo de
  <https://documentacion.digifact.com/gt/nuc/esquemas> y apunte la variable `FEL_GT_NUC_SCHEMA_JSON` a él. Sin
  la variable, o si el archivo no existe, la suite se omite.

```bash
FEL_GT_NUC_SCHEMA_JSON=/ruta/a/NUCSchema.json vendor/bin/phpunit --testsuite=Schema   # Git Bash
$env:FEL_GT_NUC_SCHEMA_JSON='C:\ruta\a\NUCSchema.json'; vendor/bin/phpunit --testsuite=Schema   # PowerShell
```

- **Validación del XML de Infile contra el XSD GT_Documento 0.2.0** (`tests/Schema/InfileXsdTest.php`, suite
  `Schema`): no necesita variables. Genera un XML de cada tipo soportado (FACT, FCAM, FPEQ, FCAP, FESP, NCRE, NDEB,
  NABN, RECI, RDON, exportación, exento y USD) y lo valida con `DOMDocument::schemaValidate`. El XSD está en
  `tests/Fixtures/xsd` con su origen y licencia en el README de esa carpeta. Excluye tres grupos de errores: los
  patrones de NIT del XSD copiado, la firma `ds:Signature` (la añade Infile) y los complementos, cuyos XSD no están
  en el repositorio. Los hallazgos que quedan se fijan en la prueba correspondiente y se listan en
  `docs/DECISIONES-F3.md`.

- **Escenarios de error de Infile** (`tests/Unit/Drivers/Infile/InfileCatalogoErroresTest.php`): simulan con
  `Http::fake` los códigos ERROR_401 a ERROR_602 de un catálogo de referencia y comprueban el mapeo a excepciones
  tipadas, la política de reintentos (mismo `Identificador` en cada intento) y que los secretos no aparecen en los
  mensajes. Los casos que el driver aún no distingue aparecen como incompletos, con su motivo.

- **Herramientas de terceros** (FEL Studio, FelFake de `rodmarzavala/infile-php`): no se incluyen como dependencia.
  Se revisaron como referencia; ver `docs/DECISIONES-F3.md`.

## Arquitectura

Núcleo agnóstico (DTO, enums, catálogos, validadores, impuestos) y drivers que implementan `Provider`. El núcleo
no conoce HTTP.

```
 Aplicación
     |
     v
 FelGt (manager) ---- modo multi: resolver por clave | modo single: ConfigIssuerResolver (.env)
     |
     v
 Driver (Provider)  -- Builder del driver (XML para Infile, JSON NUC para Digifact)
     |
     v
 Cliente HTTP (Illuminate\Http\Client) --> API del certificador (pruebas | producción)
```

## Seguridad y privacidad

- **Logs:** nunca se registran credenciales, tokens, contraseñas, XML o JSON completos, ni NIT, CUI o correos de
  receptores. Se registra driver, operación, tipo de documento y UUID de autorización. Un `Redactor` central
  enmascara cabeceras y campos conocidos.
- **Credenciales:** los DTO de credenciales ocultan sus valores en `var_dump` y en la serialización. Los errores de
  configuración nombran los campos, no sus valores.
- **Repositorio y ejemplos:** no se suben credenciales, XML reales, firmas ni datos de contribuyentes. Las fixtures
  usan datos ficticios.
- **Límite:** el paquete reduce el riesgo de exponer secretos, pero la aplicación que lo usa es responsable de
  guardarlos y protegerlos (base de datos cifrada o `.env` fuera del control de versiones).

Para reportar una vulnerabilidad, siga [SECURITY.md](SECURITY.md).

## Cómo contribuir

Lea [CONTRIBUTING.md](CONTRIBUTING.md) y [docs/SPEC.md](docs/SPEC.md) antes de proponer cambios. Todo cambio
lleva pruebas, sin red ni credenciales reales.

## Licencia

Distribuido bajo la [licencia MIT](LICENSE).

## Agradecimientos

Este paquete es una implementación propia. Su diseño se informó estudiando la **lógica** de estos proyectos MIT de
código abierto; se reescribió con otra estructura y no se copió código literal:

- **schoolaid/fel**: autor schoolaid. https://github.com/schoolaid/fel
- **rodmarzavala/infile-php**: autor Rodmar Zavala. https://github.com/rodmarzavala/infile-php
- **aalonzolu/digifact**: autor AALONZOLU. https://github.com/aalonzolu/digifact
- **waguilar33/kakaw**: autor Will Aguilar. https://github.com/Waguilar33/kakaw

El detalle de atribución está en [NOTICE](NOTICE).

## Descargo

- Este paquete **no es asesoría fiscal ni contable**. La responsabilidad sobre la emisión de documentos recae en
  quien lo usa, según su contrato con el certificador y las normas vigentes de la SAT.
- El paquete **no está certificado por la SAT** ni validado por sus autores originales contra los certificadores.
- El proyecto **no está afiliado, respaldado ni avalado** por Infile ni por Digifact. Sus nombres se usan solo
  para identificar los certificadores compatibles.
- Verifique catálogos, esquemas y reglas en la documentación oficial vigente antes de usarlos en producción.
