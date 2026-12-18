<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Unit\Data;

use PHPUnit\Framework\TestCase;
use Technovation\FelGt\Data\DigifactCredentials;
use Technovation\FelGt\Data\InfileCredentials;
use Technovation\FelGt\Enums\Environment;
use Technovation\FelGt\Exceptions\ValidationException;

final class CredentialsTest extends TestCase
{
    private const SECRET = 'SECRETO-FICTICIO-123';

    public function test_infile_credentials_hide_secrets_in_debug_output(): void
    {
        $credentials = new InfileCredentials('usuario-ficticio', self::SECRET, 'API-' . self::SECRET, 'ID-' . self::SECRET);

        ob_start();
        var_dump($credentials);
        $dump = (string) ob_get_clean();

        $this->assertStringNotContainsString(self::SECRET, $dump);
        $this->assertStringNotContainsString('usuario-ficticio', $dump);
        $this->assertSame('infile', $credentials->driver());
        $this->assertSame(Environment::Test, $credentials->environment());
    }

    public function test_infile_credentials_hide_secrets_when_serialized(): void
    {
        $credentials = new InfileCredentials('usuario-ficticio', self::SECRET, self::SECRET, 'identificador-ficticio');

        $serialized = serialize($credentials);

        $this->assertStringNotContainsString(self::SECRET, $serialized);
        $this->assertStringNotContainsString('usuario-ficticio', $serialized);
    }

    public function test_digifact_credentials_hide_secrets_and_report_driver(): void
    {
        $credentials = new DigifactCredentials('1234567-9', 'usuario-ficticio', self::SECRET, Environment::Production);

        ob_start();
        var_dump($credentials);
        $dump = (string) ob_get_clean();

        $this->assertStringNotContainsString(self::SECRET, $dump);
        $this->assertStringNotContainsString('1234567-9', $dump);
        $this->assertSame('digifact', $credentials->driver());
        $this->assertSame(Environment::Production, $credentials->environment());
    }

    public function test_empty_credentials_are_rejected_with_field_names_only(): void
    {
        try {
            new InfileCredentials('', self::SECRET, self::SECRET, 'identificador-ficticio');
            $this->fail('Se esperaba ValidationException.');
        } catch (ValidationException $exception) {
            $this->assertStringNotContainsString(self::SECRET, $exception->getMessage());
            $this->assertSame(['credenciales.usuario: obligatorio'], $exception->errors());
        }

        $this->expectException(ValidationException::class);

        new DigifactCredentials('', 'usuario-ficticio', '');
    }
}
