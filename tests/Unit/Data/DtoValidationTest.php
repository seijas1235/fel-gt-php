<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Unit\Data;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Technovation\FelGt\Data\Address;
use Technovation\FelGt\Data\Document;
use Technovation\FelGt\Data\IssueResult;
use Technovation\FelGt\Data\Issuer;
use Technovation\FelGt\Data\Item;
use Technovation\FelGt\Data\Phrase;
use Technovation\FelGt\Data\ReferenceNote;
use Technovation\FelGt\Data\Receiver;
use Technovation\FelGt\Data\Tax;
use Technovation\FelGt\Data\VoidRequest;
use Technovation\FelGt\Enums\Currency;
use Technovation\FelGt\Enums\DocumentType;
use Technovation\FelGt\Enums\IdentificationType;
use Technovation\FelGt\Enums\ItemType;
use Technovation\FelGt\Enums\TaxType;
use Technovation\FelGt\Enums\VatAffiliation;
use Technovation\FelGt\Exceptions\ValidationException;
use Technovation\FelGt\Support\IdempotencyKey;

final class DtoValidationTest extends TestCase
{
    public function test_tax_exempt_must_not_carry_rate_or_amount(): void
    {
        $this->expectException(ValidationException::class);

        new Tax(TaxType::Iva, Tax::UNIT_EXEMPT, '0.12');
    }

    public function test_tax_taxable_requires_exactly_one_rate_or_amount(): void
    {
        $this->assertThrows(fn () => new Tax(TaxType::Iva, Tax::UNIT_TAXABLE));
        $this->assertThrows(fn () => new Tax(TaxType::Iva, Tax::UNIT_TAXABLE, '0.12', '1.00'));
    }

    public function test_tax_rate_and_unit_code_limits(): void
    {
        $this->assertThrows(fn () => new Tax(TaxType::Iva, Tax::UNIT_TAXABLE, '1.5'));
        $this->assertThrows(fn () => new Tax(TaxType::Iva, Tax::UNIT_TAXABLE, '0'));
        $this->assertThrows(fn () => new Tax(TaxType::Iva, Tax::UNIT_TAXABLE, 'doce'));
        $this->assertThrows(fn () => new Tax(TaxType::Iva, '3', '0.12'));
        $this->assertThrows(fn () => new Tax(TaxType::TimbrePrensa, Tax::UNIT_TAXABLE, null, '-1'));
    }

    public function test_item_rejects_invalid_quantities_prices_and_taxes(): void
    {
        $this->assertThrows(fn () => $this->item(quantity: '0'));
        $this->assertThrows(fn () => $this->item(quantity: '-1'));
        $this->assertThrows(fn () => $this->item(unitPrice: '-0.01'));
        $this->assertThrows(fn () => $this->item(discount: 'x'));
        $this->assertThrows(fn () => $this->item(description: '  '));
        $this->assertThrows(fn () => $this->item(taxes: []));
    }

    public function test_item_allows_only_one_percentage_tax(): void
    {
        $this->assertThrows(fn () => $this->item(taxes: [Tax::ivaAfecto(), new Tax(TaxType::TurismoHospedaje, '1', '0.03')]));
    }

    public function test_receiver_validates_nit_cui_and_consumer_final(): void
    {
        $validNit = new Receiver(IdentificationType::Nit, '1234567-9', 'CLIENTE FICTICIO');
        $validCui = new Receiver(IdentificationType::Cui, '1234567890101', 'CLIENTE FICTICIO');
        $consumer = new Receiver(IdentificationType::ConsumerFinal, 'CF', 'CONSUMIDOR FINAL');

        $this->assertSame('1234567-9', $validNit->identifier);
        $this->assertSame('1234567890101', $validCui->identifier);
        $this->assertSame('CF', $consumer->identifier);

        $this->assertThrows(fn () => new Receiver(IdentificationType::Nit, '1234567-8', 'CLIENTE FICTICIO'));
        $this->assertThrows(fn () => new Receiver(IdentificationType::Cui, '1234567880101', 'CLIENTE FICTICIO'));
        $this->assertThrows(fn () => new Receiver(IdentificationType::ConsumerFinal, '1234567-9', 'CONSUMIDOR FINAL'));
        $this->assertThrows(fn () => new Receiver(IdentificationType::Passport, '', 'CLIENTE FICTICIO'));
        $this->assertThrows(fn () => new Receiver(IdentificationType::Nit, '1234567-9', ''));
        $this->assertThrows(fn () => new Receiver(IdentificationType::Nit, '1234567-9', 'CLIENTE FICTICIO', null, 'correo-malo'));
    }

    public function test_issuer_rejects_invalid_nit_and_email(): void
    {
        $address = new Address('Calle ficticia 1', 'Municipio ficticio', 'Departamento ficticio');

        $this->assertThrows(fn () => new Issuer('1234567-8', 'RAZON', 'COMERCIAL', '1', $address, VatAffiliation::General));
        $this->assertThrows(fn () => new Issuer('1234567-9', 'RAZON', 'COMERCIAL', '1', $address, VatAffiliation::General, 'correo-malo'));
        $this->assertThrows(fn () => new Issuer('1234567-9', 'RAZON', 'COMERCIAL', '1', $address, VatAffiliation::General, null, ['no-frase']));
    }

    public function test_address_and_phrase_are_validated(): void
    {
        $this->assertThrows(fn () => new Address('', 'Municipio', 'Departamento'));
        $this->assertThrows(fn () => new Phrase(0, 1));
        $this->assertThrows(fn () => new Phrase(1, 0));
        $this->assertSame(1, (new Phrase(1, 3, ['NumeroResolucion' => 'X']))->type);
    }

    public function test_idempotency_key_format(): void
    {
        $this->assertSame('FAC-000123_1', (new IdempotencyKey('FAC-000123_1'))->value);
        $this->assertThrows(fn () => new IdempotencyKey(''));
        $this->assertThrows(fn () => new IdempotencyKey('a b'));
        $this->assertThrows(fn () => new IdempotencyKey(str_repeat('a', 65)));
    }

    public function test_nabn_recibo_and_donation_receipt_without_items_are_rejected(): void
    {
        foreach ([DocumentType::CreditAdvice, DocumentType::Receipt, DocumentType::DonationReceipt] as $type) {
            $this->assertThrows(fn () => $this->document(type: $type, items: []));
        }
    }

    public function test_document_requires_items_and_reference_note_for_credit_and_debit_notes(): void
    {
        $this->assertThrows(fn () => $this->document(items: []));
        $this->assertThrows(fn () => $this->document(type: DocumentType::CreditNote));
        $this->assertThrows(fn () => $this->document(type: DocumentType::DebitNote));

        $note = new ReferenceNote(
            '00000000-0000-4000-8000-000000000001',
            'A',
            '100',
            new DateTimeImmutable('2026-12-01'),
            'Devolución de producto',
        );
        $credit = $this->document(type: DocumentType::CreditNote, referenceNote: $note);

        $this->assertSame(DocumentType::CreditNote, $credit->type);
    }

    public function test_document_stores_issue_date_in_guatemala_time(): void
    {
        $document = $this->document(issuedAt: new DateTimeImmutable('2026-12-17 12:00:00', new \DateTimeZone('UTC')));

        $this->assertSame('America/Guatemala', $document->issuedAt->getTimezone()->getName());
        $this->assertSame('2026-12-17 06:00:00', $document->issuedAt->format('Y-m-d H:i:s'));
    }

    public function test_reference_note_and_void_request_validate_uuid(): void
    {
        $this->assertThrows(fn () => new ReferenceNote('no-es-uuid', 'A', '1', new DateTimeImmutable(), 'Motivo'));
        $this->assertThrows(fn () => new VoidRequest('no-es-uuid', 'Error', new DateTimeImmutable()));
        $this->assertThrows(fn () => new VoidRequest('00000000-0000-4000-8000-000000000001', ' ', new DateTimeImmutable()));
    }

    public function test_successful_issue_result_requires_uuid_and_redacts_response(): void
    {
        $this->assertThrows(fn () => new IssueResult(true, '', 'A', '1', null));

        $result = new IssueResult(
            success: false,
            uuid: '',
            series: '',
            number: '',
            certifiedAt: null,
            response: ['nit' => '1234567-9', 'mensaje' => 'rechazado'],
        );

        $this->assertSame('***', $result->response['nit']);
        $this->assertSame('rechazado', $result->response['mensaje']);
    }

    public function test_item_without_tax_requires_the_explicit_flag_and_no_taxes(): void
    {
        $withoutTax = new Item(ItemType::Good, 'Producto exento de IVA', '1', 'UND', '10.00', '0', [], true);

        $this->assertSame([], $withoutTax->taxes);
        $this->assertTrue($withoutTax->withoutTax);
        $this->assertThrows(fn () => $this->item(taxes: []));
        $this->assertThrows(fn () => new Item(ItemType::Good, 'Producto', '1', 'UND', '10.00', '0', [Tax::ivaAfecto()], true));
    }

    public function test_document_accepts_items_without_tax_only_in_allowed_types(): void
    {
        $withoutTax = new Item(ItemType::Good, 'Producto simplificado', '1', 'UND', '10.00', '0', [], true);

        foreach ([DocumentType::SmallTaxpayerInvoice, DocumentType::SmallTaxpayerCambiaria, DocumentType::CreditAdvice, DocumentType::Receipt, DocumentType::DonationReceipt] as $type) {
            $this->assertSame($type, $this->document(type: $type, items: [$withoutTax])->type);
        }

        $this->assertThrows(fn () => $this->document(type: DocumentType::Invoice, items: [$withoutTax]));
        $this->assertThrows(fn () => $this->document(type: DocumentType::CreditNote, items: [$withoutTax], referenceNote: $this->note()));
        $this->assertThrows(fn () => $this->document(type: DocumentType::SpecialInvoice, items: [$withoutTax]));
    }

    public function test_allows_items_without_tax_matches_the_matrix(): void
    {
        $allowed = [DocumentType::SmallTaxpayerInvoice, DocumentType::SmallTaxpayerCambiaria, DocumentType::CreditAdvice, DocumentType::Receipt, DocumentType::DonationReceipt];

        foreach (DocumentType::cases() as $type) {
            $this->assertSame(in_array($type, $allowed, true), $type->allowsItemsWithoutTax(), $type->value);
        }
    }

    private function note(): ReferenceNote
    {
        return new ReferenceNote(
            '00000000-0000-4000-8000-000000000001',
            'A',
            '100',
            new DateTimeImmutable('2026-12-01'),
            'Devolución de producto',
        );
    }

    private function assertThrows(callable $callback): void
    {
        try {
            $callback();
        } catch (ValidationException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('Se esperaba ValidationException.');
    }

    /**
     * @param list<Tax>|null $taxes
     */
    private function item(
        string $quantity = '1',
        string $unitPrice = '10.00',
        string $discount = '0',
        string $description = 'Producto de prueba',
        ?array $taxes = null,
    ): Item {
        return new Item(
            type: ItemType::Good,
            description: $description,
            quantity: $quantity,
            unit: 'UND',
            unitPrice: $unitPrice,
            discount: $discount,
            taxes: $taxes ?? [Tax::ivaAfecto()],
        );
    }

    /**
     * @param list<Item>|null $items
     */
    private function document(
        DocumentType $type = DocumentType::Invoice,
        ?array $items = null,
        ?ReferenceNote $referenceNote = null,
        ?DateTimeImmutable $issuedAt = null,
    ): Document {
        return new Document(
            type: $type,
            issuedAt: $issuedAt ?? new DateTimeImmutable('2026-12-17 10:00:00'),
            currency: Currency::Quetzal,
            issuer: new Issuer(
                taxId: '1234567-9',
                legalName: 'EMPRESA FICTICIA SA',
                tradeName: 'EMPRESA FICTICIA',
                establishmentCode: '1',
                address: new Address('Calle ficticia 1', 'Municipio ficticio', 'Departamento ficticio'),
                vatAffiliation: VatAffiliation::General,
            ),
            receiver: new Receiver(IdentificationType::ConsumerFinal, 'CF', 'CONSUMIDOR FINAL'),
            items: $items ?? [$this->item()],
            reference: new IdempotencyKey('PRUEBA-0001'),
            referenceNote: $referenceNote,
        );
    }
}
