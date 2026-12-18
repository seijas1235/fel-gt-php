<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Unit\Drivers\Infile;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Technovation\FelGt\Data\VoidRequest;
use Technovation\FelGt\Drivers\Infile\AnnulmentXmlBuilder;
use Technovation\FelGt\Exceptions\ValidationException;

final class AnnulmentXmlBuilderTest extends TestCase
{
    private const UUID = '00000000-0000-4000-8000-000000000001';

    private const ANNULMENT_NAMESPACE = 'http://www.sat.gob.gt/dte/fel/0.1.0';

    public function test_annulment_matches_the_anonymized_reference_structure(): void
    {
        $xml = (new AnnulmentXmlBuilder(InfileFixtures::settings()))->build($this->request());

        $actual = InfileFixtures::xpath($xml, self::ANNULMENT_NAMESPACE);
        $expected = InfileFixtures::xpath(InfileFixtures::fixture('anulacion-referencia.xml'), self::ANNULMENT_NAMESPACE);

        $this->assertSame('0.1', InfileFixtures::value($actual, '/*/@Version'));
        $this->assertSame(
            'http://www.sat.gob.gt/dte/fel/0.1.0',
            (string) $actual->evaluate('namespace-uri(/*)')
        );

        foreach (['NumeroDocumentoAAnular', 'NITEmisor', 'IDReceptor', 'FechaEmisionDocumentoAnular', 'FechaHoraAnulacion', 'MotivoAnulacion'] as $attribute) {
            $this->assertSame(
                InfileFixtures::value($expected, "//dte:DatosGenerales/@{$attribute}"),
                InfileFixtures::value($actual, "//dte:DatosGenerales/@{$attribute}"),
                $attribute
            );
        }

        $this->assertSame('DatosCertificados', InfileFixtures::value($actual, '//dte:AnulacionDTE/@ID'));
        $this->assertSame('DatosAnulacion', InfileFixtures::value($actual, '//dte:DatosGenerales/@ID'));
    }

    public function test_annulment_requires_the_issuer_receiver_and_original_date(): void
    {
        $builder = new AnnulmentXmlBuilder(InfileFixtures::settings());

        foreach ([
            new VoidRequest(self::UUID, 'Motivo ficticio', $this->date()),
            new VoidRequest(self::UUID, 'Motivo ficticio', $this->date(), InfileFixtures::ISSUER_NIT),
            new VoidRequest(self::UUID, 'Motivo ficticio', $this->date(), 'NIT-NO-VALIDO', InfileFixtures::RECEIVER_NIT, $this->date()),
        ] as $request) {
            try {
                $builder->build($request);
                $this->fail('Se esperaba ValidationException.');
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_annulment_reason_with_special_characters_is_escaped(): void
    {
        $request = new VoidRequest(
            self::UUID,
            'Motivo "A" & <B>',
            $this->date(),
            InfileFixtures::ISSUER_NIT,
            InfileFixtures::RECEIVER_NIT,
            $this->date(),
        );

        $xpath = InfileFixtures::xpath((new AnnulmentXmlBuilder(InfileFixtures::settings()))->build($request), self::ANNULMENT_NAMESPACE);

        $this->assertSame('Motivo "A" & <B>', InfileFixtures::value($xpath, '//dte:DatosGenerales/@MotivoAnulacion'));
    }

    private function request(): VoidRequest
    {
        return new VoidRequest(
            self::UUID,
            'Error de digitacion ficticio',
            new DateTimeImmutable('2026-12-17 10:00:00', new DateTimeZone('America/Guatemala')),
            InfileFixtures::ISSUER_NIT,
            InfileFixtures::RECEIVER_NIT,
            new DateTimeImmutable('2026-12-10 09:00:00', new DateTimeZone('America/Guatemala')),
        );
    }

    private function date(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-10 09:00:00', new DateTimeZone('America/Guatemala'));
    }

}
