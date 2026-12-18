<?php

declare(strict_types=1);

namespace Technovation\FelGt\Contracts;

use Technovation\FelGt\Data\Document;
use Technovation\FelGt\Data\DocumentStatus;
use Technovation\FelGt\Data\IssueResult;
use Technovation\FelGt\Data\VoidRequest;
use Technovation\FelGt\Data\VoidResult;
use Technovation\FelGt\Enums\DocumentType;

/**
 * Contrato que implementa cada driver (Infile, Digifact o el FakeProvider de pruebas).
 */
interface Provider
{
    public function issue(Document $document, Credentials $credentials): IssueResult;

    public function void(VoidRequest $request, Credentials $credentials): VoidResult;

    public function find(string $uuid, Credentials $credentials): DocumentStatus;

    public function checkCredentials(Credentials $credentials): bool;

    public function supports(DocumentType $type): bool;
}
