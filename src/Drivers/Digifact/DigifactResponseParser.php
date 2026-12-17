<?php

declare(strict_types=1);

namespace TechPos\FelGt\Drivers\Digifact;

use DateTimeImmutable;
use Illuminate\Http\Client\Response;
use TechPos\FelGt\Data\DocumentStatus;
use TechPos\FelGt\Data\IssueResult;
use TechPos\FelGt\Data\VoidResult;
use TechPos\FelGt\Enums\DocumentState;
use TechPos\FelGt\Exceptions\AuthenticationException;
use TechPos\FelGt\Exceptions\DuplicateReferenceException;
use TechPos\FelGt\Exceptions\RejectedByCertifierException;
use TechPos\FelGt\Exceptions\ServiceUnavailableException;
use TechPos\FelGt\Support\GuatemalaClock;
use TechPos\FelGt\Support\Redactor;

/**
 * Convierte las respuestas HTTP de Digifact en resultados o excepciones tipadas.
 *
 * Las claves de respuesta se leen sin distinguir mayúsculas (el portal y producción no coinciden,
 * docs/HALLAZGOS-REGLAS-FEL.md y la nota de kakaw en docs/DECISIONES-F4.md).
 */
final class DigifactResponseParser
{
    /**
     * Código de Digifact para «referencia ya enviada a certificar» (AL, DigifactClient::isDuplicateReference).
     */
    private const DUPLICATE_CODE = '9022';
    private const DUPLICATE_GLOBAL_CODE = 'BUS-003';
    private const DUPLICATE_MESSAGE = 'ENVIADA A CERTIFICAR';

    /**
     * Decodifica el cuerpo JSON de una operación autenticada o de certificación.
     *
     * @return array<string, mixed>
     */
    public function body(Response $response): array
    {
        $status = $response->status();

        if ($status === 401 || $status === 403) {
            throw new AuthenticationException("Digifact rechazó las credenciales (HTTP {$status}).");
        }

        if ($status >= 500) {
            throw new ServiceUnavailableException("Digifact no está disponible (HTTP {$status}).");
        }

        $body = $response->json();

        if (!is_array($body)) {
            if ($status >= 400) {
                throw new RejectedByCertifierException("Digifact rechazó la solicitud (HTTP {$status}).");
            }

            throw new ServiceUnavailableException('Respuesta inválida de Digifact.');
        }

        /** @var array<string, mixed> $body */
        return $body;
    }

    /**
     * Token de la respuesta de login. Digifact responde HTTP 200 sin token cuando las credenciales fallan.
     *
     * @return array{token: string, expiresAt: string|null}
     */
    public function login(Response $response): array
    {
        $body = $this->body($response);
        $token = $this->value($body, 'Token');

        if (!is_string($token) || $token === '') {
            $message = $this->value($body, 'response');
            $detail = is_string($message) && $message !== '' ? $message : 'Login sin token';

            throw new AuthenticationException(Redactor::string('Digifact rechazó el login: ' . $detail));
        }

        $expiry = $this->value($body, 'expira_en');

        return [
            'token' => $token,
            'expiresAt' => is_string($expiry) ? $expiry : null,
        ];
    }

    /**
     * Resultado de certificación (emisión o nota de crédito total).
     *
     * @param array<string, mixed> $body
     *
     * @throws DuplicateReferenceException si la referencia ya fue enviada
     * @throws RejectedByCertifierException si el certificador rechaza el documento
     */
    public function issueResult(array $body): IssueResult
    {
        $this->assertNotDuplicate($body);

        $code = $this->value($body, 'code');
        $uuid = $this->string($body, 'authNumber');
        $xml = $this->value($body, 'responseData1');

        if ((string) $code !== '1' || $uuid === '' || !is_string($xml) || $xml === '') {
            throw new RejectedByCertifierException($this->rejectionMessage($body, 'Digifact rechazó el documento.'), $this->messages($body));
        }

        $certifiedXml = base64_decode($xml, true);

        if ($certifiedXml === false) {
            throw new ServiceUnavailableException('Digifact devolvió un XML certificado que no es base64.');
        }

        return new IssueResult(
            success: true,
            uuid: $uuid,
            series: $this->string($body, 'batch'),
            number: $this->string($body, 'serial'),
            certifiedAt: $this->date($this->value($body, 'enrolledTimeStamp')),
            certifiedXml: $certifiedXml,
            response: $body,
        );
    }

    /**
     * @param array<string, mixed> $body
     */
    public function voidResult(array $body, string $uuid): VoidResult
    {
        if ((string) $this->value($body, 'Codigo') !== '1') {
            throw new RejectedByCertifierException($this->rejectionMessage($body, 'Digifact rechazó la anulación.'), $this->messages($body));
        }

        return new VoidResult(
            confirmed: true,
            uuid: $uuid,
            voidedAt: GuatemalaClock::now(),
            warnings: [],
            voidUuid: $this->string($body, 'Autorizacion') !== '' ? $this->string($body, 'Autorizacion') : null,
        );
    }

    /**
     * Consulta por autorización. Sin `RESPONSE[0].ResponseData1` el documento no existe para el emisor.
     *
     * @param array<string, mixed> $body
     */
    public function documentStatus(array $body, string $uuid): DocumentStatus
    {
        $rows = $this->value($body, 'RESPONSE');
        $first = is_array($rows) && isset($rows[0]) && is_array($rows[0]) ? $rows[0] : [];
        $xml = $this->value($first, 'ResponseData1');

        if (!is_string($xml) || $xml === '') {
            return new DocumentStatus($uuid, DocumentState::NotFound);
        }

        $certifiedXml = base64_decode($xml, true);

        if ($certifiedXml === false) {
            throw new ServiceUnavailableException('Digifact devolvió un XML que no es base64.');
        }

        return new DocumentStatus($uuid, DocumentState::Certified, $certifiedXml);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function assertNotDuplicate(array $body): void
    {
        $code = (string) $this->value($body, 'code');
        $globalCode = strtoupper((string) $this->value($body, 'codeError'));
        $message = strtoupper((string) (($this->value($body, 'description') ?: $this->value($body, 'message')) ?: ''));

        if ($code === self::DUPLICATE_CODE
            || str_contains($globalCode, self::DUPLICATE_GLOBAL_CODE)
            || str_contains($message, self::DUPLICATE_MESSAGE)) {
            throw new DuplicateReferenceException(
                'Digifact: la referencia interna ya fue enviada a certificar; consultar antes de reintentar.'
            );
        }
    }

    /**
     * @param array<string, mixed> $body
     */
    private function rejectionMessage(array $body, string $fallback): string
    {
        $description = $this->value($body, 'description') ?: $this->value($body, 'message') ?: $this->value($body, 'response');
        $text = is_scalar($description) && (string) $description !== '' ? (string) $description : $fallback;

        return Redactor::string($text);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return list<string>
     */
    private function messages(array $body): array
    {
        $text = $this->rejectionMessage($body, '');

        return $text === '' ? [] : [$text];
    }

    /**
     * @param array<string, mixed> $body
     */
    private function string(array $body, string $key): string
    {
        $value = $this->value($body, $key);

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * Busca una clave sin distinguir mayúsculas. Devuelve null si no existe.
     *
     * @param array<array-key, mixed> $body
     */
    private function value(array $body, string $key): mixed
    {
        $wanted = strtolower($key);

        foreach ($body as $name => $value) {
            if (is_string($name) && strtolower($name) === $wanted) {
                return $value;
            }
        }

        return null;
    }

    private function date(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        try {
            return GuatemalaClock::convert(new DateTimeImmutable($value));
        } catch (\Exception) {
            return null;
        }
    }
}
