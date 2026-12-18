<?php

declare(strict_types=1);

/*
 * Configuracion de seijas1235/fel-gt-php. Ningun valor de este archivo es un secreto por si mismo: las claves
 * de `single_issuer` se leen de variables de entorno y estan vacias si no se definen.
 *
 * Modo `multi` (por defecto): las credenciales, la URL base y las rutas llegan por llamada
 * (Infile/DigifactCredentials con `baseUrl` y `paths`), por ejemplo leidas de la base de datos de la
 * aplicacion. Modo `single`: un unico emisor se lee de `single_issuer` (variables .env). Las variables
 * env() son opcionales: si no existen, se usan los valores de este archivo.
 */
return [

    // Opcional. Driver por defecto: infile | digifact.
    'default' => env('FEL_GT_DEFAULT_DRIVER', 'infile'),

    // Opcional. Ambiente por defecto: pruebas | produccion.
    'environment' => env('FEL_GT_ENVIRONMENT', 'pruebas'),

    'drivers' => [

        'infile' => [
            // Hosts del certificador (certificacion y anulacion). Segun el manual de consumo de Infile
            // (2021, p.2) las URL de pruebas y produccion son las mismas: el ambiente lo decide el
            // estado del emisor en Infile. Confirma con tu asesor si las de pruebas cambiaron.
            'urls' => [
                'pruebas' => 'https://certificador.feel.com.gt',
                'produccion' => 'https://certificador.feel.com.gt',
            ],
            // Host del servicio de firma (manual de consumo, p.3). Distinto al del certificador.
            'sign_urls' => [
                'pruebas' => 'https://signer-emisores.feel.com.gt',
                'produccion' => 'https://signer-emisores.feel.com.gt',
            ],
            // Rutas segun el manual de consumo de Infile (p.2, 3 y 5). El proceso unificado no
            // figura en ese manual: sin ruta, usa el flujo `separado` o define `unified` aqui o por llamada.
            'paths' => [
                'unified' => '',
                'sign' => '/sign_solicitud_firmas/firma_xml',
                'certify' => '/fel/certificacion/v2/dte/',
                'void' => '/fel/anulacion/v2/dte/',
            ],
            'flow' => 'separado', // separado (firma y certifica) | unificado (requiere ruta `unified`)
            'timeout' => 30,
            'retries' => 2,
            'retry_sleep_ms' => 500,
            'dte_version' => '0.1',
            'annulment_version' => '0.1',
            // Namespaces por defecto del XML de los ejemplos oficiales. Los de complementos son por verificar con los XSD.
            'namespaces' => [
                'dte' => 'http://www.sat.gob.gt/dte/fel/0.2.0',
                'anulacion' => 'http://www.sat.gob.gt/dte/fel/0.1.0',
                'complementos' => [
                    'Exportacion' => 'http://www.sat.gob.gt/face2/ComplementoExportacion/0.1.0',
                    'Cambiaria' => 'http://www.sat.gob.gt/face2/ComplementoCambiaria/0.1.0',
                    'Especial' => 'http://www.sat.gob.gt/face2/ComplementoEspecial/0.1.0',
                    'ReferenciasNota' => 'http://www.sat.gob.gt/face2/ComplementoReferenciaNota/0.1.0',
                ],
            ],
        ],

        'digifact' => [
            // URLs publicadas en la documentacion oficial de Digifact (https://documentacion.digifact.com/gt/api).
            // Son valores por defecto: cada llamada puede sustituirlas con DigifactCredentials::$baseUrl.
            'urls' => [
                'pruebas' => 'https://testnucgt.digifact.com/api/',
                'produccion' => 'https://nucgt.digifact.com/gt.com.apinuc/api/',
            ],
            // Rutas relativas a la URL base (docs/DECISIONES-F4.md). Cada llamada puede sustituirlas con DigifactCredentials::$paths.
            'paths' => [
                'login' => '/login/get_token',              // POST, JSON {Username, Password}
                'certify' => '/v2/transform/nuc_json',      // POST, JSON NUC (el XML usa v2/transform/nuc)
                'void' => '/CancelFelGT',                   // POST (sin verificar en pruebas: ver DECISIONES-F4)
                'document' => '/GetDocument',               // GET, consulta por AUTHNUMBER
                'credit_note_total' => '/cert/ncredtotal',  // POST, nota de credito total
            ],
            'timeout' => 30,
            'retries' => 2,
            'retry_sleep_ms' => 500,
            'cache_margin_seconds' => 300,   // la sesion en cache se renueva 5 minutos antes de vencer
            'cache_default_seconds' => 3600, // vigencia supuesta si el login no trae `expira_en`
        ],

    ],

    // Redondeo del calculo de impuestos: per_line (por defecto; cada linea a 2 decimales, como certifica la SAT
    // en la practica) | per_document (lineas a 6 decimales y solo los totales a 2).
    'rounding' => env('FEL_GT_ROUNDING', 'per_line'),

    // Modo de emisor. `multi` (por defecto): no hay emisor global; cada llamada entrega su emisor y sus
    // credenciales (o un resolver por clave). `single`: un solo emisor leido de `single_issuer`.
    'mode' => env('FEL_GT_MODE', 'multi'),

    // Solo para el modo `single`. Todos son opcionales en el archivo (vacios por defecto). Con el modo
    // `single` activo, faltar un campo obligatorio es un error de configuracion que nombra el campo.
    'single_issuer' => [
        'driver' => env('FEL_GT_SINGLE_DRIVER'),                  // infile | digifact
        'environment' => env('FEL_GT_SINGLE_ENVIRONMENT'),        // pruebas | produccion (vacio = pruebas)
        'tax_id' => env('FEL_GT_SINGLE_NIT'),
        'legal_name' => env('FEL_GT_SINGLE_LEGAL_NAME'),
        'trade_name' => env('FEL_GT_SINGLE_TRADE_NAME'),
        'establishment_code' => env('FEL_GT_SINGLE_ESTABLISHMENT_CODE'),
        'vat_affiliation' => env('FEL_GT_SINGLE_VAT_AFFILIATION'), // GEN | PEQ | EXE
        'email' => env('FEL_GT_SINGLE_EMAIL'),
        'address' => [
            'line' => env('FEL_GT_SINGLE_ADDRESS_LINE'),
            'municipality' => env('FEL_GT_SINGLE_ADDRESS_MUNICIPALITY'),
            'department' => env('FEL_GT_SINGLE_ADDRESS_DEPARTMENT'),
            'postal_code' => env('FEL_GT_SINGLE_ADDRESS_POSTAL_CODE'),
        ],
        'base_url' => env('FEL_GT_SINGLE_BASE_URL'),              // opcional: sustituye la URL del ambiente
        'user' => env('FEL_GT_SINGLE_USER'),                      // Infile y Digifact
        'password' => env('FEL_GT_SINGLE_PASSWORD'),              // Digifact
        'signing_key' => env('FEL_GT_SINGLE_SIGNING_KEY'),        // Infile
        'api_key' => env('FEL_GT_SINGLE_API_KEY'),                // Infile
        'identifier' => env('FEL_GT_SINGLE_IDENTIFIER'),          // Infile
    ],

    // Opcional. Almacen de cache de Laravel para los tokens de Digifact; sin valor, memoria del proceso.
    'token_cache_store' => env('FEL_GT_CACHE_STORE'),

    // Opcional. Canal de log de Laravel; sin valor, no se registra nada.
    'logging' => [
        'channel' => env('FEL_GT_LOG_CHANNEL'),
        'detail' => false,
    ],

];
