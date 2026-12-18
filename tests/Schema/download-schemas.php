<?php

declare(strict_types=1);

if (array_slice($argv, 1) !== [] && array_slice($argv, 1) !== ['--nuc']) {
    fwrite(STDERR, "Uso: php tests/Schema/download-schemas.php [--nuc]\n");
    exit(1);
}

$fixtures = dirname(__DIR__) . '/Fixtures';
$xsdHashes = [
    'GT_Documento-0.2.0.xsd' => 'ff6ac686afa49f63924cc5903706d415100038277ff6212619f21cbce4f6c251',
    'xmldsig-core-schema.xsd' => '35cf8197da812c85e40d57891b35c94187569ed474a2dac813ce5090dafcd35c',
];

foreach ($xsdHashes as $name => $sha256) {
    $path = $fixtures . '/xsd/' . $name;
    if (!is_file($path) || hash_file('sha256', $path) !== $sha256) {
        fwrite(STDERR, "$name falta o su SHA-256 no coincide con la copia oficial.\n");
        exit(1);
    }
    fwrite(STDOUT, "$name verificado.\n");
}

if (!isset($argv[1])) {
    exit(0);
}

$name = 'NUCSchema.json';
$sha256 = '1054b9c8cb06cdc8c771a36308cf52a6f9ce91ac3be8172948b88e6a5f448067';
$directory = $fixtures . '/schemas';
$destination = $directory . '/' . $name;

if (is_file($destination) && hash_file('sha256', $destination) === $sha256) {
    fwrite(STDOUT, "$name verificado.\n");
    exit(0);
}

if (!extension_loaded('curl')) {
    fwrite(STDERR, "Activa la extensión curl de PHP para descargar $name.\n");
    exit(1);
}

$url = 'https://documentacion.digifact.com/schemas/gt/NUCSchema.json';
$request = curl_init($url);
curl_setopt_array($request, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FAILONERROR => true,
    CURLOPT_TIMEOUT => 30,
]);
$contents = curl_exec($request);
if (!is_string($contents)) {
    fwrite(STDERR, "No se pudo descargar $name: " . curl_error($request) . "\n");
    exit(1);
}

if (hash('sha256', $contents) !== $sha256) {
    fwrite(STDERR, "El SHA-256 de $name no coincide con la versión verificada.\n");
    exit(1);
}

if (!is_dir($directory) && !mkdir($directory) && !is_dir($directory)) {
    exit(1);
}

$temporary = tempnam(dirname($destination), '.schema-');
if ($temporary === false) {
    exit(1);
}

try {
    $saved = file_put_contents($temporary, $contents) === strlen($contents)
        && rename($temporary, $destination);
} finally {
    if (is_file($temporary)) {
        unlink($temporary);
    }
}

if (!$saved) {
    fwrite(STDERR, "No se pudo guardar $name.\n");
    exit(1);
}

fwrite(STDOUT, "$name descargado y verificado.\n");
