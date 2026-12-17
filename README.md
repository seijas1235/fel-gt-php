# techpos/fel-gt

**Licencia:** MIT · **PHP:** 8.2+ · **Laravel:** 11 / 12 · **Estado:** en desarrollo (aún no publicado en Packagist)

Paquete para Laravel que emite, anula y consulta Documentos Tributarios Electrónicos (DTE) de Guatemala
(FEL, esquema SAT `dte/fel/0.2.0`) a través de certificadores. Ofrece una sola API con dos drivers
seleccionables: **Infile** y **Digifact**. Pensado para aplicaciones con varios emisores en el mismo proceso.

La facturación electrónica en Guatemala exige pasar cada documento por un certificador autorizado. Cada
certificador tiene su propio protocolo (XML en Infile, JSON NUC en Digifact), y las aplicaciones terminan
duplicando la misma lógica de armado, impuestos, errores y reintentos. Este paquete concentra esa parte en
un solo lugar, con un contrato común, sin base de datos y sin credenciales globales.

Documentación de diseño: [docs/SPEC.md](docs/SPEC.md). Atribuciones: [NOTICE](NOTICE).

## Qué hace y qué no hace

**Hace (planeado):**

- Arma documentos con DTO tipados e inmutables (`readonly`) y genera el XML SAT (Infile) o el JSON NUC (Digifact).
- Autentica, firma y certifica, anula y consulta según el driver. Ambos certificadores firman y certifican por su API.
- Maneja catálogos (tipos de DTE, frases, regímenes, impuestos, tipos de identificación) y cálculo de impuestos con
  aritmética decimal exacta (`bcmath`, nunca `float`).
- Valida NIT y CUI en formato y, opcionalmente, consulta al receptor en el certificador.
- Devuelve errores tipados, reintenta solo lo seguro y usa una clave de idempotencia para no duplicar DTE.
- Es **multiemisor**: distintos emisores pueden usar distintos drivers y credenciales en el mismo proceso.

**No hace (y no hará):**

- No tiene base de datos, migraciones, colas ni rutas HTTP. Quien lo usa decide cómo persistir y encolar.
- No guarda XML ni PDF, no genera representación gráfica y no lleva libro de IVA ni contabilidad.
- No firma localmente con certificado propio; la firma la hace el certificador.
- No trae credenciales, tokens ni emisores globales en la configuración.
- No incluye interfaz de usuario.

## Estado y hoja de ruta

- [x] **F1. Diseño y especificación** (`docs/SPEC.md`, borrador 0.1)
- [x] **F2. Núcleo y catálogos**: contratos, DTO, enums, catálogos, impuestos con `bcmath`, validadores NIT/CUI,
      excepciones, `Redactor`, manager, ServiceProvider y `FakeProvider`, con pruebas unitarias.
- [x] **F3. Driver Infile**: builder XML por tipo de documento, flujos unificado y separado, anulación, mapeo de
      errores, con pruebas `Http::fake()`. La consulta por UUID no está disponible en Infile.
- [x] **F4. Driver Digifact**: builder JSON, login y token, certificar, anular, consultar y mapeo de errores,
      con pruebas `Http::fake()`.
- [ ] **F5. Pruebas con XML reales**: contraste con XML de Infile anonimizados e integración opcional con los
      ambientes de prueba de ambos certificadores.
- [ ] **F6. Publicación**: README completo, CHANGELOG, SemVer, revisión de NOTICE, CI, Packagist y versión 1.0.

Los drivers Infile y Digifact están implementados y cubiertos por pruebas sin red. **No se han probado contra los
ambientes de pruebas de los certificadores** (eso es F5). Los ejemplos de uso de este README son la API prevista.

## Requisitos e instalación

**Requisitos:** PHP 8.2 o superior, extensiones `dom` y `json`, Laravel 11 o 12.

Instalación (planeada; disponible cuando se publique en Packagist):

```bash
composer require techpos/fel-gt
php artisan vendor:publish --tag=fel-gt-config
```

La configuración publicada define los valores por defecto: el driver, las URLs base y las rutas por ambiente
(pruebas y producción), timeouts, reintentos, el flujo de Infile (unificado o separado), el almacén de caché para
tokens, el canal de log y los catálogos. **No contiene secretos ni datos de emisor.**

### El paquete no depende de `.env`

El paquete no lee credenciales, NIT, frases ni URLs del entorno. Cada emisor llega en la llamada, y la aplicación
anfitriona decide de dónde los obtiene (por ejemplo, de su base de datos, cifrados):

- **Credenciales:** `InfileCredentials` (usuario, llave de firma, llave API, identificador) o `DigifactCredentials`
  (NIT, usuario, contraseña).
- **URL base y rutas por llamada (opcionales):** `baseUrl` y `paths` al final del constructor. Si se omiten, se usan
  los valores de `config/fel-gt.php`. Las reglas de validación (solo https, sin credenciales en la URL, rutas
  conocidas) están en `docs/DECISIONES-F4.md`.

```php
use TechPos\FelGt\Data\DigifactCredentials;
use TechPos\FelGt\Enums\Environment;

// Datos ficticios: la aplicación los lee de su propia base de datos.
$credentials = new DigifactCredentials(
    taxId: '1234567-9',
    user: 'usuario_ficticio',
    password: 'clave_ficticia_no_real',
    environment: Environment::Test,
    baseUrl: 'https://testnucgt.digifact.com/api/',   // opcional
    paths: ['certify' => '/v2/transform/nuc_json'],   // opcional
);
```

### Variables de entorno (todas opcionales)

Son solo valores por defecto para la **aplicación anfitriona**. Si no existen, se usan los de `config/fel-gt.php`.

```dotenv
# Opcional. Driver por defecto (infile | digifact)
FEL_GT_DEFAULT_DRIVER=infile

# Opcional. Ambiente por defecto: pruebas o produccion
FEL_GT_ENVIRONMENT=pruebas

# Opcional. Almacén de caché de Laravel para tokens de Digifact (sin valor: memoria del proceso)
FEL_GT_CACHE_STORE=

# Opcional. Canal de log de Laravel (sin valor: no se registra nada)
FEL_GT_LOG_CHANNEL=
```

## Uso rápido (API prevista)

> Los ejemplos siguen los contratos de `docs/SPEC.md` y son **API prevista**: los nombres exactos de argumentos
> y la forma de pasar la clave del emisor pueden cambiar en F2 y F3.

Emitir una factura (FACT) con Infile:

```php
use TechPos\FelGt\Facades\FelGt;

$result = FelGt::driver('infile')->issue($document, $credentials);

$result->uuid;           // autorización del certificador
$result->serie;
$result->numero;
```

Emitir con Digifact:

```php
$result = FelGt::driver('digifact')->issue($document, $credentials);
```

Anular un documento:

```php
$result = FelGt::driver('infile')->void(
    new VoidRequest(uuid: $uuid, reason: 'Error en el monto', date: now('America/Guatemala')),
    $credentials,
);
```

Consultar el estado:

```php
$status = FelGt::driver('digifact')->find($uuid, $credentials);

$status->state; // Certified, Voided, NotFound o Pending
```

Multiemisor con resolver. Se registra un callback que devuelve el par `Issuer` + `Credentials` para una clave de
emisor (por ejemplo, el id de la empresa). Así el paquete nunca guarda un emisor global:

```php
FelGt::resolveIssuerUsing(function (string $issuerKey): array {
    $company = Company::findOrFail($issuerKey);

    return [$company->felIssuer(), $company->felCredentials()];
});
```

La forma exacta de indicar la clave en cada llamada se define en F2.

## Tipos de documento por driver

Estado real según el código de los drivers (`supports()`). **Soportado** significa que el driver arma el documento
y lo envía; las rutas y el formato de respuesta siguen por confirmar con las credenciales de pruebas de cada
certificador (ver [Estado actual y limitaciones conocidas](#estado-actual-y-limitaciones-conocidas)).

| Tipo | Código | Infile | Digifact |
|---|---|---|---|
| Factura | FACT | Soportado | Soportado |
| Factura cambiaria | FCAM | Soportado (complemento `Cambiaria`) | Soportado (abonos en `AditionalData` `FCAMB`) |
| Factura pequeño contribuyente | FPEQ | Soportado (sin impuesto; frase 3/1) | Soportado (sin impuesto; frase 3/1; ejemplo de AL con `DocType` erróneo) |
| Pequeño contribuyente cambiaria | FCAP | Soportado (sin impuesto; frase 3/1; complemento `Cambiaria`) | No soportado (sin rama en la fuente de referencia) |
| Factura especial | FESP | Soportado (complemento `Especial`) | Soportado (complemento `Especial`; sin frases) |
| Nota de abono | NABN | Soportado (sin ítems: total informado) | Soportado (sin ítems: total informado; por confirmar) |
| Nota de crédito | NCRE | Soportado (referencia a la nota) | Soportado (referencia a la nota; nota total `creditNoteTotal` fuera de `Provider`) |
| Nota de débito | NDEB | Soportado (referencia a la nota) | Soportado (referencia a la nota) |
| Recibo | RECI | Soportado (frase 4/x; sin ítems o sin impuesto) | Soportado (frase 4/x; sin ítems o sin impuesto; por confirmar) |
| Recibo por donación | RDON | Soportado, sin `TipoPersoneria` (ver limitaciones) | No soportado (falta `TipoPersoneria` en el DTO) |
| Exportación (complemento, no es tipo) | FEXP | Complemento `Exportacion` sobre FACT y FCAM | No soportado (complemento de exportación fuera de alcance) |

Las notas de crédito y débito exigen la referencia al documento afectado (UUID, serie, número, fecha y motivo).
Los ítems sin impuesto (`Item` con `withoutTax`) solo se admiten en FPEQ, FCAP, NABN, RECI y RDON.

## Estado actual y limitaciones conocidas

- **Rutas de Infile por confirmar:** firma, certificación y proceso unificado (y el cuerpo del unificado) son
  placeholders hasta probarlos con credenciales de pruebas. Infile no tiene consulta de documento por UUID
  (`find()` lanza `UnsupportedOperationException`); `checkCredentials()` no contacta al certificador.
- **Digifact:** las URLs y rutas vienen de la documentación oficial (`config/fel-gt.php`). La anulación (`CancelFelGT`)
  **no está verificada**: en las pruebas de referencia devolvió código 9019 con todas las formas probadas. El estado
  `Voided` no se lee de `GetDocument`. En producción la certificación exige firma electrónica del emisor, que el driver
  todavía no hace (ver `docs/DECISIONES-F4.md`, hallazgo 13).
- **Contingencia no implementada:** no hay flujo de contingencia ni de `NumeroAcceso`.
- **Escala de importes por validar con contador:** líneas a 6 decimales y totales a 2. Hay una discrepancia con
  las reglas de referencia (`MontoGravable = round2(base / 1.12)`); hoy el IVA sale como residuo del neto.
- **Sin XSD oficial:** el XML de Infile no se valida contra XSD. Los namespaces de los complementos y de
  `GTAnulacionDocumento` están por verificar.
- **RDON sin `TipoPersoneria`:** la regla 2.5.9 #1 lo exige y el DTO no tiene ese dato, así que el driver Infile lo
  emite sin él y Digifact no lo soporta. Pendiente de decisión.
- **Frases:** se validan las requeridas, las restricciones explícitas y la 4/1 de exportación. Las opcionales no se
  rechazan; si el certificador las rechaza, habrá que cambiarlo.
- **Pruebas sin certificador:** todas las pruebas usan datos ficticios y `Http::fake()`. Ninguna se ha ejecutado
  contra los ambientes de pruebas de Infile o Digifact.
- **Consulta de NIT y CUI (`TaxpayerLookup`):** no implementada en ningún driver.

## Arquitectura

Núcleo agnóstico (DTO, enums, catálogos, validadores, impuestos) y drivers que implementan `Provider`. El núcleo
no conoce HTTP.

```
 Aplicación
     |
     v
 FelGt (manager) ---------------- Resolver de emisor (por llamada o callback)
     |
     v
 Driver (Provider)  ------------ Builder del driver (XML para Infile, JSON NUC para Digifact)
     |
     v
 Cliente HTTP (Illuminate\Http\Client) --> API del certificador (pruebas | producción)
```

Estructura prevista: `src/Contracts`, `src/Data`, `src/Enums`, `src/Catalogs`, `src/Tax`, `src/Support`,
`src/Exceptions`, `src/Drivers/Infile`, `src/Drivers/Digifact`, `src/Testing` (con `FakeProvider`).

## Pruebas

- **Unitarias** (PHPUnit y Testbench) con fixtures anonimizados: generación de XML y JSON, impuestos y redondeo,
  validadores NIT y CUI, mapeo de respuestas de éxito y error.
- **Feature** con `Http::fake()` para cada driver: autenticación, caché y renovación de token, reintentos,
  idempotencia, anulación, consulta, errores tipados y ausencia de secretos en logs.
- **Integración opcional** (grupo `integration`, desactivado por defecto): corre solo si existen variables de
  entorno con credenciales del **ambiente de pruebas** del certificador. Nunca se ejecuta en CI público sin secretos.

Las pruebas unitarias y de feature corren sin red.

## Seguridad y privacidad

- **Logs:** nunca se registran credenciales, tokens, contraseñas, XML o JSON completos, ni NIT, CUI o correos de
  receptores. Se registra driver, operación, tipo de documento, código HTTP, duración y UUID de autorización. Un
  `Redactor` central enmascara cabeceras y campos conocidos.
- **Credenciales:** los DTO de credenciales ocultan sus valores en `var_dump` y en la serialización.
- **Repositorio:** no subas credenciales, XML reales, firmas ni datos de contribuyentes. Las fixtures deben
  anonimizarse (NIT, nombres, direcciones, correos, UUID y firmas sustituidos por datos ficticios).
- **Límite:** el paquete reduce el riesgo de exponer secretos, pero la aplicación que lo usa es responsable de
  guardarlos y de protegerlos.

## Cómo contribuir

1. Lee [docs/SPEC.md](docs/SPEC.md) antes de proponer cambios. Si una decisión de diseño no está en la spec,
   abre un issue para discutirla antes de programarla.
2. Haz los cambios con pruebas. Ninguna prueba debe depender de red ni de credenciales reales.
3. Usa solo datos ficticios o anonimizados en fixtures, ejemplos y mensajes de issues.
4. Los cambios en catálogos deben citar la fuente vigente (manual SAT o certificador) y su fecha.

## Licencia

Distribuido bajo la [licencia MIT](LICENSE).

## Agradecimientos

Este paquete es una implementación propia. Su diseño se informó estudiando la **lógica** de estos proyectos
MIT de código abierto; se reescribió con otra estructura y no se copió código literal:

- **schoolaid/fel**: autor schoolaid. https://github.com/schoolaid/fel
- **rodmarzavala/infile-php**: autor Rodmar Zavala. https://github.com/rodmarzavala/infile-php
- **aalonzolu/digifact**: autor AALONZOLU. https://github.com/aalonzolu/digifact
- **waguilar33/kakaw**: autor Will Aguilar. https://github.com/Waguilar33/kakaw

El detalle de atribución y las condiciones para registrar código literal futuro están en [NOTICE](NOTICE).

## Descargo

- Este paquete **no es asesoría fiscal ni contable**. La responsabilidad sobre la emisión de documentos recae en
  quien lo usa, según su contrato con el certificador y las normas vigentes de la SAT.
- El paquete **no está certificado por la SAT**.
- El proyecto **no está afiliado, respaldado ni avalado** por Infile ni por Digifact. Sus nombres se usan solo
  para identificar los certificadores compatibles.
- Verifica catálogos, esquemas y reglas en la documentación oficial vigente antes de usarlos en producción.
