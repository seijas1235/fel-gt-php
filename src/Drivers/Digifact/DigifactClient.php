<?php

declare(strict_types=1);

namespace Technovation\FelGt\Drivers\Digifact;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Technovation\FelGt\Data\DigifactCredentials;
use Technovation\FelGt\Exceptions\AuthenticationException;
use Technovation\FelGt\Exceptions\ServiceUnavailableException;

/**
 * Cliente HTTP de Digifact (NUC). Cada llamada recibe las credenciales del emisor; el token se
 * cachea por emisor en `TokenStore`.
 *
 * Reintentos: ante error de conexión o 5xx, hasta `retries` veces con el mismo cuerpo (la misma
 * referencia interna). Ante 401 con token vencido, se renueva el token una vez y se repite la llamada.
 */
final class DigifactClient
{
    /**
     * @param Closure(array<string, scalar|null>): void|null $logger recibe solo metadatos, nunca secretos
     */
    public function __construct(
        private readonly DigifactSettings $settings,
        private readonly TokenStore $tokens,
        private readonly DigifactResponseParser $parser,
        private readonly ?Closure $logger = null,
    ) {
    }

    /**
     * Login del emisor. Usa el token cacheado si existe y no se fuerza la renovación.
     */
    public function token(DigifactCredentials $credentials, bool $refresh = false): string
    {
        $key = $this->tokens->keyFor($credentials, $this->baseUrl($credentials));

        if (!$refresh) {
            $cached = $this->tokens->get($key);

            if ($cached !== null) {
                return $cached;
            }
        } else {
            $this->tokens->forget($key);
        }

        $response = $this->send(
            DigifactSettings::OPERATION_LOGIN,
            'POST',
            $this->url($credentials, DigifactSettings::OPERATION_LOGIN),
            [],
            [],
            [
                'Username' => 'GT.' . $this->paddedTaxId($credentials) . '.' . $credentials->user,
                'Password' => $credentials->password,
            ],
        );

        $login = $this->parser->login($response);
        $expiresAt = TokenStore::parseExpiry($login['expiresAt'], $this->settings->cacheDefaultSeconds);
        $this->tokens->put($key, $login['token'], $expiresAt);

        return $login['token'];
    }

    /**
     * Llamada autenticada. Ante 401 renueva el token una vez y repite la llamada.
     *
     * @param array<string, string> $query
     * @param array<string, mixed>|null $json
     *
     * @throws AuthenticationException si el token nuevo también es rechazado
     */
    public function call(
        string $operation,
        string $method,
        DigifactCredentials $credentials,
        array $query = [],
        ?array $json = null,
    ): Response {
        $url = $this->url($credentials, $operation);
        $response = $this->send($operation, $method, $url, ['Authorization' => $this->token($credentials)], $query, $json);

        if ($response->status() === 401) {
            $response = $this->send($operation, $method, $url, ['Authorization' => $this->token($credentials, true)], $query, $json);

            if ($response->status() === 401) {
                throw new AuthenticationException('Digifact rechazó el token (HTTP 401) incluso después de renovarlo.');
            }
        }

        return $response;
    }

    /**
     * NIT de 12 dígitos con ceros a la izquierda (login y parámetro TAXID).
     */
    public function paddedTaxId(DigifactCredentials $credentials): string
    {
        return str_pad(DigifactJsonBuilder::digits($credentials->taxId), 12, '0', STR_PAD_LEFT);
    }

    private function url(DigifactCredentials $credentials, string $operation): string
    {
        return $this->baseUrl($credentials) . $this->settings->path($operation, $credentials->paths);
    }

    private function baseUrl(DigifactCredentials $credentials): string
    {
        return $this->settings->baseUrl($credentials->environment(), $credentials->baseUrl);
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, string> $query
     * @param array<string, mixed>|null $json
     */
    private function send(string $operation, string $method, string $url, array $headers, array $query, ?array $json): Response
    {
        $attempts = $this->settings->retries + 1;
        $started = microtime(true);

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                $request = Http::acceptJson()
                    ->timeout($this->settings->timeout)
                    ->withHeaders($headers)
                    ->withQueryParameters($query);

                $response = $method === 'GET' ? $request->get($url) : $request->post($url, $json ?? []);
            } catch (ConnectionException $exception) {
                if ($attempt === $attempts) {
                    $this->log($operation, 0, $started, $attempt);

                    throw new ServiceUnavailableException('No se pudo conectar con Digifact.', 0, $exception);
                }

                $this->pause();

                continue;
            }

            if ($response->status() >= 500 && $attempt < $attempts) {
                $this->pause();

                continue;
            }

            $this->log($operation, $response->status(), $started, $attempt);

            return $response;
        }

        throw new ServiceUnavailableException('Digifact no está disponible.');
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
            'driver' => 'digifact',
            'operation' => $operation,
            'http_status' => $status,
            'attempts' => $attempt,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
        ]);
    }
}
