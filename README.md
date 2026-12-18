# technovation/fel-gt-php

Librería PHP multicertificador para Factura Electrónica en Línea (FEL) de Guatemala, con integración para Laravel y soporte para Infile y Digifact.

![Licencia MIT](https://img.shields.io/badge/licencia-MIT-blue)
![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777bb4)
![Laravel 11 | 12 | 13](https://img.shields.io/badge/Laravel-11%20%7C%2012%20%7C%2013-ff2d20)
![Estado beta](https://img.shields.io/badge/estado-beta-orange)

[Qué es](#qué-es) · [Instalación](#instalación) · [Inicio rápido](#inicio-rápido) · [Configuración](#configuración) · [Tipos de documento](#tipos-de-documento) · [Errores y pruebas](#manejo-de-errores) · [Documentación](#documentación)

## ¿Qué es?

`technovation/fel-gt-php` emite y anula Documentos Tributarios Electrónicos (DTE) de Guatemala (esquema SAT
`dte/fel/0.2.0`) a través de los certificadores **Infile** y **Digifact**, con un contrato común. Atiende a una
aplicación con muchos emisores o con uno solo. No usa base de datos ni define rutas: se integra dentro de su
aplicación Laravel, no es una API aparte.

## Características

- Una API para dos certificadores: se cambia de driver sin reescribir el código de facturación.
- Multiemisor: credenciales, URLs y rutas por llamada, leídas de su base de datos con un resolver.
- DTO tipados e inmutables, e impuestos con `bcmath` (nunca `float`).
- Errores tipados, reintentos solo donde es seguro y clave de idempotencia para no duplicar documentos.
- Logs sin secretos: las credenciales no aparecen en `var_dump`, errores ni registros.
- `FakeProvider` para probar su aplicación sin red.

## Instalación

Requiere PHP 8.2 o superior con las extensiones `bcmath`, `dom` y `json`, y Laravel 11, 12 o 13.

Agregue el repositorio de GitHub a su aplicación Laravel e instale la versión [0.2.0](https://github.com/seijas1235/fel-gt-php/tree/v0.2.0).

```bash
composer config repositories.fel-gt vcs https://github.com/seijas1235/fel-gt-php.git
composer require "technovation/fel-gt-php:^0.2"
php artisan vendor:publish --tag=fel-gt-config
```

Una vez registrado el paquete en el `composer.lock` de su aplicación, use `composer install` para reproducir la instalación.

La configuración publicada define driver, ambiente, hosts y rutas de cada certificador, tiempos de espera y
reintentos. No trae ningún secreto.

## Inicio rápido

Emitir una factura (FACT) con Infile, con las credenciales entregadas en la llamada. Todos los datos son ficticios.

```php
use Technovation\FelGt\Data\Address;
use Technovation\FelGt\Data\Document;
use Technovation\FelGt\Data\InfileCredentials;
use Technovation\FelGt\Data\Issuer;
use Technovation\FelGt\Data\Item;
use Technovation\FelGt\Data\Phrase;
use Technovation\FelGt\Data\Receiver;
use Technovation\FelGt\Data\Tax;
use Technovation\FelGt\Data\VoidRequest;
use Technovation\FelGt\Enums\Currency;
use Technovation\FelGt\Enums\DocumentType;
use Technovation\FelGt\Enums\Environment;
use Technovation\FelGt\Enums\IdentificationType;
use Technovation\FelGt\Enums\ItemType;
use Technovation\FelGt\Enums\PricePolicy;
use Technovation\FelGt\Enums\VatAffiliation;
use Technovation\FelGt\Facades\FelGt;
use Technovation\FelGt\Support\IdempotencyKey;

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
$result->certifiedXml;  // XML certificado, para sus libros de IVA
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

No hay emisor global. Registre un resolver que, dada una clave (por ejemplo el id de la empresa), devuelve el
emisor y sus credenciales leídos de su base de datos:

```php
use Technovation\FelGt\Facades\FelGt;

// En un service provider.
FelGt::resolveIssuerUsing(function (string $companyId): array {
    $company = Company::findOrFail($companyId);

    return [$company->felIssuer(), $company->felCredentials()];   // [Issuer, Credentials]
});

// Al facturar.
$resolved = FelGt::resolveIssuer((string) $company->id);
$result = FelGt::driver($resolved->credentials->driver())->issue($document, $resolved->credentials);
```

Cada credencial puede traer su propia `baseUrl`, `paths` o `urls` por operación, útil si guarda los endpoints por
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

Si falta un campo obligatorio, el error nombra el campo, nunca su valor. Mantenga el `.env` fuera del control de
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

Todas las excepciones extienden `Technovation\FelGt\Exceptions\FelException`.

| Excepción | Cuándo |
|---|---|
| `ValidationException` | El documento es inválido; se detecta antes de enviar nada. |
| `ConfigurationException` | Falta configuración o es incorrecta. |
| `AuthenticationException` | El certificador rechazó las credenciales. No se reintenta. |
| `RejectedByCertifierException` | El certificador o la SAT rechazaron el documento; `certifierMessages()` trae el detalle. |
| `ServiceUnavailableException` | Sin conexión, error 5xx o respuesta inválida. Es lo único que se reintenta. |
| `InvalidResponseException` | Respuesta exitosa sin el XML certificado; el documento pudo certificarse. |
| `UnsupportedOperationException` | El driver no soporta el tipo de documento o la operación. |

Para probar su aplicación sin red, sustituya el driver por `FakeProvider`:

```php
use Technovation\FelGt\Facades\FelGt;
use Technovation\FelGt\Testing\FakeProvider;

$fake = new FakeProvider();
FelGt::extend('infile', fn () => $fake);

// ... ejecute su código de facturación ...

$fake->assertIssued(1);
$fake->issued();   // los Document emitidos
$fake->voided();   // los VoidRequest enviados
```

## Calidad y validación

El XML de Infile se valida contra el XSD de la SAT y el JSON de Digifact contra el esquema NUC oficial, y la suite
unitaria cubre cálculo de impuestos, escenarios de error y reintentos. Las pruebas de integración contra los
ambientes de los certificadores son opcionales: corren solo con sus propias credenciales de pruebas. El paquete está
en versión 0.x y su API puede cambiar entre versiones menores. Valide su integración con su certificador y con su
contador antes de pasar a producción.

El repositorio incluye los XSD de SAT y W3C, de modo que las pruebas de Infile corren en la integración continua.
El esquema JSON de Digifact no se redistribuye ni se descarga en la integración continua, porque Digifact puede
actualizarlo en cualquier momento. Sus pruebas se omiten si el archivo no está presente. Para ejecutarlas, descargue
el esquema oficial desde su clon del proyecto:

```sh
composer install
php tests/Schema/download-schemas.php --nuc
composer test
```

La descarga de Digifact usa la extensión cURL de PHP. Consulte la [guía de esquemas](tests/Fixtures/xsd/README.md).

## Documentación

- [Estado y limitaciones](docs/ESTADO-Y-LIMITACIONES.md)
- [Cambios](CHANGELOG.md)

## Contribuir

Lea [CONTRIBUTING.md](CONTRIBUTING.md) antes de abrir un pull request. Todo cambio lleva pruebas que no usan red ni
credenciales reales.

## Seguridad

Para reportar una vulnerabilidad sigue [SECURITY.md](SECURITY.md). No abras un issue público.

## Licencia

[MIT](LICENSE). Consulte [NOTICE](NOTICE) para la procedencia de los recursos externos de prueba.
Copyright (c) 2026 Gustavo Seijas (Technovation)

Este proyecto no está afiliado a la SAT, Infile ni Digifact y no constituye asesoría fiscal.
