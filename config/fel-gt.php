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
            'flow' => 'unificado',
            'timeout' => 30,
            'retries' => 2,
            'retry_sleep_ms' => 500,
        ],

        'digifact' => [
            'urls' => [
                'pruebas' => 'https://digifact-pruebas.invalid',
                'produccion' => 'https://digifact-produccion.invalid',
            ],
            'timeout' => 30,
            'retries' => 2,
            'retry_sleep_ms' => 500,
        ],

    ],

    'token_cache_store' => env('FEL_GT_CACHE_STORE'),

    'logging' => [
        'channel' => env('FEL_GT_LOG_CHANNEL'),
        'detail' => false,
    ],

];
