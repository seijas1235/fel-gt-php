<?php

declare(strict_types=1);

namespace TechPos\FelGt\Drivers\Infile;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use TechPos\FelGt\Data\InfileCredentials;
use TechPos\FelGt\Exceptions\ServiceUnavailableException;
use TechPos\FelGt\Support\Nit;

/**
 * Cliente HTTP de Infile. Cada llamada recibe sus credenciales; no hay estado entre emisores.
 *
 * Cabeceras de autenticación (las de TechPOS): `Usuario`, `Llave` (llave API) e `Identificador`.
 * La firma usa el cuerpo JSON con `llave` (llave de firma) y `alias` (usuario).
 *
 * Reintentos: solo ante error de conexión o 5xx, hasta `retries` veces, con la misma
 * `Identificador` (Infile lo usa como clave de idempotencia durante 24 h, M p.11). Infile no usa
 * token, así que un 401 es credencial inválida y no se reintenta.
 */
final class InfileClient
{
    /**
     * @param Closure(array<string, scalar|null>): void|null $logger recibe solo metadatos, nunca secretos
     */
    public function __construct(
        private readonly InfileSettings $settings,
        private readonly ResponseParser $parser,
        private readonly ?Closure $logger = null,
    ) {
    }

    /**
     * Firma el XML con el servicio de firma de Infile (es_anulacion = S para anulaciones).
     *
     * @return array<string, mixed>
     */
    public function sign(string $xml, bool $isAnnulment, InfileCredentials $credentials): array
    {
        $operation = $isAnnulment ? 'firma_anulacion' : 'firma';
        $url = $this->settings->baseUrl($credentials->environment(), $credentials->baseUrl)
            . $this->settings->path('sign', $credentials->paths);

        $response = $this->send($operation, $url, [], [
            'llave' => $credentials->signingKey,
            'archivo' => base64_encode($xml),
            'codigo' => '0',
            'alias' => $credentials->user,
            'es_anulacion' => $isAnnulment ? 'S' : 'N',
        ]);

        return $this->parser->body($response);
    }

    /**
     * Proceso unificado: firma y certifica en un solo POST con el XML sin firmar.
     *
     * @return array<string, mixed>
     */
    public function unified(string $xml, string $identifier, string $issuerTaxId, string $copyEmail, InfileCredentials $credentials): array
    {
        return $this->certification('unificado', 'unified', base64_encode($xml), $identifier, $issuerTaxId, $copyEmail, $credentials);
    }

    /**
     * Certificación de un XML ya firmado (flujo separado).
     *
     * @return array<string, mixed>
     */
    public function certify(string $signedBase64, string $identifier, string $issuerTaxId, string $copyEmail, InfileCredentials $credentials): array
    {
        return $this->certification('certificacion', 'certify', $signedBase64, $identifier, $issuerTaxId, $copyEmail, $credentials);
    }

    /**
     * Anulación de un XML de anulación firmado.
     *
     * @return array<string, mixed>
     */
    public function cancel(string $signedBase64, string $identifier, string $issuerTaxId, InfileCredentials $credentials): array
    {
        return $this->certification('anulacion', 'void', $signedBase64, $identifier, $issuerTaxId, '', $credentials);
    }

    /**
     * @return array<string, mixed>
     */
    private function certification(
        string $operation,
        string $path,
        string $signedBase64,
        string $identifier,
        string $issuerTaxId,
        string $copyEmail,
        InfileCredentials $credentials,
    ): array {
        $url = $this->settings->baseUrl($credentials->environment(), $credentials->baseUrl)
            . $this->settings->path($path, $credentials->paths);

        $response = $this->send($operation, $url, [
            'Usuario' => $credentials->user,
            'Llave' => $credentials->apiKey,
            'Identificador' => $identifier,
        ], [
            'nit_emisor' => Nit::normalize($issuerTaxId),
            'correo_copia' => $copyEmail,
            'xml_dte' => $signedBase64,
        ]);

        return $this->parser->body($response);
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, string> $json
     */
    private function send(string $operation, string $url, array $headers, array $json): Response
    {
        $attempts = $this->settings->retries + 1;
        $started = microtime(true);

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                $response = Http::acceptJson()
                    ->timeout($this->settings->timeout)
                    ->withHeaders($headers)
                    ->post($url, $json);
            } catch (ConnectionException $exception) {
                if ($attempt === $attempts) {
                    $this->log($operation, 0, $started, $attempt);

                    throw new ServiceUnavailableException('No se pudo conectar con Infile.', 0, $exception);
                }

                $this->pause();

                continue;
            }

            $status = $response->status();

            if ($status >= 500 && $attempt < $attempts) {
                $this->pause();

                continue;
            }

            $this->log($operation, $status, $started, $attempt);

            return $response;
        }

        throw new ServiceUnavailableException('Infile no está disponible.');
    }

    private function pause(): void
    {
        if ($this->settings->retrySleepMs > 0) {
            usleep($this->settings->retrySleepMs * 1000);
        }
    }

    private function log(string $operation, int $status, float $started, int $attempt): void
    {
        if ($this->logger === null) {
            return;
        }

        ($this->logger)([
            'driver' => 'infile',
            'operation' => $operation,
            'http_status' => $status,
            'attempts' => $attempt,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
        ]);
    }
}
