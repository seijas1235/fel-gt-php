<?php

declare(strict_types=1);

/*
 * Configuracion de techpos/fel-gt. No contiene secretos: las credenciales las entrega
 * la aplicacion por llamada o desde su resolver de emisores.
 * Las URLs son ficticias (.invalid) hasta confirmar los endpoints en F3 y F4.
 */
return [

    'default' => env('FEL_GT_DEFAULT_DRIVER', 'infile'),

    'environment' => env('FEL_GT_ENVIRONMENT', 'pruebas'),

    'drivers' => [

        'infile' => [
            'urls' => [
                'pruebas' => 'https://infile-pruebas.invalid',
                'produccion' => 'https://infile-produccion.invalid',
            ],
            // Rutas relativas a la URL base. Las marcadas «por confirmar» salen del manual de Infile
            // y deben verificarse en F3 (docs/DECISIONES-F3.md); la de anulación viene del manual de consumo.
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
            // URLs ficticias: las reales están en los repos de referencia y se confirman en el ambiente de pruebas (docs/DECISIONES-F4.md).
            'urls' => [
                'pruebas' => 'https://digifact-pruebas.invalid',
                'produccion' => 'https://digifact-produccion.invalid',
            ],
            // Rutas relativas a la URL base. «por-confirmar» = solo en un repo de referencia o sin verificar en pruebas.
            'paths' => [
                'login' => '/login/get_token',                 // por-confirmar: verificada en pruebas por kakaw
                'certify' => '/v2/transform/nuc_json',         // por-confirmar: verificada en pruebas por kakaw
                'void' => '/CancelFelGT',                      // por-confirmar: anulación no verificada en pruebas
                'document' => '/GetDocument',                  // por-confirmar: verificada en pruebas por kakaw
                'credit_note_total' => '/cert/ncredtotal',     // por-confirmar: verificada en pruebas por kakaw
            ],
            'timeout' => 30,
            'retries' => 2,
            'retry_sleep_ms' => 500,
            'cache_margin_seconds' => 300,   // la sesión en caché se renueva 5 minutos antes de vencer
            'cache_default_seconds' => 3600, // vigencia supuesta si el login no trae `expira_en`
        ],

    ],

    'token_cache_store' => env('FEL_GT_CACHE_STORE'),

    'logging' => [
        'channel' => env('FEL_GT_LOG_CHANNEL'),
        'detail' => false,
    ],

];
