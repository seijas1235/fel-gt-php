<?php

declare(strict_types=1);

/*
 * Configuracion de techpos/fel-gt. No contiene secretos ni datos de emisor.
 *
 * Las credenciales, la URL base y las rutas pueden llegar por llamada (Infile/DigifactCredentials
 * con `baseUrl` y `paths`), por ejemplo leidas de la base de datos de la aplicacion. Lo que aqui
 * aparece son valores por defecto. Las variables env() son opcionales: si no existen, se usan
 * los valores de este archivo.
 *
 * Las URLs de Infile siguen siendo ficticias (.invalid) hasta confirmar sus endpoints en F3.
 */
return [

    // Opcional. Driver por defecto: infile | digifact.
    'default' => env('FEL_GT_DEFAULT_DRIVER', 'infile'),

    // Opcional. Ambiente por defecto: pruebas | produccion.
    'environment' => env('FEL_GT_ENVIRONMENT', 'pruebas'),

    'drivers' => [

        'infile' => [
            'urls' => [
                'pruebas' => 'https://infile-pruebas.invalid',
                'produccion' => 'https://infile-produccion.invalid',
            ],
            // Rutas relativas a la URL base. Las marcadas "por confirmar" salen del manual de Infile
            // y deben verificarse en F3 (docs/DECISIONES-F3.md); la de anulacion viene del manual de consumo.
            'paths' => [
                'unified' => '/por-confirmar/proceso-unificado',
                'sign' => '/por-confirmar/firma',
                'certify' => '/por-confirmar/certificacion',
                'void' => '/fel/anulacion/v2/dte/',
            ],
            'flow' => 'unificado', // unificado | separado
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

    // Opcional. Almacen de cache de Laravel para los tokens de Digifact; sin valor, memoria del proceso.
    'token_cache_store' => env('FEL_GT_CACHE_STORE'),

    // Opcional. Canal de log de Laravel; sin valor, no se registra nada.
    'logging' => [
        'channel' => env('FEL_GT_LOG_CHANNEL'),
        'detail' => false,
    ],

];
