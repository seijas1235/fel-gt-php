<?php

declare(strict_types=1);

namespace TechPos\FelGt\Drivers\Infile;

use Closure;
use TechPos\FelGt\Catalogs\PhraseRules;
use TechPos\FelGt\Contracts\Credentials;
use TechPos\FelGt\Contracts\Provider;
use TechPos\FelGt\Data\Document;
use TechPos\FelGt\Data\DocumentStatus;
use TechPos\FelGt\Data\InfileCredentials;
use TechPos\FelGt\Data\IssueResult;
use TechPos\FelGt\Data\VoidRequest;
use TechPos\FelGt\Data\VoidResult;
use TechPos\FelGt\Enums\DocumentType;
use TechPos\FelGt\Enums\Rounding;
use TechPos\FelGt\Exceptions\ConfigurationException;
use TechPos\FelGt\Exceptions\UnsupportedOperationException;
use TechPos\FelGt\Tax\TaxCalculator;

/**
 * Driver Infile (FEL Guatemala, XML SAT 0.2.0).
 *
 * - issue(): flujo unificado por defecto (un POST con el XML sin firmar) o separado (firma y
 *   certificación), según `drivers.infile.flow`.
 * - void(): firma el XML de anulación (es_anulacion = S) y lo envía al servicio de anulación.
 * - find(): no soportado: Infile no documenta consulta de DTE por UUID en la versión de referencia.
 * - checkCredentials(): valida la forma de las credenciales y la URL configurada; no contacta al
 *   certificador (duda abierta, docs/DECISIONES-F3.md).
 *
 * Sin token ni caché: Infile autentica con cabeceras por llamada, así que no hay estado por emisor.
 */
final class InfileProvider implements Provider
{
    /**
     * Tipos con soporte en Infile. Export no es un tipo de DTE: la exportación va como complemento
     * sobre FACT y FCAM (docs/DECISIONES-F3.md).
     *
     * @var list<DocumentType>
     */
    private const SUPPORTED_TYPES = [
        DocumentType::Invoice,
        DocumentType::CambiariaInvoice,
        DocumentType::SmallTaxpayerInvoice,
        DocumentType::SmallTaxpayerCambiaria,
        DocumentType::SpecialInvoice,
        DocumentType::CreditAdvice,
        DocumentType::CreditNote,
        DocumentType::DebitNote,
        DocumentType::Receipt,
        DocumentType::DonationReceipt,
    ];

    public function __construct(
        private readonly InfileSettings $settings,
        private readonly InfileClient $client,
        private readonly XmlBuilder $xmlBuilder,
        private readonly AnnulmentXmlBuilder $annulmentBuilder,
        private readonly ResponseParser $parser,
        private readonly ?Closure $logger = null,
    ) {
    }

    /**
     * Crea el driver con su configuración (`drivers.infile`) y el logger opcional.
     *
     * @param array<string, mixed> $config
     * @param Closure(array<string, scalar|null>): void|null $logger
     */
    public static function fromConfig(array $config, ?Closure $logger = null, ?Rounding $rounding = null): self
    {
        $settings = InfileSettings::fromArray($config);
        $parser = new ResponseParser();
        $phraseRules = new PhraseRules();
        $complements = new ComplementXmlWriter($settings->namespaces, $settings->dteNamespace);

        return new self(
            settings: $settings,
            client: new InfileClient($settings, $parser, $logger),
            xmlBuilder: new XmlBuilder($settings, new TaxCalculator($rounding ?? Rounding::PerLine), $phraseRules, $complements),
            annulmentBuilder: new AnnulmentXmlBuilder($settings),
            parser: $parser,
            logger: $logger,
        );
    }

    public function issue(Document $document, Credentials $credentials): IssueResult
    {
        $infile = $this->infileCredentials($credentials);
        $this->assertSupported($document->type);

        $xml = $this->xmlBuilder->build($document);
        $identifier = $document->reference->value;
        $taxId = $document->issuer->taxId;
        $copyEmail = $document->issuer->email ?? '';

        if ($this->settings->flow === InfileSettings::FLOW_UNIFIED) {
            $body = $this->client->unified($xml, $identifier, $taxId, $copyEmail, $infile);
        } else {
            $signed = $this->parser->signedDocument($this->client->sign($xml, false, $infile));
            $body = $this->client->certify($signed, $identifier, $taxId, $copyEmail, $infile);
        }

        $result = $this->parser->issueResult($body);
        $this->log('emision', $document->type->value, $result->uuid);

        return $result;
    }

    public function void(VoidRequest $request, Credentials $credentials): VoidResult
    {
        $infile = $this->infileCredentials($credentials);
        $xml = $this->annulmentBuilder->build($request);

        $signed = $this->parser->signedDocument($this->client->sign($xml, true, $infile));
        $body = $this->client->cancel($signed, $request->effectiveIdentifier(), (string) $request->issuerTaxId, $infile);

        $result = $this->parser->voidResult($body, $request->uuid);
        $this->log('anulacion', null, $request->uuid);

        return $result;
    }

    public function find(string $uuid, Credentials $credentials): DocumentStatus
    {
        throw new UnsupportedOperationException(
            'Infile no tiene consulta de DTE por UUID en este driver (ver docs/DECISIONES-F3.md).'
        );
    }

    public function checkCredentials(Credentials $credentials): bool
    {
        $infile = $this->infileCredentials($credentials);
        if ($infile->urls === []) {
            $this->settings->baseUrl($infile->environment(), $infile->baseUrl);
        }

        return true;
    }

    public function supports(DocumentType $type): bool
    {
        return in_array($type, self::SUPPORTED_TYPES, true);
    }

    private function infileCredentials(Credentials $credentials): InfileCredentials
    {
        if (!$credentials instanceof InfileCredentials) {
            throw new ConfigurationException('Las credenciales no corresponden al driver Infile.');
        }

        return $credentials;
    }

    private function assertSupported(DocumentType $type): void
    {
        if (!$this->supports($type)) {
            throw new UnsupportedOperationException("Infile no soporta el tipo de documento {$type->value} en este driver.");
        }
    }

    private function log(string $operation, ?string $documentType, string $uuid): void
    {
        if ($this->logger === null) {
            return;
        }

        ($this->logger)([
            'driver' => 'infile',
            'operation' => $operation,
            'document_type' => $documentType,
            'authorization_uuid' => $uuid,
        ]);
    }
}
