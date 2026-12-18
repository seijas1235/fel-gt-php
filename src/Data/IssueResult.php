<?php

declare(strict_types=1);

namespace Technovation\FelGt\Data;

use DateTimeImmutable;
use Technovation\FelGt\Exceptions\ValidationException;
use Technovation\FelGt\Support\Redactor;

/**
 * Resultado de una emision certificada. La respuesta bruta ya pasa por el Redactor.
 */
final readonly class IssueResult
{
    /**
     * @var array<array-key, mixed>
     */
    public array $response;

    /**
     * @param array<array-key, mixed> $response
     * @param list<string> $warnings
     */
    public function __construct(
        public bool $success,
        public string $uuid,
        public string $series,
        public string $number,
        public ?DateTimeImmutable $certifiedAt,
        public ?string $certifiedXml = null,
        array $response = [],
        public array $warnings = [],
    ) {
        if ($success && $uuid === '') {
            throw ValidationException::withErrors(['resultado.uuid: obligatorio cuando la emisión es exitosa']);
        }

        $this->response = Redactor::array($response);
    }
}
