<?php

declare(strict_types=1);

namespace TechPos\FelGt\Contracts;

use TechPos\FelGt\Data\Document;
use TechPos\FelGt\Data\DocumentStatus;
use TechPos\FelGt\Data\IssueResult;
use TechPos\FelGt\Data\VoidRequest;
use TechPos\FelGt\Data\VoidResult;
use TechPos\FelGt\Enums\DocumentType;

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
