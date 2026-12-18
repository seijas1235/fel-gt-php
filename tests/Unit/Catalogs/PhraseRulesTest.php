<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Unit\Catalogs;

use PHPUnit\Framework\TestCase;
use Technovation\FelGt\Catalogs\PhraseRules;
use Technovation\FelGt\Data\Complement;
use Technovation\FelGt\Data\Document;
use Technovation\FelGt\Data\Phrase;
use Technovation\FelGt\Enums\DocumentType;
use Technovation\FelGt\Tests\Unit\Drivers\Infile\InfileFixtures;

final class PhraseRulesTest extends TestCase
{
    public function test_fpeq_and_fcap_require_phrase_3_1(): void
    {
        $expectedErrors = [
            'FPEQ' => ['documento.frases: falta la frase 3/1 requerida en FPEQ'],
            'FCAP' => ['documento.frases: falta la frase 3/1 requerida en FCAP'],
        ];

        foreach (['FPEQ' => DocumentType::SmallTaxpayerInvoice, 'FCAP' => DocumentType::SmallTaxpayerCambiaria] as $code => $type) {
            $this->assertSame($expectedErrors[$code], (new PhraseRules())->check($this->document($type, [new Phrase(1, 1)])));
            $this->assertSame([], (new PhraseRules())->check($this->document($type, [new Phrase(3, 1)])));
        }
    }

    public function test_fact_does_not_require_phrase_3_1_but_requires_phrase_1(): void
    {
        $this->assertSame(
            ['documento.frases: falta la frase de tipo 1 requerida en FACT'],
            (new PhraseRules())->check($this->document(DocumentType::Invoice, [new Phrase(3, 1)])),
        );
        $this->assertSame([], (new PhraseRules())->check($this->document(DocumentType::Invoice, [new Phrase(1, 1)])));
    }

    public function test_receipt_only_accepts_its_exempt_scenarios(): void
    {
        $this->assertSame([], (new PhraseRules())->check($this->document(DocumentType::Receipt, [new Phrase(4, 6)])));
        $this->assertSame(
            ['frase 4/1: no permitida en recibos (RECI)'],
            (new PhraseRules())->check($this->document(DocumentType::Receipt, [new Phrase(4, 1)])),
        );
    }

    public function test_air_ticket_scenario_is_limited_to_invoice_and_note_types(): void
    {
        $this->assertSame([], (new PhraseRules())->check($this->document(DocumentType::CambiariaInvoice, [new Phrase(1, 1), new Phrase(4, 21)], [
            new Complement('Cambiaria', ['NumeroAbono.1' => '1', 'FechaVencimiento.1' => '2027-01-15', 'MontoAbono.1' => '1.00']),
        ])));
        $this->assertSame(
            ['frase 4/21: solo permitida en FACT, FCAM, NCRE y NDEB'],
            (new PhraseRules())->check($this->document(DocumentType::SmallTaxpayerInvoice, [new Phrase(3, 1), new Phrase(4, 21)])),
        );
    }

    public function test_export_complement_requires_phrase_4_1(): void
    {
        $errors = (new PhraseRules())->check($this->document(DocumentType::Invoice, [new Phrase(1, 1)], [
            new Complement('Exportacion', ['INCOTERM' => 'EXW']),
        ]));

        $this->assertSame(['documento.frases: la exportación exige la frase 4/1'], $errors);
    }

    /**
     * @param list<Phrase> $phrases
     * @param list<Complement> $complements
     */
    private function document(DocumentType $type, array $phrases, array $complements = []): Document
    {
        return InfileFixtures::document([
            'type' => $type,
            'phrases' => $phrases,
            'complements' => $complements,
            'referenceNote' => null,
        ]);
    }
}
