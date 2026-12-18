<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Unit\Data;

use PHPUnit\Framework\TestCase;
use Technovation\FelGt\Data\DigifactCredentials;
use Technovation\FelGt\Data\InfileCredentials;
use Technovation\FelGt\Enums\Environment;
use Technovation\FelGt\Exceptions\ValidationException;

final class EndpointOverrideTest extends TestCase
{
    private const SECRET = 'SECRETO-FICTICIO';

    public function test_https_base_url_and_known_paths_are_accepted_per_call(): void
    {
        $credentials = $this->infile('https://emisor-prueba.invalid/fel', Environment::Production, ['unified' => '/proceso']);

        $this->assertSame('https://emisor-prueba.invalid/fel', $credentials->baseUrl);
        $this->assertSame(['unified' => '/proceso'], $credentials->paths);

        $digifact = $this->digifact('https://emisor-prueba.invalid/api/', Environment::Production, ['login' => '/auth/token']);

        $this->assertSame('/auth/token', $digifact->paths['login']);
    }

    public function test_override_is_optional_and_keeps_the_previous_constructor_working(): void
    {
        $credentials = new InfileCredentials('usuario-ficticio', 'llave-ficticia', 'api-ficticia', 'id-ficticio');

        $this->assertNull($credentials->baseUrl);
        $this->assertSame([], $credentials->paths);
    }

    public function test_http_is_accepted_only_for_tests_and_local_or_invalid_hosts(): void
    {
        $this->assertNotNull($this->infile('http://localhost:8080/fel', Environment::Test)->baseUrl);
        $this->assertNotNull($this->digifact('https://servicio.invalid', Environment::Test)->baseUrl);
        $this->assertNotNull($this->digifact('http://pruebas.invalid', Environment::Test)->baseUrl);
    }

    public function test_http_in_production_is_rejected(): void
    {
        $this->assertRejected(fn () => $this->infile('http://localhost:8080/fel', Environment::Production));
    }

    public function test_http_to_a_real_host_is_rejected_even_in_tests(): void
    {
        $this->assertRejected(fn () => $this->digifact('http://nucgt.digifact.com/api', Environment::Test));
    }

    public function test_urls_without_scheme_host_or_with_other_schemes_are_rejected(): void
    {
        $this->assertRejected(fn () => $this->digifact('nucgt.digifact.com/api', Environment::Test));
        $this->assertRejected(fn () => $this->digifact('ftp://servicio.invalid', Environment::Test));
    }

    public function test_embedded_credentials_query_and_fragment_are_rejected(): void
    {
        $this->assertRejected(fn () => $this->digifact('https://usuario:clave@servicio.invalid/api', Environment::Test));
        $this->assertRejected(fn () => $this->infile('https://servicio.invalid/fel?token=abc', Environment::Production));
        $this->assertRejected(fn () => $this->infile('https://servicio.invalid/fel#x', Environment::Production));
    }

    public function test_unknown_operations_and_unsafe_paths_are_rejected(): void
    {
        $this->assertRejected(fn () => $this->digifact('https://servicio.invalid', Environment::Test, ['inventada' => '/x']));
        $this->assertRejected(fn () => $this->digifact('https://servicio.invalid', Environment::Test, ['login' => 'https://otro.invalid/x']));
        $this->assertRejected(fn () => $this->digifact('https://servicio.invalid', Environment::Test, ['login' => '/a/../b']));
        $this->assertRejected(fn () => $this->infile('https://servicio.invalid', Environment::Test, ['login' => '/x']));
    }

    public function test_masked_dump_never_shows_the_secrets(): void
    {
        $dump = print_r($this->digifact('https://servicio.invalid/api', Environment::Test), true);

        $this->assertStringNotContainsString(self::SECRET, $dump);
        $this->assertStringContainsString('servicio.invalid', $dump);
    }

    private function assertRejected(callable $build): void
    {
        try {
            $build();
            $this->fail('Se esperaba ValidationException.');
        } catch (ValidationException $exception) {
            $this->assertStringNotContainsString(self::SECRET, $exception->getMessage());
        }
    }

    /**
     * @param array<string, string> $paths
     */
    private function infile(?string $baseUrl, Environment $environment, array $paths = []): InfileCredentials
    {
        return new InfileCredentials('usuario-ficticio', self::SECRET, 'api-ficticia', 'id-ficticio', $environment, $baseUrl, $paths);
    }

    /**
     * @param array<string, string> $paths
     */
    private function digifact(?string $baseUrl, Environment $environment, array $paths = []): DigifactCredentials
    {
        return new DigifactCredentials('1234567-9', 'usuario-ficticio', self::SECRET, $environment, $baseUrl, $paths);
    }
}
