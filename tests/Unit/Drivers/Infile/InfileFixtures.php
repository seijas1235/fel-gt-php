<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Unit\Drivers\Infile;

use DateTimeImmutable;
use DateTimeZone;
use DOMDocument;
use DOMXPath;
use Technovation\FelGt\Data\Address;
use Technovation\FelGt\Data\Document;
use Technovation\FelGt\Data\InfileCredentials;
use Technovation\FelGt\Data\Issuer;
use Technovation\FelGt\Data\Item;
use Technovation\FelGt\Data\Phrase;
use Technovation\FelGt\Data\Receiver;
use Technovation\FelGt\Data\Tax;
use Technovation\FelGt\Drivers\Infile\InfileSettings;
use Technovation\FelGt\Enums\Currency;
use Technovation\FelGt\Enums\DocumentType;
use Technovation\FelGt\Enums\Environment;
use Technovation\FelGt\Enums\IdentificationType;
use Technovation\FelGt\Enums\ItemType;
use Technovation\FelGt\Enums\PricePolicy;
use Technovation\FelGt\Enums\TaxType;
use Technovation\FelGt\Enums\VatAffiliation;
use Technovation\FelGt\Support\IdempotencyKey;

/**
 * Datos ficticios para las pruebas de Infile. Ningún NIT, nombre, correo ni credencial es real.
 */
final class InfileFixtures
{
    public const ISSUER_NIT = '1234567-9';
    public const RECEIVER_NIT = '7654321-8';
    public const USER = 'USUARIO-FICTICIO';
    public const SIGNING_KEY = 'LLAVE-FIRMA-FICTICIA';
    public const API_KEY = 'LLAVE-API-FICTICIA';
    public const IDENTIFIER = 'IDENT-FICTICIO';

    /**
     * @return array<string, mixed> sección `drivers.infile` de config/fel-gt.php
     */
    public static function config(array $overrides = []): array
    {
        $config = require dirname(__DIR__, 4) . '/config/fel-gt.php';

        // Hosts ficticios (las pruebas no salen a la red) con las rutas reales de la configuracion. El
        // proceso unificado no esta en el manual de Infile: las pruebas del flujo unificado usan una ruta propia.
        $testing = [
            'urls' => ['pruebas' => 'https://infile-pruebas.invalid', 'produccion' => 'https://infile-produccion.invalid'],
            'sign_urls' => ['pruebas' => 'https://firmador-pruebas.invalid', 'produccion' => 'https://firmador-produccion.invalid'],
            'paths' => ['unified' => '/proceso-unificado'],
            'flow' => 'unificado',
        ];

        return array_replace_recursive($config['drivers']['infile'], $testing, $overrides);
    }

    public static function settings(array $overrides = []): InfileSettings
    {
        return InfileSettings::fromArray(self::config($overrides));
    }

    public static function credentials(Environment $environment = Environment::Test): InfileCredentials
    {
        return new InfileCredentials(self::USER, self::SIGNING_KEY, self::API_KEY, self::IDENTIFIER, $environment);
    }

    public static function issuer(): Issuer
    {
        return new Issuer(
            taxId: self::ISSUER_NIT,
            legalName: 'EMISOR FICTICIO SOCIEDAD ANONIMA',
            tradeName: 'EMISOR FICTICIO',
            establishmentCode: '1',
            address: new Address('Calle ficticia 1-23', 'Municipio ficticio', 'Departamento ficticio', '01001'),
            vatAffiliation: VatAffiliation::General,
            email: 'emisor@example.test',
        );
    }

    public static function receiver(): Receiver
    {
        return new Receiver(
            identificationType: IdentificationType::Nit,
            identifier: self::RECEIVER_NIT,
            name: 'CLIENTE FICTICIO',
            address: new Address('Avenida ficticia 4-56', 'Municipio ficticio', 'Departamento ficticio'),
            email: 'cliente@example.test',
        );
    }

    /**
     * @param list<Tax>|null $taxes
     */
    public static function item(string $unitPrice = '112.00', ?array $taxes = null, string $quantity = '2'): Item
    {
        return new Item(
            type: ItemType::Good,
            description: 'Producto ficticio',
            quantity: $quantity,
            unit: 'UND',
            unitPrice: $unitPrice,
            discount: '0',
            taxes: $taxes ?? [Tax::ivaAfecto()],
        );
    }

    /**
     * Documento válido por defecto (FACT, GTQ, IVA incluido). Cualquier campo se sobrescribe por nombre.
     *
     * @param array<string, mixed> $overrides
     */
    public static function document(array $overrides = []): Document
    {
        $defaults = [
            'type' => DocumentType::Invoice,
            'issuedAt' => new DateTimeImmutable('2026-12-17 10:00:00', new DateTimeZone('America/Guatemala')),
            'currency' => Currency::Quetzal,
            'issuer' => self::issuer(),
            'receiver' => self::receiver(),
            'items' => [self::item()],
            'reference' => new IdempotencyKey('TEST-0001'),
            'pricePolicy' => PricePolicy::VatIncluded,
            'phrases' => [new Phrase(1, 1)],
        ];

        return new Document(...array_replace($defaults, $overrides));
    }

    public const DTE_NAMESPACE = 'http://www.sat.gob.gt/dte/fel/0.2.0';

    /**
     * Documento XML con el namespace `dte` registrado para consultas XPath.
     */
    public static function xpath(string $xml, string $dteNamespace = self::DTE_NAMESPACE): DOMXPath
    {
        $dom = new DOMDocument();
        $dom->loadXML($xml);

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('dte', $dteNamespace);
        $xpath->registerNamespace('cex', 'http://www.sat.gob.gt/face2/ComplementoExportacion/0.1.0');
        $xpath->registerNamespace('cfc', 'http://www.sat.gob.gt/face2/ComplementoCambiaria/0.1.0');
        $xpath->registerNamespace('cfe', 'http://www.sat.gob.gt/face2/ComplementoEspecial/0.1.0');
        $xpath->registerNamespace('cno', 'http://www.sat.gob.gt/face2/ComplementoReferenciaNota/0.1.0');

        return $xpath;
    }

    public static function value(DOMXPath $xpath, string $expression): string
    {
        return trim((string) $xpath->evaluate('string(' . $expression . ')'));
    }

    public static function fixture(string $name): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/Fixtures/infile/' . $name);
    }
}
