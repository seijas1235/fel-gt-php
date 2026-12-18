<?php

declare(strict_types=1);

namespace Technovation\FelGt\Testing;

use DateTimeImmutable;
use DOMDocument;
use PHPUnit\Framework\Assert;
use Technovation\FelGt\Contracts\Credentials;
use Technovation\FelGt\Contracts\Provider;
use Technovation\FelGt\Data\Document;
use Technovation\FelGt\Data\DocumentStatus;
use Technovation\FelGt\Data\IssueResult;
use Technovation\FelGt\Data\VoidRequest;
use Technovation\FelGt\Data\VoidResult;
use Technovation\FelGt\Enums\DocumentState;
use Technovation\FelGt\Enums\DocumentType;
use Technovation\FelGt\Support\GuatemalaClock;
use Technovation\FelGt\Tax\TaxCalculator;

/**
 * Driver falso para pruebas de aplicaciones. No hace HTTP.
 * Requiere PHPUnit en el proyecto que lo use (solo para assertIssued).
 */
final class FakeProvider implements Provider
{
    /**
     * @var list<Document>
     */
    private array $issued = [];

    /**
     * @var list<VoidRequest>
     */
    private array $voided = [];

    /**
     * @var list<string>
     */
    private array $uuids = [];

    public function issue(Document $document, Credentials $credentials): IssueResult
    {
        $this->issued[] = $document;
        $certifiedAt = GuatemalaClock::now();
        $uuid = sprintf('00000000-0000-4000-8000-%012d', count($this->issued));
        $this->uuids[] = $uuid;

        return new IssueResult(
            success: true,
            uuid: $uuid,
            series: 'FAKE',
            number: (string) count($this->issued),
            certifiedAt: $certifiedAt,
            certifiedXml: $this->certifiedXml($document, $uuid, (string) count($this->issued), $certifiedAt),
        );
    }

    /**
     * XML certificado ficticio con la estructura minima que leen los consumidores (libros de IVA):
     * DatosGenerales, Totales/TotalImpuestos y GranTotal calculados con el redondeo por defecto, y una
     * certificacion y firma ficticias. No valida contra el XSD de la SAT.
     */
    private function certifiedXml(Document $document, string $uuid, string $number, DateTimeImmutable $certifiedAt): string
    {
        $namespace = 'http://www.sat.gob.gt/dte/fel/0.2.0';
        $totals = (new TaxCalculator())->calculateDocument($document);

        $dom = new DOMDocument('1.0', 'UTF-8');
        $root = $dom->createElementNS($namespace, 'dte:GTDocumento');
        $root->setAttribute('Version', '0.1');
        $dom->appendChild($root);

        $sat = $dom->createElementNS($namespace, 'dte:SAT');
        $sat->setAttribute('ClaseDocumento', 'dte');
        $root->appendChild($sat);

        $dte = $dom->createElementNS($namespace, 'dte:DTE');
        $dte->setAttribute('ID', 'DatosCertificados');
        $sat->appendChild($dte);

        $emission = $dom->createElementNS($namespace, 'dte:DatosEmision');
        $emission->setAttribute('ID', 'DatosEmision');
        $dte->appendChild($emission);

        $general = $dom->createElementNS($namespace, 'dte:DatosGenerales');
        $general->setAttribute('Tipo', $document->type->value);
        $general->setAttribute('FechaHoraEmision', $document->issuedAt->format('Y-m-d\TH:i:sP'));
        $general->setAttribute('CodigoMoneda', $document->currency->value);
        $emission->appendChild($general);

        $emitter = $dom->createElementNS($namespace, 'dte:Emisor');
        $emitter->setAttribute('NITEmisor', $document->issuer->taxId);
        $emission->appendChild($emitter);

        $totalsElement = $dom->createElementNS($namespace, 'dte:Totales');
        $emission->appendChild($totalsElement);

        if ($totals->taxTotals !== []) {
            $taxTotals = $dom->createElementNS($namespace, 'dte:TotalImpuestos');
            $totalsElement->appendChild($taxTotals);

            foreach ($totals->taxTotals as $name => $amount) {
                $tax = $dom->createElementNS($namespace, 'dte:TotalImpuesto');
                $tax->setAttribute('NombreCorto', (string) $name);
                $tax->setAttribute('TotalMontoImpuesto', $amount);
                $taxTotals->appendChild($tax);
            }
        }

        $totalsElement->appendChild($dom->createElementNS($namespace, 'dte:GranTotal', $totals->grandTotal));

        $certification = $dom->createElementNS($namespace, 'dte:Certificacion');
        $dte->appendChild($certification);
        $certification->appendChild($dom->createElementNS($namespace, 'dte:NITCertificador', '00000000'));
        $certification->appendChild($dom->createElementNS($namespace, 'dte:NombreCertificador', 'CERTIFICADOR FICTICIO'));
        $authorization = $dom->createElementNS($namespace, 'dte:NumeroAutorizacion', $uuid);
        $authorization->setAttribute('Serie', 'FAKE');
        $authorization->setAttribute('Numero', $number);
        $certification->appendChild($authorization);
        $certification->appendChild($dom->createElementNS($namespace, 'dte:FechaHoraCertificacion', $certifiedAt->format('Y-m-d\TH:i:sP')));

        $signature = $dom->createElementNS('http://www.w3.org/2000/09/xmldsig#', 'ds:Signature', 'FIRMA-FICTICIA');
        $sat->appendChild($signature);

        return (string) $dom->saveXML();
    }

    public function void(VoidRequest $request, Credentials $credentials): VoidResult
    {
        $this->voided[] = $request;

        return new VoidResult(
            confirmed: true,
            uuid: $request->uuid,
            voidedAt: GuatemalaClock::now(),
            voidUuid: sprintf('00000000-0000-4000-9000-%012d', count($this->voided)),
        );
    }

    public function find(string $uuid, Credentials $credentials): DocumentStatus
    {
        $state = in_array($uuid, $this->uuids, true) ? DocumentState::Certified : DocumentState::NotFound;

        return new DocumentStatus($uuid, $state);
    }

    public function checkCredentials(Credentials $credentials): bool
    {
        return true;
    }

    public function supports(DocumentType $type): bool
    {
        return true;
    }

    /**
     * @return list<Document>
     */
    public function issued(): array
    {
        return $this->issued;
    }

    /**
     * @return list<VoidRequest>
     */
    public function voided(): array
    {
        return $this->voided;
    }

    /**
     * @param int|null $times Numero exacto de emisiones esperadas; null para no comprobarlo.
     */
    public function assertIssued(?int $times = null): void
    {
        if ($times !== null) {
            Assert::assertCount($times, $this->issued, 'Número de documentos emitidos inesperado.');
        } else {
            Assert::assertNotEmpty($this->issued, 'No se emitió ningún documento.');
        }
    }

    public function assertNothingIssued(): void
    {
        Assert::assertEmpty($this->issued, 'Se emitieron documentos y no debía.');
    }
}
