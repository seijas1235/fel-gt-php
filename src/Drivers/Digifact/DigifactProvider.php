<?php

declare(strict_types=1);

namespace Technovation\FelGt\Drivers\Digifact;

use Closure;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Technovation\FelGt\Catalogs\PhraseRules;
use Technovation\FelGt\Contracts\Credentials;
use Technovation\FelGt\Contracts\Provider;
use Technovation\FelGt\Data\DigifactCredentials;
use Technovation\FelGt\Data\Document;
use Technovation\FelGt\Data\DocumentStatus;
use Technovation\FelGt\Data\IssueResult;
use Technovation\FelGt\Data\ReferenceNote;
use Technovation\FelGt\Data\VoidRequest;
use Technovation\FelGt\Data\VoidResult;
use Technovation\FelGt\Enums\DocumentType;
use Technovation\FelGt\Enums\Rounding;
use Technovation\FelGt\Exceptions\ConfigurationException;
use Technovation\FelGt\Exceptions\UnsupportedOperationException;
use Technovation\FelGt\Exceptions\ValidationException;
use Technovation\FelGt\Support\IdempotencyKey;
use Technovation\FelGt\Tax\TaxCalculator;

/**
 * Driver Digifact (NUC JSON, sin firma local).
 *
 * `creditNoteTotal()` es una operación específica de Digifact. La anulación con
 * `CancelFelGT` sigue pendiente de confirmar con un emisor de pruebas.
 *
 * Autenticación por emisor: cada llamada lleva sus credenciales y el token se guarda por NIT, usuario
 * y ambiente. No hay estado global.
 */
final class DigifactProvider implements Provider
{
    private const UUID_PATTERN = '/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/';

    /**
     * Tipos con soporte en Digifact (IVA afecto, o sin impuesto en FPEQ, NABN y RECI).
     *
     * @var list<DocumentType>
     */
    private const SUPPORTED_TYPES = [
        DocumentType::Invoice,
        DocumentType::CambiariaInvoice,
        DocumentType::SmallTaxpayerInvoice,
        DocumentType::SpecialInvoice,
        DocumentType::CreditAdvice,
        DocumentType::CreditNote,
        DocumentType::DebitNote,
        DocumentType::Receipt,
    ];

    public function __construct(
        private readonly DigifactClient $client,
        private readonly DigifactJsonBuilder $builder,
        private readonly DigifactResponseParser $parser,
        private readonly ?Closure $logger = null,
    ) {
    }

    /**
     * Crea el driver con `drivers.digifact` y el logger y caché opcionales. Sin caché, el token vive en memoria.
     *
     * @param array<string, mixed> $config
     * @param Closure(array<string, scalar|null>): void|null $logger
     */
    public static function fromConfig(array $config, ?Closure $logger = null, ?CacheRepository $cache = null, ?Rounding $rounding = null): self
    {
        $settings = DigifactSettings::fromArray($config);
        $parser = new DigifactResponseParser();
        $tokens = new TokenStore($cache, $settings->cacheMarginSeconds);

        return new self(
            client: new DigifactClient($settings, $tokens, $parser, $logger),
            builder: new DigifactJsonBuilder(new TaxCalculator($rounding ?? Rounding::PerLine), new PhraseRules()),
            parser: $parser,
            logger: $logger,
        );
    }

    public function issue(Document $document, Credentials $credentials): IssueResult
    {
        $digifact = $this->digifactCredentials($credentials);
        $this->assertSupported($document->type);

        $payload = $this->builder->certify($document);
        $query = [
            'TAXID' => $this->client->paddedTaxId($digifact),
            'FORMAT' => 'XML',
            'USERNAME' => $digifact->user,
        ];

        $response = $this->client->call(DigifactSettings::OPERATION_CERTIFY, 'POST', $digifact, $query, $payload);
        $result = $this->parser->issueResult($this->parser->body($response));

        $this->log('emision', $document->type->value, $result->uuid);

        return $result;
    }

    /**
     * Nota de crédito total sobre una autorización certificada (`cert/ncredtotal`).
     */
    public function creditNoteTotal(ReferenceNote $note, IdempotencyKey $reference, Credentials $credentials): IssueResult
    {
        $digifact = $this->digifactCredentials($credentials);
        $payload = $this->builder->creditNoteTotal($note, $digifact, $reference->value);

        $response = $this->client->call(DigifactSettings::OPERATION_CREDIT_NOTE_TOTAL, 'POST', $digifact, [], $payload);
        $result = $this->parser->issueResult($this->parser->body($response));

        $this->log('nota_credito_total', DocumentType::CreditNote->value, $result->uuid);

        return $result;
    }

    public function void(VoidRequest $request, Credentials $credentials): VoidResult
    {
        $digifact = $this->digifactCredentials($credentials);
        $payload = $this->builder->cancel($request, $digifact);

        $response = $this->client->call(DigifactSettings::OPERATION_VOID, 'POST', $digifact, [], $payload);
        $result = $this->parser->voidResult($this->parser->body($response), $request->uuid);

        $this->log('anulacion', null, $request->uuid);

        return $result;
    }

    public function find(string $uuid, Credentials $credentials): DocumentStatus
    {
        $digifact = $this->digifactCredentials($credentials);

        if (preg_match(self::UUID_PATTERN, $uuid) !== 1) {
            throw ValidationException::withErrors(['consulta.uuid: formato UUID inválido']);
        }

        $padded = $this->client->paddedTaxId($digifact);
        $query = [
            'AUTHNUMBER' => $uuid,
            'TAXID' => $padded,
            'FORMAT' => 'XML',
            'Username' => 'GT.' . $padded . '.' . $digifact->user,
        ];

        $response = $this->client->call(DigifactSettings::OPERATION_DOCUMENT, 'GET', $digifact, $query);
        $status = $this->parser->documentStatus($this->parser->body($response), $uuid);

        $this->log('consulta', null, $uuid);

        return $status;
    }

    public function checkCredentials(Credentials $credentials): bool
    {
        $digifact = $this->digifactCredentials($credentials);
        $this->client->token($digifact);

        return true;
    }

    public function supports(DocumentType $type): bool
    {
        return in_array($type, self::SUPPORTED_TYPES, true);
    }

    private function digifactCredentials(Credentials $credentials): DigifactCredentials
    {
        if (!$credentials instanceof DigifactCredentials) {
            throw new ConfigurationException('Las credenciales no corresponden al driver Digifact.');
        }

        return $credentials;
    }

    private function assertSupported(DocumentType $type): void
    {
        if (!$this->supports($type)) {
            throw new UnsupportedOperationException("Digifact no soporta el tipo de documento {$type->value}.");
        }
    }

    private function log(string $operation, ?string $documentType, string $uuid): void
    {
        if ($this->logger === null) {
            return;
        }

        ($this->logger)([
            'driver' => 'digifact',
            'operation' => $operation,
            'document_type' => $documentType,
            'authorization_uuid' => $uuid,
        ]);
    }
}
