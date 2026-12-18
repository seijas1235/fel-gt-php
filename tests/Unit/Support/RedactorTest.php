<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Unit\Support;

use PHPUnit\Framework\TestCase;
use Technovation\FelGt\Support\Redactor;

final class RedactorTest extends TestCase
{
    public function test_sensitive_keys_are_masked_at_any_depth(): void
    {
        $data = [
            'password' => 'SECRETO-FICTICIO',
            'nested' => [
                'NIT_Emisor' => '1234567-9',
                'correoReceptor' => 'persona@ejemplo.invalid',
                'signing_key' => 'LLAVE-FICTICIA',
                'uuid' => '00000000-0000-4000-8000-000000000001',
            ],
            'estado' => 'CERTIFICADO',
        ];

        $masked = Redactor::array($data);

        $this->assertSame(Redactor::MASK, $masked['password']);
        $this->assertSame(Redactor::MASK, $masked['nested']['NIT_Emisor']);
        $this->assertSame(Redactor::MASK, $masked['nested']['correoReceptor']);
        $this->assertSame(Redactor::MASK, $masked['nested']['signing_key']);
        $this->assertSame('00000000-0000-4000-8000-000000000001', $masked['nested']['uuid']);
        $this->assertSame('CERTIFICADO', $masked['estado']);
    }

    public function test_bearer_tokens_and_key_value_secrets_are_masked_in_text(): void
    {
        $text = 'Authorization: Bearer abc.def.ghi; password=SECRETO-FICTICIO&usuario=x';

        $masked = Redactor::string($text);

        $this->assertStringNotContainsString('abc.def.ghi', $masked);
        $this->assertStringNotContainsString('SECRETO-FICTICIO', $masked);
        $this->assertStringContainsString('Bearer ' . Redactor::MASK, $masked);
    }

    public function test_plain_text_without_secrets_is_unchanged(): void
    {
        $this->assertSame('Emisión sin incidencias', Redactor::string('Emisión sin incidencias'));
    }
}
