# Uso como servicio independiente

Estado: **guía de diseño. No está implementada** y no forma parte de `seijas1235/fel-gt-php`.

Este documento explica cómo podría exponerse el paquete como una API HTTP aparte, para aplicaciones que no
quieran integrar la librería directamente, y por qué esa API no debe vivir dentro del paquete.

## 1. Por qué no es parte del paquete

- El paquete es una **librería sin base de datos, sin rutas HTTP y sin colas** (`README.md`, «No hace»). Esa es su
  propiedad más valiosa: cualquier aplicación decide cómo persistir, autenticar y encolar.
- Una API expone una **superficie de ataque distinta**: autenticación de clientes, límites de uso, almacenamiento
  de credenciales de terceros y registros de auditoría. Esas responsabilidades no se pueden resolver bien en una
  dependencia que se instala en cualquier aplicación.
- Custodiar credenciales de **muchas empresas** es una responsabilidad operativa y legal que no debe imponerse a quien
  solo quiere emitir sus propias facturas.
- Un servicio aparte puede versionarse, desplegarse y auditarse por separado sin obligar a publicar una nueva versión
  de la librería.

Conclusión: la API vive en un **proyecto Laravel separado** que **requiere** `seijas1235/fel-gt-php`. El paquete no cambia.

## 2. Arquitectura propuesta

```
Cliente (ERP, POS, otra app)
    |  HTTPS + token del cliente
    v
Servicio FEL (proyecto Laravel aparte)
    |-- autenticación por token y límites por cliente
    |-- base de datos: clientes, emisores, credenciales cifradas, documentos, auditoría
    |-- cola: trabajos de emisión y anulación
    v
seijas1235/fel-gt-php (librería)  -->  Infile | Digifact (ambiente de pruebas o producción)
```

El servicio resuelve el emisor y las credenciales de cada cliente con el **modo multi** del paquete
(`FelGt::resolveIssuerUsing()`), leyéndolos de su propia base de datos. Nunca usa el modo `single`, que es solo para
un emisor con `.env`.

## 3. Endpoints propuestos

Todos bajo `/api/v1`, con JSON y códigos HTTP estándar.

| Método y ruta | Uso | Respuesta |
|---|---|---|
| `POST /documentos` | Emitir un DTE (FACT, NCRE, etc.). Cabecera `Idempotency-Key` obligatoria. | `202 Accepted` con `id` interno; el resultado llega por consulta o webhook. |
| `POST /anulaciones` | Anular un DTE ya certificado (UUID, motivo, datos del original). | `202 Accepted` con `id`. |
| `GET /documentos/{id}` | Consultar el estado interno y el UUID de autorización. | `200` con estado: `pendiente`, `certificado`, `rechazado`, `anulado`. |
| `GET /documentos/{id}/xml` | Descargar el XML certificado, si el cliente tiene permiso. | `200` `application/xml` o `404`. |

Reglas de diseño:

- **Idempotencia:** la `Idempotency-Key` se convierte en la `reference` del documento. Reintentar con la misma clave
  devuelve el mismo `id` y nunca crea un segundo DTE (criterio 5 de `docs/SPEC.md`).
- **Respuesta asíncrona:** la certificación puede tardar y reintentarse. Se responde `202` y el trabajo corre en cola.
- **Errores tipados:** los errores de validación (`422`), de autenticación con el certificador (`502` con código
  propio), de rechazo SAT (`422` con la lista de mensajes del certificador, sin datos sensibles) y de servicio no
  disponible (`503` con `Retry-After`).
- **Sin datos de más:** la API no devuelve credenciales, tokens del certificador ni el XML completo salvo en el
  endpoint de descarga autorizado.

## 4. Autenticación y autorización

- **Token por cliente:** cada cliente de la API recibe un token (por ejemplo, con Laravel Sanctum). El token se
  guarda solo en forma de hash; se muestra una vez al crearlo y puede revocarse.
- **Roles fijos y aislamiento:** un token solo ve los documentos de su propia empresa. Toda consulta filtra por
  `company_id` (el mismo criterio multiempresa que TechPOS aplica a sus tablas).
- **Rotación:** los tokens tienen vigencia y pueden rotarse sin tocar las credenciales del certificador.

## 5. Credenciales de los emisores

- Las credenciales del certificador (llaves, contraseñas, identificadores) se guardan **cifradas por cliente** con el
  cifrado de Laravel (`encrypted` cast, con `APP_KEY`) o con un gestor de secretos (KMS o similar), si la operación lo
  justifica.
- Se separan **la clave de cifrado** y **la base de datos**: un respaldo de la base no debe bastar para leer
  credenciales.
- Se registra cada uso de una credencial (cliente, operación, fecha), nunca su valor.
- Se permite rotar la clave de cifrado y las credenciales del certificador sin volver a registrar al cliente.
- Ambientes separados: credenciales de pruebas y de producción no se mezclan en la misma fila.

## 6. Cola, reintentos y límites

- **Cola:** trabajos idempotentes por `reference`. Un trabajo que falla por red o `503` se reintenta con espera
  creciente y un máximo bajo; nunca ante un rechazo de validación (`docs/SPEC.md`, sección 7).
- **Resultado incierto:** ante un timeout al emitir, el trabajo consulta primero por la referencia antes de
  reenviar.
- **Límites:** cuota de peticiones por token y por minuto; tamaño máximo del cuerpo; límite diario de documentos por
  cliente (acorde con el contrato del certificador, `DailyLimitExceededException`).
- **Aislamiento de colas:** los trabajos llevan `company_id` en la clave y en los datos, para que una emisión de un
  cliente no bloquee ni exponga a otro.

## 7. Responsabilidades

| Responsable | Qué le corresponde |
|---|---|
| Operador del servicio | Custodia de credenciales, disponibilidad, auditoría, cumplimiento de datos personales, respaldos, rotación de claves y respuesta a incidentes. |
| Cliente de la API | Datos del documento (validez fiscal), contrato con el certificador, guardar su propio token y el UUID de autorización. |
| Certificador (Infile, Digifact) | Certificación ante la SAT y disponibilidad de su servicio. |
| `seijas1235/fel-gt-php` | Armado correcto del documento, validaciones locales, mapeo de errores y logs sin secretos. No custodia nada. |

## 8. Riesgos y mitigaciones

- **Fuga de credenciales de muchos clientes en un solo punto.** Mitigar con cifrado por cliente, separación de la
  clave, acceso mínimo y auditoría. Es el riesgo principal y justifica no hacerlo dentro de la librería.
- **Emisión duplicada.** Mitigar con `Idempotency-Key` obligatoria y consulta antes de reintentar.
- **Documento emitido a un cliente equivocado (fuga entre empresas).** Mitigar con filtro por `company_id` en todas
  las consultas y pruebas de aislamiento que fallen si una consulta no lo filtra.
- **Logs con datos sensibles.** Mitigar con el `Redactor` del paquete y con un canal de logs sin XML ni NIT.
- **Dependencia del certificador.** Si Infile o Digifact caen, la cola retiene los trabajos; el cliente ve `pendiente`
  y no `rechazado`.
- **Cambios de la SAT o del certificador.** Un cambio de esquema exige actualizar la librería; el servicio debe fijar
  la versión y probar antes de subirla.
- **Responsabilidad legal.** Quien opera el servicio responde ante sus clientes por la custodia y disponibilidad.
  Requiere acuerdos de servicio, política de privacidad y revisión de cumplimiento antes de ofrecerlo.

## 9. Pasos si se decide construirlo

1. Confirmar con el contador y con los certificadores que el modelo de custodia de credenciales de terceros es
   aceptable para ellos.
2. Crear el proyecto Laravel aparte, con su propio repositorio, y fijar `seijas1235/fel-gt-php` en una versión concreta.
3. Implementar primero el flujo de emisión con un solo cliente y el ambiente de pruebas; después anulación y consulta.
4. Probar el aislamiento entre clientes y la idempotencia antes de abrir producción.
5. Documentar el contrato de la API (OpenAPI) y su política de versiones.
