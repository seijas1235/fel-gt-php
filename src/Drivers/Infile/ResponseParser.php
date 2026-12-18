<?php

declare(strict_types=1);

namespace Technovation\FelGt\Drivers\Infile;

use DateTimeImmutable;
use Illuminate\Http\Client\Response;
use Technovation\FelGt\Data\IssueResult;
use Technovation\FelGt\Data\VoidResult;
use Technovation\FelGt\Exceptions\AuthenticationException;
use Technovation\FelGt\Exceptions\InvalidResponseException;
use Technovation\FelGt\Exceptions\RejectedByCertifierException;
use Technovation\FelGt\Exceptions\ServiceUnavailableException;
use Technovation\FelGt\Support\GuatemalaClock;
use Technovation\FelGt\Support\Redactor;

/**
 * Convierte la respuesta HTTP de Infile en resultados o en excepciones tipadas.
 *
 * - 401/403: credenciales rechazadas (AuthenticationException). No se reintenta.
 * - 5xx, respuesta no JSON o sin `resultado`: servicio no disponible (reintentable).
 * - `resultado: false`, o 4xx con mensaje: rechazo del certificador o de la SAT
 *   (RejectedByCertifierException, con el detalle de `descripcion_errores`).
 */
final class ResponseParser
{
    /**
     * Decodifica la respuesta y devuelve el cuerpo JSON. Lanza las excepciones de transporte y de HTTP.
     *
     * @return array<string, mixed>
     */
    public function body(Response $response): array
    {
        $status = $response->status();

        if ($status === 401 || $status === 403) {
            throw new AuthenticationException('Infile rechazó las credenciales (HTTP ' . $status . ').');
        }

        if ($status >= 500) {
            throw new ServiceUnavailableException('Infile no está disponible (HTTP ' . $status . ').');
        }

        $body = $response->json();

        if (!is_array($body)) {
            if ($status >= 400) {
                throw new RejectedByCertifierException('Infile rechazó la solicitud (HTTP ' . $status . ').');
            }

            throw new ServiceUnavailableException('Respuesta inválida de Infile.');
        }

        /** @var array<string, mixed> $body */
        if (!array_key_exists('resultado', $body)) {
            throw new ServiceUnavailableException('Respuesta de Infile sin el campo «resultado».');
        }

        return $body;
    }

    /**
     * Resultado de la firma: archivo firmado en base64.
     *
     * @param array<string, mixed> $body
     */
    public function signedDocument(array $body): string
    {
        $this->assertAccepted($body, 'El servicio de firma rechazó el documento.');

        $signed = $body['archivo'] ?? null;

        if (!is_string($signed) || $signed === '') {
            throw new RejectedByCertifierException('El servicio de firma no devolvió el documento firmado.');
        }

        return $signed;
    }

    /**
     * @param array<string, mixed> $body
     */
    public function issueResult(array $body): IssueResult
    {
        $this->assertAccepted($body, 'Infile rechazó el documento.');

        $uuid = $this->string($body, 'uuid');

        if ($uuid === '') {
            throw new ServiceUnavailableException('Respuesta de Infile sin UUID de autorización.');
        }

        $certifiedXml = $this->certifiedXml($body);

        return new IssueResult(
            success: true,
            uuid: $uuid,
            series: $this->string($body, 'serie'),
            number: $this->string($body, 'numero'),
            certifiedAt: $this->date($body['fecha'] ?? null),
            certifiedXml: $certifiedXml,
            response: $body,
        );
    }

    /**
     * XML certificado de una respuesta exitosa. Es obligatorio: el consumidor lo necesita (libros de IVA).
     * Infile lo entrega como texto XML; si llegara en base64 se decodifica.
     *
     * @param array<string, mixed> $body
     *
     * @throws InvalidResponseException si la respuesta exitosa no trae `xml_certificado`
     */
    private function certifiedXml(array $body): string
    {
        $xml = $body['xml_certificado'] ?? null;

        if (!is_string($xml) || trim($xml) === '') {
            throw new InvalidResponseException('Respuesta de Infile sin el XML certificado (xml_certificado); el documento puede estar certificado: consultarlo antes de reintentar.');
        }

        if (!str_starts_with(ltrim($xml), '<')) {
            $decoded = base64_decode($xml, true);

            if ($decoded !== false && str_starts_with(ltrim($decoded), '<')) {
                return $decoded;
            }

            throw new InvalidResponseException('El XML certificado de Infile no es un XML ni base64 de un XML.');
        }

        return $xml;
    }

    /**
     * @param array<string, mixed> $body
     */
    public function voidResult(array $body, string $uuid): VoidResult
    {
        $this->assertAccepted($body, 'Infile rechazó la anulación.');

        return new VoidResult(
            confirmed: true,
            uuid: $uuid,
            voidedAt: $this->date($body['fecha'] ?? null) ?? GuatemalaClock::now(),
            warnings: [],
            voidUuid: $this->string($body, 'uuid') !== '' ? $this->string($body, 'uuid') : null,
        );
    }

    /**
     * @param array<string, mixed> $body
     */
    private function assertAccepted(array $body, string $fallbackMessage): void
    {
        if (($body['resultado'] ?? false) === true) {
            return;
        }

        $messages = $this->certifierMessages($body);
        $description = is_string($body['descripcion'] ?? null) ? $body['descripcion'] : $fallbackMessage;

        throw new RejectedByCertifierException(
            Redactor::string(trim($description . ' ' . implode('; ', $messages))),
            array_map(static fn (string $message): string => Redactor::string($message), $messages),
        );
    }

    /**
     * Mensajes de `descripcion_errores` (objetos con `mensaje_error` o texto suelto).
     *
     * @param array<string, mixed> $body
     *
     * @return list<string>
     */
    private function certifierMessages(array $body): array
    {
        $errors = $body['descripcion_errores'] ?? [];

        if (!is_array($errors)) {
            return [];
        }

        $messages = [];

        foreach ($errors as $error) {
            if (is_array($error) && is_string($error['mensaje_error'] ?? null)) {
                $messages[] = $error['mensaje_error'];
            } elseif (is_string($error)) {
                $messages[] = $error;
            }
        }

        return $messages;
    }

    /**
     * @param array<string, mixed> $body
     */
    private function string(array $body, string $key): string
    {
        $value = $body[$key] ?? '';

        return is_scalar($value) ? (string) $value : '';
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
