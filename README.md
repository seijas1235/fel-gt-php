# seijas1235/fel-gt-php

Facturación electrónica FEL de Guatemala para Laravel: un solo paquete, una sola API, certificadores Infile y Digifact.

> Esta es la versión **PHP/Laravel** de la familia el-gt. Las versiones para Python y Rust, cuando existan, serán repositorios aparte (el-gt-python, el-gt-rust).

![Licencia MIT](https://img.shields.io/badge/licencia-MIT-blue)
![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777bb4)
![Laravel 11 | 12 | 13](https://img.shields.io/badge/Laravel-11%20%7C%2012%20%7C%2013-ff2d20)
![Estado beta](https://img.shields.io/badge/estado-beta-orange)

[Qué es](#qué-es) · [Instalación](#instalación) · [Inicio rápido](#inicio-rápido) · [Configuración](#configuración) · [Tipos de documento](#tipos-de-documento) · [Errores y pruebas](#manejo-de-errores) · [Documentación](#documentación)

## ¿Qué es?

`seijas1235/fel-gt-php` emite y anula Documentos Tributarios Electrónicos (DTE) de Guatemala (esquema SAT
`dte/fel/0.2.0`) a través de los certificadores **Infile** y **Digifact**, con un contrato común. Atiende a una
aplicación con muchos emisores o con uno solo. No usa base de datos ni define rutas: se integra dentro de tu
aplicación Laravel, no es una API aparte.

## Características

- Una API para dos certificadores: cambia de driver sin reescribir tu código de facturación.
- Multiemisor: credenciales, URLs y rutas por llamada, leídas de tu base de datos con un resolver.
- DTO tipados e inmutables, e impuestos con `bcmath` (nunca `float`).
- Errores tipados, reintentos solo donde es seguro y clave de idempotencia para no duplicar documentos.
- Logs sin secretos: las credenciales no aparecen en `var_dump`, errores ni registros.
- `FakeProvider` para probar tu aplicación sin red.

## Instalación

Requiere PHP 8.2 o superior con las extensiones `bcmath`, `dom` y `json`, y Laravel 11, 12 o 13.

```bash
composer require seijas1235/fel-gt-php
php artisan vendor:publish --tag=fel-gt-config
```

La configuración publicada define driver, ambiente, hosts y rutas de cada certificador, tiempos de espera y
reintentos. No trae ningún secreto.

## Inicio rápido

Emitir una factura (FACT) con Infile, con las credenciales entregadas en la llamada. Todos los datos son ficticios.

```php
use TechPos\FelGt\Data\Address;
use TechPos\FelGt\Data\Document;
use TechPos\FelGt\Data\InfileCredentials;
use TechPos\FelGt\Data\Issuer;
use TechPos\FelGt\Data\Item;
use TechPos\FelGt\Data\Phrase;
use TechPos\FelGt\Data\Receiver;
use TechPos\FelGt\Data\Tax;
use TechPos\FelGt\Data\VoidRequest;
use TechPos\FelGt\Enums\Currency;
use TechPos\FelGt\Enums\DocumentType;
use TechPos\FelGt\Enums\Environment;
use TechPos\FelGt\Enums\IdentificationType;
use TechPos\FelGt\Enums\ItemType;
use TechPos\FelGt\Enums\PricePolicy;
use TechPos\FelGt\Enums\VatAffiliation;
use TechPos\FelGt\Facades\FelGt;
use TechPos\FelGt\Support\IdempotencyKey;

$credentials = new InfileCredentials(
    user: 'usuario_ficticio',
    signingKey: 'llave_de_firma_ficticia',
    apiKey: 'llave_api_ficticia',
    identifier: 'identificador_ficticio',
    environment: Environment::Test,
);

$issuer = new Issuer(
    taxId: '1234567-9',
    legalName: 'EMISOR FICTICIO SOCIEDAD ANONIMA',
    tradeName: 'EMISOR FICTICIO',
    establishmentCode: '1',
    address: new Address('Calle ficticia 1-23', 'Municipio ficticio', 'Departamento ficticio', '01001'),
    vatAffiliation: VatAffiliation::General,
    email: 'emisor@example.test',
);

$issuedAt = new DateTimeImmutable('now', new DateTimeZone('America/Guatemala'));

$document = new Document(
    type: DocumentType::Invoice,
    issuedAt: $issuedAt,
    currency: Currency::Quetzal,
    issuer: $issuer,
    receiver: new Receiver(IdentificationType::Nit, '7654321-8', 'CLIENTE FICTICIO'),
    items: [
        new Item(
            type: ItemType::Good,
            description: 'Producto ficticio',
            quantity: '2',
            unit: 'UND',
            unitPrice: '112.00',
            taxes: [Tax::ivaAfecto()],
        ),
    ],
    reference: new IdempotencyKey('PEDIDO-0001'),   // el mismo valor en un reintento no duplica el DTE
    pricePolicy: PricePolicy::VatIncluded,
    phrases: [new Phrase(1, 1)],
);

$result = FelGt::driver('infile')->issue($document, $credentials);

$result->uuid;          // autorización del certificador
$result->series;
$result->number;
$result->certifiedXml;  // XML certificado, para tus libros de IVA
```

Anular el documento. Infile necesita los datos del documento original:

```php
$void = FelGt::driver('infile')->void(
    new VoidRequest(
        uuid: $result->uuid,
        reason: 'Error en el monto',
        date: new DateTimeImmutable('now', new DateTimeZone('America/Guatemala')),
        issuerTaxId: '1234567-9',
        receiverId: '7654321-8',
        originIssuedAt: $issuedAt,
    ),
    $credentials,
);

$void->confirmed;  // true
$void->voidUuid;   // autorización de la anulación, si el certificador la entrega
```

Con Digifact el flujo es el mismo: usa `DigifactCredentials` y `FelGt::driver('digifact')`. Digifact también
ofrece `find($uuid, $credentials)` para consultar el estado de un documento.

## Configuración

El modo se elige con `FEL_GT_MODE`. Por defecto es `multi`.

### Multiemisor

No hay emisor global. Registra un resolver que, dada una clave (por ejemplo el id de la empresa), devuelve el
emisor y sus credenciales leídos de tu base de datos:

```php
use TechPos\FelGt\Facades\FelGt;

// En un service provider.
FelGt::resolveIssuerUsing(function (string $companyId): array {
    $company = Company::findOrFail($companyId);

    return [$company->felIssuer(), $company->felCredentials()];   // [Issuer, Credentials]
});

// Al facturar.
$resolved = FelGt::resolveIssuer((string) $company->id);
$result = FelGt::driver($resolved->credentials->driver())->issue($document, $resolved->credentials);
```

Cada credencial puede traer su propia `baseUrl`, `paths` o `urls` por operación, útil si guardas los endpoints por
empresa. Se validan: solo `https` (http únicamente hacia `localhost` o `.invalid` en pruebas) y sin credenciales
embebidas.

### Emisor único con `.env`

```dotenv
FEL_GT_MODE=single
FEL_GT_SINGLE_DRIVER=infile                  # infile | digifact
FEL_GT_SINGLE_ENVIRONMENT=pruebas            # pruebas | produccion
FEL_GT_SINGLE_NIT=1234567-9
FEL_GT_SINGLE_LEGAL_NAME="EMISOR FICTICIO SOCIEDAD ANONIMA"
FEL_GT_SINGLE_TRADE_NAME="EMISOR FICTICIO"
FEL_GT_SINGLE_ESTABLISHMENT_CODE=1
FEL_GT_SINGLE_VAT_AFFILIATION=GEN            # GEN | PEQ | EXE
FEL_GT_SINGLE_ADDRESS_LINE="Calle ficticia 1-23"
FEL_GT_SINGLE_ADDRESS_MUNICIPALITY="Municipio ficticio"
FEL_GT_SINGLE_ADDRESS_DEPARTMENT="Departamento ficticio"
FEL_GT_SINGLE_ADDRESS_POSTAL_CODE=01001
FEL_GT_SINGLE_USER=usuario_ficticio          # Infile y Digifact
FEL_GT_SINGLE_SIGNING_KEY=                   # Infile
FEL_GT_SINGLE_API_KEY=                       # Infile
FEL_GT_SINGLE_IDENTIFIER=                    # Infile
FEL_GT_SINGLE_PASSWORD=                      # Digifact
```

```php
$resolved = FelGt::resolveIssuer('unico');   // la clave se ignora: solo hay un emisor
$result = FelGt::driver($resolved->credentials->driver())->issue($document, $resolved->credentials);
```

Si falta un campo obligatorio, el error nombra el campo, nunca su valor. Mantén el `.env` fuera del control de
versiones.

## Tipos de documento

| Tipo | Código | Infile | Digifact |
|---|---|---|---|
| Factura | FACT | Sí | Sí |
| Factura cambiaria | FCAM | Sí | Sí |
| Factura de pequeño contribuyente | FPEQ | Sí | Sí |
| Cambiaria de pequeño contribuyente | FCAP | Sí | No |
| Factura especial | FESP | Sí | Sí |
| Nota de abono | NABN | Sí | Sí |
| Nota de crédito | NCRE | Sí | Sí |
| Nota de débito | NDEB | Sí | Sí |
| Recibo | RECI | Sí | Sí |
| Recibo por donación | RDON | Sí | No |
| Exportación (complemento de FACT y FCAM) | | Sí | No |

Las notas de crédito y débito exigen la referencia al documento afectado. Todos los tipos exigen al menos un ítem.

## Manejo de errores

Todas las excepciones extienden `TechPos\FelGt\Exceptions\FelException`.

| Excepción | Cuándo |
|---|---|
| `ValidationException` | El documento es inválido; se detecta antes de enviar nada. |
| `ConfigurationException` | Falta configuración o es incorrecta. |
| `AuthenticationException` | El certificador rechazó las credenciales. No se reintenta. |
| `RejectedByCertifierException` | El certificador o la SAT rechazaron el documento; `certifierMessages()` trae el detalle. |
| `ServiceUnavailableException` | Sin conexión, error 5xx o respuesta inválida. Es lo único que se reintenta. |
| `InvalidResponseException` | Respuesta exitosa sin el XML certificado; el documento pudo certificarse. |
| `UnsupportedOperationException` | El driver no soporta el tipo de documento o la operación. |

Para probar tu aplicación sin red, sustituye el driver por `FakeProvider`:

```php
use TechPos\FelGt\Facades\FelGt;
use TechPos\FelGt\Testing\FakeProvider;

$fake = new FakeProvider();
FelGt::extend('infile', fn () => $fake);

// ... ejecuta tu código de facturación ...

$fake->assertIssued(1);
$fake->issued();   // los Document emitidos
$fake->voided();   // los VoidRequest enviados
```

## Calidad y validación

El XML de Infile se valida contra el XSD de la SAT y el JSON de Digifact contra el esquema NUC oficial, y la suite
unitaria cubre cálculo de impuestos, escenarios de error y reintentos. Las pruebas de integración contra los
ambientes de los certificadores son opcionales: corren solo con tus propias credenciales de pruebas. El paquete está
en versión 0.x y su API puede cambiar entre versiones menores. Valida tu integración con tu certificador y con tu
contador antes de pasar a producción. Detalles técnicos y limitaciones conocidas en
[docs/ESTADO-Y-LIMITACIONES.md](docs/ESTADO-Y-LIMITACIONES.md).

## Documentación

- [Estado y limitaciones](docs/ESTADO-Y-LIMITACIONES.md)
- [Especificación de diseño](docs/SPEC.md)
- [Decisiones: núcleo (F2)](docs/DECISIONES-F2.md), [Infile (F3)](docs/DECISIONES-F3.md) y [Digifact (F4)](docs/DECISIONES-F4.md)
- [Reglas y validaciones de FEL: hallazgos](docs/HALLAZGOS-REGLAS-FEL.md) y [catálogo de ejemplos de Infile](docs/CATALOGO-EJEMPLOS-INFILE.md)
- [Uso como servicio aparte](docs/SERVICIO-API.md)
- [Cambios](CHANGELOG.md)

## Contribuir

Lee [CONTRIBUTING.md](CONTRIBUTING.md) antes de abrir un pull request. Todo cambio lleva pruebas que no usan red ni
credenciales reales.

## Seguridad

Para reportar una vulnerabilidad sigue [SECURITY.md](SECURITY.md). No abras un issue público.

## Licencia

[MIT](LICENSE).

## Agradecimientos

Implementación propia, informada por la lógica de estos proyectos MIT (ver [NOTICE](NOTICE)):

- [schoolaid/fel](https://github.com/schoolaid/fel), de schoolaid.
- [rodmarzavala/infile-php](https://github.com/rodmarzavala/infile-php), de Rodmar Zavala.
- [aalonzolu/digifact](https://github.com/aalonzolu/digifact), de AALONZOLU.
- [Waguilar33/kakaw](https://github.com/Waguilar33/kakaw), de Will Aguilar.

Este proyecto no está afiliado a la SAT, Infile ni Digifact y no constituye asesoría fiscal.
