# Especificación de seijas1235/fel-gt-php

Estado: borrador de diseño (Fase 1). Versión del documento: 0.1.

## 1. Objetivo y alcance

Paquete Laravel (11 y 12, PHP 8.2+) para emitir, anular y consultar Documentos Tributarios
Electrónicos (DTE) de Guatemala (FEL, esquema SAT `dte/fel/0.2.0`) a través de certificadores,
con una API única y dos drivers: **Infile** y **Digifact**.

Dentro del alcance:
- Armado de los documentos como DTO fuertemente tipados y generación del XML SAT (Infile) o del JSON NUC (Digifact).
- Autenticación, firma/certificación, anulación y consulta por driver.
- Catálogos (tipos de DTE, frases, regímenes, impuestos, tipos de identificación).
- Validación de NIT y CUI (formato) y, opcionalmente, consulta de receptor al certificador.
- Errores tipados, reintentos con idempotencia, logging sin datos sensibles.

Fuera del alcance: base de datos, colas, almacenamiento de XML/PDF, representación gráfica (PDF), libro de IVA,
contabilidad, interfaz. Eso lo decide la aplicación anfitriona (p. ej. TechPOS). El paquete no firma localmente con
certificado propio: ambos certificadores firman y certifican por su API.

## 2. Arquitectura

```
Aplicación  ->  FelGt (manager)  ->  Driver (Infile | Digifact)  ->  API del certificador
                    |                     |
              Resolver de emisor     Builder del driver (XML o JSON)
              (por llamada o callback)
```

Decisiones:
- **Núcleo agnóstico**: DTO + enums + catálogos + validadores + cálculo de impuestos. No conoce HTTP.
- **Drivers seleccionables por configuración** (`fel-gt.default` y `FelGt::driver('digifact')`). Cada driver implementa
  `Provider`. Se pueden usar ambos en la misma aplicación (un emisor con Infile, otro con Digifact).
- **Sin base de datos**: el paquete es puro cálculo + HTTP. El caché de tokens usa el `Cache` de Laravel (opcional).
- **Multiemisor**: nunca hay credenciales ni emisor globales. Las credenciales (`Credentials`) y el `Issuer` se
  pasan en cada llamada, o se resuelven con un callback registrado (`FelGt::resolveIssuerUsing(fn ($key) => ...)`)
  que devuelve el par `Issuer` + `Credentials` por clave de emisor (id de empresa, por ejemplo). El config solo
  trae URLs por ambiente, timeouts y reintentos, nunca secretos.
- **HTTP** con `Illuminate\Http\Client` (fakeable con `Http::fake()`).
- **Dinero** con `bcmath`/cadenas decimales (nunca float), redondeo medio hacia arriba a 6 decimales en el DTE y
  2 en totales según el esquema.
- **Idempotencia**: cada emisión lleva una clave (`reference`) estable; reintentar con la misma clave no debe
  duplicar el DTE (Infile `identificador`; Digifact referencia única, con error de referencia duplicada tratado
  como «ya enviada»).

## 3. Contratos propuestos

Namespace raíz `TechPos\FelGt`.

Interfaz principal:

```php
interface Provider
{
    public function issue(Document $document, Credentials $credentials): IssueResult;
    public function void(VoidRequest $request, Credentials $credentials): VoidResult;
    public function find(string $uuid, Credentials $credentials): DocumentStatus;      // consultar
    public function checkCredentials(Credentials $credentials): bool;                   // probar conexión
    public function supports(DocumentType $type): bool;
}

interface TaxpayerLookup   // opcional por driver
{
    public function lookupTaxId(string $nit, Credentials $c): ?Taxpayer;
    public function lookupCui(string $cui, Credentials $c): ?Person;
}
```

DTO (inmutables, `readonly`):
- `Issuer`: NIT, razón social, nombre comercial, código de establecimiento, dirección (`Address`), afiliación IVA
  (`VatAffiliation`: GEN, PEQ, EXE), correo de copia opcional, frases (`Phrase[]`).
- `Receiver`: tipo de identificación (`IdentificationType`: NIT, CUI, PASSPORT, CF/consumidor final, EXT), número,
  nombre, dirección opcional, correo opcional.
- `Item`: tipo (`ItemType`: bien/servicio), descripción, cantidad, unidad, precio unitario, descuento, `Tax[]`,
  total; bruto/neto se calculan con la política de precios (IVA incluido o no).
- `Tax`: `TaxType` (IVA, IDP/petróleo, turismo hospedaje/pasajes, timbre de prensa, bebidas, tabaco, etc.),
  base gravable, monto, código de unidad gravable.
- `Document`: tipo (`DocumentType`), fecha/hora (zona America/Guatemala, UTC-6 sin DST), moneda, emisor, receptor,
  ítems, frases, `Reference` (clave de idempotencia), `ReferenceNote` (para NCRE/NDEB: UUID/serie/número del
  documento afectado y motivo), `Complement[]` (cambiaria, exportación, retenciones, donación) y addenda libre.
- `Credentials`: interfaz con `InfileCredentials` (usuario, llave de firma, llave API, identificador, ambiente) y
  `DigifactCredentials` (NIT, usuario, contraseña o token, ambiente). Implementan `__debugInfo` y `__serialize`
  que ocultan secretos.
- `IssueResult`: éxito, UUID (autorización), serie, número, fecha de certificación, XML certificado, bruto de la
  respuesta (ya depurado), advertencias.
- `VoidRequest`/`VoidResult`: UUID, motivo, fecha, y confirmación.
- `DocumentStatus`: UUID, estado (`Certified`, `Voided`, `NotFound`, `Pending`), XML opcional.

Fachada `FelGt` y `FakeProvider` (para pruebas de las aplicaciones) con aserciones `assertIssued()`.

Mapa con el contrato actual de TechPOS (`FiscalDocumentProvider`: `sign`, `certify`, `certifyVoid`): el adaptador
llamará a `issue()` (que encapsula firma + certificación) y a `void()`; ver sección 14.

## 4. Estructura de carpetas

```
src/
  Contracts/        Provider, TaxpayerLookup, Credentials
  Data/             Issuer, Receiver, Item, Tax, Document, Address, Phrase, ReferenceNote, VoidRequest, resultados
  Enums/            DocumentType, VatAffiliation, IdentificationType, TaxType, ItemType, Currency, Environment
  Catalogs/         Phrases (frases y escenarios), UnitCodes, CatalogRepository
  Tax/              Calculadoras por tipo de documento (general, exportación, donación, especial), redondeo
  Support/          Nit, Cui, Money, GuatemalaClock, Redactor (depuración de logs), IdempotencyKey
  Exceptions/       FelException y jerarquía (sección 7)
  Drivers/
    Infile/         InfileProvider, InfileXmlBuilder, InfileClient, mapeo de respuestas
    Digifact/       DigifactProvider, DigifactJsonBuilder, DigifactClient, TokenStore, mapeo de respuestas
  Testing/          FakeProvider
  FelGtManager.php
  FelGtServiceProvider.php
config/fel-gt.php
tests/ (Unit, Feature, Integration, Fixtures)
docs/
```

## 5. Catálogos

Tipos de DTE (enum `DocumentType`, unión de lo visto en los repos): FACT (factura), FCAM (factura cambiaria),
FPEQ (pequeño contribuyente), FCAP (pequeño contribuyente cambiaria), FESP (factura especial), NABN (nota de abono),
NCRE (nota de crédito), NDEB (nota de débito), RECI (recibo), RDON (recibo por donación), FEXP (exportación, vía
complemento de exportación). Cada tipo declara: complementos obligatorios, si exige `ReferenceNote`, y qué drivers
lo soportan.

Otros catálogos: frases y escenarios SAT por afiliación (p. ej. ISR régimen sobre utilidades/opcional simplificado,
sujeto a retención definitiva, exentos), regímenes (`GEN`, `PEQ`, `EXE`), tipos de impuesto con su código de unidad
gravable, monedas (GTQ, USD), unidades de medida, tipo de identificación del receptor (NIT, CUI, pasaporte,
extranjero, CF). Los catálogos se versionan como datos PHP (arrays/enums) con la fecha de la fuente; deben poder
actualizarse sin cambiar los drivers. **Verificar contra el manual SAT/certificador vigente antes de fijarlos**: lo
aprendido de los repos puede estar desfasado.

## 6. Flujos por driver

**Infile** (REST + XML):
- Armado: XML SAT DTE `0.2.0` (`GTDocumento/SAT/DTE/DatosEmision` con emisor, receptor, frases, ítems, totales,
  complementos), validable contra XSD.
- Dos flujos: *unificado* (un POST con el XML al endpoint de proceso unificado) y *separado* (firma en servicio de
  firma, luego certificación con el XML firmado en base64). Se elige por configuración; el unificado es el
  predeterminado propuesto.
- Autenticación por encabezados (usuario/llave de firma, usuario/llave API, `identificador`). Nota: schoolaid-fel
  documenta que sus nombres de llave de firma/API están invertidos; nosotros usaremos nombres veraces y una prueba
  que fije el contrato de encabezados.
- Anulación: XML de anulación (`GTAnulacionDocumento`) por el mismo flujo. Consulta de NIT/CUI por servicios externos.
- Errores: la descripción general es genérica; el detalle real de la SAT viaja en una lista de errores aparte y
  debe extraerse (lección de schoolaid-fel).

**Digifact** (REST + JSON NUC):
- Armado: JSON del NUC GT (no firma local), con frases/`AdditionlInfo` y cálculo de IVA con bcmath.
- Autenticación: login `GT.<NIT 12 dígitos>.<usuario>` + contraseña que devuelve un token Bearer; caché del token
  con margen de seguridad y renovación ante 401.
- Operaciones: certificar, anular, obtener documento, nota de crédito total (atajo), consulta de NIT/CUI.
- Errores: referencia duplicada (código de «ya enviada») se trata como idempotente; NIT no encontrado, validación y
  autenticación son excepciones distintas.
- Ambientes: pruebas y producción con URLs separadas en el config.

## 7. Errores, reintentos y logging

Jerarquía (todas extienden `FelException`):
`ConfigurationException`, `AuthenticationException`, `ValidationException` (local, antes de enviar; incluye lista de
campos), `RejectedByCertifierException` (con lista de mensajes de la SAT/certificador), `DuplicateReferenceException`,
`ServiceUnavailableException` (red, timeout, 5xx), `UnsupportedOperationException` (tipo no soportado por el driver),
`DailyLimitExceededException` (donde aplique).

Reintentos: solo ante `ServiceUnavailableException` y 401 con token renovable, con backoff configurable y un máximo
bajo; **nunca** ante rechazos de validación. Siempre con la misma clave de idempotencia. Antes de reintentar una
emisión con resultado incierto (timeout), consultar por la referencia.

Logging: canal configurable, desactivado por defecto en detalle. Nunca se registra: credenciales, tokens, contraseñas,
XML/JSON completos ni NIT/CUI/correos de receptores. Se registra: driver, operación, tipo de documento, código HTTP,
duración, UUID de autorización. Un `Redactor` central enmascara cabeceras y campos conocidos; los DTO de
credenciales ocultan sus valores en `var_dump`/serialización.

## 8. ServiceProvider y configuración

`FelGtServiceProvider` registra el manager como singleton, publica `config/fel-gt.php` (`php artisan
vendor:publish --tag=fel-gt-config`), y no carga migraciones ni rutas. Config: `default` (driver), `drivers.infile`
y `drivers.digifact` con URLs por ambiente, timeout, reintentos, flujo (unificado/separado), `cache_store` para
tokens, `logging.channel`, y `catalogs`. Ningún secreto en config ni en `.env.example` del paquete.

## 9. Estrategia de pruebas

- **Unitarias** (PHPUnit + Testbench) contra fixtures anonimizados: generación de XML/JSON por tipo de documento
  comparada con muestras, validación XSD del XML, cálculo de impuestos y redondeo, validadores de NIT/CUI,
  mapeo de respuestas de éxito y error.
- **Feature** con `Http::fake()` para cada driver: autenticación, token en caché y renovación, reintentos,
  idempotencia, anulación, consulta, errores tipados, y que los logs no contengan secretos.
- **Integración opcionales** (grupo `integration`, desactivadas por defecto): corren solo si existen variables de
  entorno con credenciales de **ambiente de pruebas** del certificador; nunca en CI público sin secretos.
- Los XML reales de Infile aportados por el usuario **mandan sobre cualquier repositorio** como referencia de
  formato. Si se publican como ejemplos o fixtures deben anonimizarse (NIT, nombres, direcciones, correos,
  UUID, firmas y credenciales sustituidos por datos ficticios). Insumo pendiente: la ruta de esos XML está
  por confirmar.

## 10. Matriz «qué se toma de cada repo»

Se toma la **lógica** y se reescribe; código literal solo con registro en NOTICE.

| Área | schoolaid-fel (Infile) | rodmarzavala-infile-php (Infile) | aalonzolu-digifact (Digifact) | waguilar33-kakaw (Digifact) |
|---|---|---|---|---|
| FACT | Estructura XML emisor/receptor/ítems/totales | Armado y validación XSD | JSON NUC | Modelo de datos (Document/Item/Receiver) |
| FCAM, FESP, NCRE, NDEB, NABN, RECI, RDON, FPEQ | Principal referencia XML de todos los tipos, complementos, calculadoras (general, exportación, donación) | FACT, FPEQ, NCRE, NDEB (menos amplio) | Los 8 tipos en JSON; NCRE total | Solo FACT y NCRE total; NO es fuente de otros tipos |
| Catálogos (frases, regímenes, impuestos) | Enums de tipo, impuesto, afiliación IVA, receptor especial | Enum de tipos (incluye FCAP) | Tabla de frases por afiliación, IDP/petróleo, exento | Afiliación IVA, tipos de ID, tipo de ítem |
| Autenticación | Encabezados Infile | Encabezados Infile, flujos unificado/separado | Login y token | Caché de token con margen y expiración |
| Firma/certificación | Servicio de firma + certificación | Unificado y separado; idempotencia | No aplica (firma en el NUC) | No aplica |
| Anulación | XML de anulación | Anulación por flujo unificado | CancelFelGT | Anulación (sin verificar en pruebas) |
| Consulta | Estado | NIT/CUI | GetDocument, NIT | Consulta de estado |
| Errores | Extracción del detalle de errores SAT | Excepciones tipadas y eventos | Duplicado, NIT no encontrado | Jerarquía de excepciones |
| NIT/CUI | CUI/pasaporte (reciente) | Validadores y servicios | CUI vía documentación | Clases `Nit` y `Cui` |

Lo que NO se toma y por qué:
- **Persistencia, Studio/UI, migraciones y comandos de rodmarzavala** (monorepo con Symfony/WordPress): fuera del
  alcance y rompe «sin base de datos».
- **Eventos y modo contingencia/cola de rodmarzavala**: la cola y la contingencia son decisión de la aplicación.
- **Modelos Eloquent y acciones estáticas de schoolaid** (`Models/`, `Actions/`): acopladas a su uso; se rehacen como DTO.
- **Estado global/credenciales en configuración** de varios repos (un solo emisor por app): incompatible con multiemisor.
- **Números flotantes** en cálculos de impuestos: se reemplazan por bcmath.
- **Nombres de llave invertidos** de schoolaid: no se replican.
- **Cualquier cobertura asumida desde README** sin respaldo en código o pruebas (ver riesgos).
- `realsoftgt-realsoft-fel` queda descartado como fuente (actividad mínima).

## 11. Fases siguientes

- **F2 Núcleo + catálogos**: contratos, DTO, enums, catálogos, impuestos con bcmath, validadores NIT/CUI, excepciones,
  `Redactor`, manager, ServiceProvider y `FakeProvider`, con pruebas unitarias.
- **F3 Driver Infile**: builder XML por tipo de documento, ambos flujos, anulación, consulta, mapeo de errores;
  pruebas con `Http::fake()`.
- **F4 Driver Digifact**: builder JSON, login/token, certificar/anular/consultar, mapeo de errores; pruebas fake.
- **F5 Pruebas con XML reales**: contrastar con los XML reales de Infile (anonimizados) e integración opcional con
  ambientes de prueba de ambos certificadores.
- **F6 Publicación**: README completo, CHANGELOG, SemVer, revisión de NOTICE, CI, Packagist y versión 1.0.

## 12. Criterios de aceptación

1. Emitir y anular FACT, FCAM, NCRE, NDEB y FESP con ambos drivers (donde el certificador lo soporte); los demás tipos
   quedan marcados como soportados o no por driver en `supports()`.
2. Los XML/JSON generados coinciden con los fixtures reales anonimizados.
3. Ninguna credencial, token ni dato fiscal aparece en logs, excepciones ni serialización.
4. Dos emisores distintos en el mismo proceso no comparten estado ni caché de token.
5. Reintentar una emisión con la misma clave nunca crea un segundo DTE.
6. Pruebas unitarias y feature en verde sin red; integración opcional documentada.
7. NOTICE completo y sin código literal sin registrar.

## 13. Riesgos

- **Certificación y cambios de la SAT**: esquemas, frases y reglas cambian; los catálogos deben ser datos
  actualizables y la versión del esquema, explícita.
- **Digifact menos cubierto**: kakaw solo cubre FACT y su anulación no quedó verificada en pruebas; aalonzolu tiene más
  tipos pero es un SDK de un solo autor. Habrá que validar cada tipo en el ambiente de pruebas de Digifact.
- **README frente a realidad**: la cobertura declarada puede no coincidir con el código; todo se verifica con
  pruebas y documentación oficial.
- **Impuestos especiales** (IDP, turismo, bebidas) y exportación: sin evidencia completa en los repos.
- **Secretos mal manejados** en aplicaciones que lo usen: el paquete minimiza el riesgo, pero no lo elimina.
- **Licencias**: respetar atribución MIT si se copia literal.
- Los clones analizados eran superficiales y esta revisión fue estática; no se ejecutaron pruebas de los repos.

## 14. Qué necesita TechPOS para adoptarlo

- Un **adaptador** `FiscalDocumentProvider` -> `seijas1235/fel-gt-php`. El contrato actual separa `sign`, `certify` y
  `certifyVoid` (firma y certificación en pasos); el paquete expone `issue()` y `void()` de una sola llamada, así
  que el adaptador debe: construir `Document` desde los pedidos/empresa de TechPOS, resolver `Issuer` y
  `Credentials` desde el perfil fiscal cifrado de la empresa (resolver por `company_id`), y mapear `IssueResult` a
  la forma `resultado/uuid/serie/numero/fecha/xml_certificado` que hoy espera el servicio.
- Decidir si TechPOS conserva `FiscalDocumentProvider` con `sign` como paso interno (Infile separado) o migra
  su servicio a `issue()`. El flujo separado de Infile permite mantener la compatibilidad.
- La cola (`IssueFiscalDocumentJob`), el almacenamiento del XML comprimido, el libro de IVA y la capacidad
  `fiscal.fel` siguen siendo de TechPOS.
- Mantener las pruebas existentes de TechPOS hasta paridad con el nuevo adaptador; migrar por empresa con
  indicador de driver. Adopción por `composer require` (decisión de dependencias requiere aprobación en TechPOS).

## 15. Preguntas abiertas

- Ruta y alcance de los XML reales de Infile del usuario (tipos incluidos, escenarios de impuestos).
- Credenciales de **ambiente de pruebas** de Infile y Digifact y emisor de prueba (datos ficticios o de sandbox,
  guardados fuera del repositorio).
- Confirmar con contador/certificador: frases por régimen, IDP/turismo, exportación, contingencia.
- ¿Un solo paquete con ambos drivers (propuesta) o dos paquetes separados? Esta spec asume uno solo.
- Nombre final del repositorio y del namespace antes de publicar.