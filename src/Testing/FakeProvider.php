<?php

declare(strict_types=1);

namespace TechPos\FelGt\Testing;

use PHPUnit\Framework\Assert;
use TechPos\FelGt\Contracts\Credentials;
use TechPos\FelGt\Contracts\Provider;
use TechPos\FelGt\Data\Document;
use TechPos\FelGt\Data\DocumentStatus;
use TechPos\FelGt\Data\IssueResult;
use TechPos\FelGt\Data\VoidRequest;
use TechPos\FelGt\Data\VoidResult;
use TechPos\FelGt\Enums\DocumentState;
use TechPos\FelGt\Enums\DocumentType;
use TechPos\FelGt\Support\GuatemalaClock;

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
        $uuid = sprintf('00000000-0000-4000-8000-%012d', count($this->issued));
        $this->uuids[] = $uuid;

        return new IssueResult(
            success: true,
            uuid: $uuid,
            series: 'FAKE',
            number: (string) count($this->issued),
            certifiedAt: GuatemalaClock::now(),
        );
    }

    public function void(VoidRequest $request, Credentials $credentials): VoidResult
    {
        $this->voided[] = $request;

        return new VoidResult(true, $request->uuid, GuatemalaClock::now());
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
