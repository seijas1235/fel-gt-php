<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Unit\Drivers\Digifact;

use DateTimeImmutable;
use DateTimeZone;
use Technovation\FelGt\Data\Address;
use Technovation\FelGt\Data\Complement;
use Technovation\FelGt\Data\DigifactCredentials;
use Technovation\FelGt\Data\Document;
use Technovation\FelGt\Data\Issuer;
use Technovation\FelGt\Data\Item;
use Technovation\FelGt\Data\Phrase;
use Technovation\FelGt\Data\ReferenceNote;
use Technovation\FelGt\Data\Receiver;
use Technovation\FelGt\Data\Tax;
use Technovation\FelGt\Enums\Currency;
use Technovation\FelGt\Enums\DocumentType;
use Technovation\FelGt\Enums\Environment;
use Technovation\FelGt\Enums\IdentificationType;
use Technovation\FelGt\Enums\ItemType;
use Technovation\FelGt\Enums\PricePolicy;
use Technovation\FelGt\Enums\VatAffiliation;
use Technovation\FelGt\Support\IdempotencyKey;

/**
 * Datos ficticios para las pruebas de Digifact. Ningún NIT, nombre, correo ni credencial es real.
 */
final class DigifactFixtures
{
    public const ISSUER_NIT = '1234567-9';
    public const SECOND_ISSUER_NIT = '9876543-2';
    public const RECEIVER_NIT = '7654321-8';
    public const USER = 'USUARIO-FICTICIO';
    public const PASSWORD = 'CLAVE-FICTICIA-SECRETA';
    public const AUTH_UUID = '00000000-0000-4000-8000-00000000d001';
    public const ORIGIN_UUID = '00000000-0000-4000-8000-00000000a001';
    public const TOKEN = 'TOKEN-FICTICIO-001';

    public const BASE = 'https://testnucgt.digifact.com/api';
    public const LOGIN = self::BASE . '/login/get_token';
    public const CERTIFY = self::BASE . '/v2/transform/nuc_json';
    public const VOID = self::BASE . '/CancelFelGT';
    public const DOCUMENT = self::BASE . '/GetDocument';
    public const CREDIT_NOTE_TOTAL = self::BASE . '/cert/ncredtotal';

    /**
     * @return array<string, mixed> sección `drivers.digifact` de config/fel-gt.php
     */
    public static function config(array $overrides = []): array
    {
        $config = require dirname(__DIR__, 4) . '/config/fel-gt.php';

        return array_replace_recursive($config['drivers']['digifact'], ['retry_sleep_ms' => 0], $overrides);
    }

    public static function credentials(string $nit = self::ISSUER_NIT, string $user = self::USER): DigifactCredentials
    {
        return new DigifactCredentials($nit, $user, self::PASSWORD, Environment::Test);
    }

    public static function json(string $name): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/Fixtures/digifact/' . $name);
    }

    public static function issuer(string $nit = self::ISSUER_NIT): Issuer
    {
        return new Issuer(
            taxId: $nit,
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

    public static function item(string $description = 'Servicio ficticio', string $unitPrice = '112.00'): Item
    {
        return new Item(
            type: ItemType::Service,
            description: $description,
            quantity: '2',
            unit: 'UNI',
            unitPrice: $unitPrice,
            discount: '0',
            taxes: [Tax::ivaAfecto()],
        );
    }

    /**
     * Documento válido por tipo soportado. Los campos se sobrescriben por nombre.
     *
     * @param array<string, mixed> $overrides
     */
    public static function document(DocumentType $type = DocumentType::Invoice, array $overrides = []): Document
    {
        $defaults = [
            'type' => $type,
            'issuedAt' => new DateTimeImmutable('2026-12-17 10:00:00', new DateTimeZone('America/Guatemala')),
            'currency' => Currency::Quetzal,
            'issuer' => self::issuer(),
            'receiver' => self::receiver(),
            'items' => [self::item()],
            'reference' => new IdempotencyKey('TEST-' . $type->value . '-0001'),
            'pricePolicy' => PricePolicy::VatIncluded,
            'phrases' => in_array($type, [DocumentType::Invoice, DocumentType::CambiariaInvoice], true) ? [new Phrase(1, 1)] : [],
            'referenceNote' => in_array($type, [DocumentType::CreditNote, DocumentType::DebitNote], true)
                ? self::referenceNote()
                : null,
            'complements' => self::complementsFor($type),
        ];

        return new Document(...array_replace($defaults, $overrides));
    }

    public static function referenceNote(): ReferenceNote
    {
        return new ReferenceNote(
            self::ORIGIN_UUID,
            'FIC',
            '99',
            new DateTimeImmutable('2026-12-01 09:00:00', new DateTimeZone('America/Guatemala')),
            'Devolución ficticia',
        );
    }

    /**
     * @return list<Complement>
     */
    private static function complementsFor(DocumentType $type): array
    {
        return match ($type) {
            DocumentType::CambiariaInvoice => [new Complement('Cambiaria', [
                'NumeroAbono.1' => '1',
                'FechaVencimiento.1' => '2027-01-15',
                'MontoAbono.1' => '112.00',
                'NumeroAbono.2' => '2',
                'FechaVencimiento.2' => '2027-02-15',
                'MontoAbono.2' => '112.00',
            ])],
            DocumentType::SpecialInvoice => [new Complement('Especial', [
                'RetencionISR' => '11.20',
                'RetencionIVA' => '24.00',
                'TotalMenosRetenciones' => '188.80',
            ])],
            default => [],
        };
    }

    /**
     * Respuesta de certificación con XML ficticio en base64.
     */
    public static function certifiedXmlBase64(): string
    {
        return base64_encode('<dte:GTDocumento>FICTICIO</dte:GTDocumento>');
    }
}
