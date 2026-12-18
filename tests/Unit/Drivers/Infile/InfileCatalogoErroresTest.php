<?php

declare(strict_types=1);

namespace TechPos\FelGt\Tests\Unit\Drivers\Infile;

use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;
use TechPos\FelGt\Data\InfileCredentials;
use TechPos\FelGt\Drivers\Infile\InfileProvider;
use TechPos\FelGt\Exceptions\AuthenticationException;
use TechPos\FelGt\Exceptions\RejectedByCertifierException;
use TechPos\FelGt\Exceptions\ServiceUnavailableException;

/**
 * Escenarios de transporte y rechazo simulados con Http::fake. Las respuestas
 * de negocio usan el formato de Infile con mensajes ficticios.
 */
final class InfileCatalogoErroresTest extends TestCase
{
    private const UNIFIED = 'https://infile-pruebas.invalid/proceso-unificado';

    protected function provider(array $config = []): InfileProvider
    {
        return InfileProvider::fromConfig(InfileFixtures::config(['retry_sleep_ms' => 0] + $config));
    }

    /**
     * @return array<string, mixed>
     */
    private function rechazo(string $mensaje): array
    {
        return [
            'resultado' => false,
            'descripcion' => 'Rechazo simulado para las pruebas del driver',
            'descripcion_errores' => [['mensaje_error' => $mensaje]],
        ];
    }

    public function test_http_401_es_error_de_autenticacion_sin_reintento(): void
    {
        Http::fake([self::UNIFIED => Http::response($this->rechazo('La credencial de prueba fue rechazada'), 401)]);

        $this->expectException(AuthenticationException::class);

        try {
            $this->provider(['retries' => 2])->issue(InfileFixtures::document(), InfileFixtures::credentials());
        } finally {
            Http::assertSentCount(1);
        }
    }

    public function test_http_403_es_error_de_autenticacion_sin_reintento(): void
    {
        Http::fake([self::UNIFIED => Http::response($this->rechazo('Operación denegada en la simulación'), 403)]);

        $this->expectException(AuthenticationException::class);

        try {
            $this->provider(['retries' => 2])->issue(InfileFixtures::document(), InfileFixtures::credentials());
        } finally {
            Http::assertSentCount(1);
        }
    }

    public function test_http_500_dos_veces_y_luego_exito_reenvia_el_mismo_identificador(): void
    {
        Http::fake([
            self::UNIFIED => Http::sequence()
                ->push(['error' => 'interno (ficticio)'], 500)
                ->push(['error' => 'interno (ficticio)'], 500)
                ->push($this->fixture('respuesta-certificacion-ok.json'), 200),
        ]);

        $result = $this->provider(['retries' => 2])->issue(InfileFixtures::document(), InfileFixtures::credentials());

        $this->assertSame('00000000-0000-4000-8000-000000000001', $result->uuid);
        Http::assertSentCount(3);
        Http::assertNotSent(fn ($request): bool => !$request->hasHeader('Identificador', 'TEST-0001'));
    }

    public function test_http_503_agota_reintentos_sin_filtrar_secretos(): void
    {
        Http::fake([
            self::UNIFIED => Http::response([
                'error' => 'no disponible (ficticio)',
                'llave' => InfileFixtures::SIGNING_KEY,
            ], 503),
        ]);

        try {
            $this->provider(['retries' => 2])->issue(InfileFixtures::document(), InfileFixtures::credentials());
            $this->fail('Se esperaba ServiceUnavailableException.');
        } catch (ServiceUnavailableException $exception) {
            Http::assertSentCount(3);
            $this->assertStringNotContainsString(InfileFixtures::SIGNING_KEY, $exception->getMessage());
        }
    }

    public function test_xml_no_valido_se_informa_con_los_mensajes_del_certificador(): void
    {
        Http::fake([
            self::UNIFIED => Http::response($this->rechazo('Elemento Totales fuera de orden (ficticio)'), 200),
        ]);

        try {
            $this->provider(['retries' => 2])->issue(InfileFixtures::document(), InfileFixtures::credentials());
            $this->fail('Se esperaba RejectedByCertifierException.');
        } catch (RejectedByCertifierException $exception) {
            $this->assertStringContainsString('Elemento Totales fuera de orden', $exception->getMessage());
            $this->assertSame(['Elemento Totales fuera de orden (ficticio)'], $exception->certifierMessages());
            Http::assertSentCount(1);
        }
    }

    public function test_firma_invalida_se_informa_y_enmascara_el_secreto_del_eco(): void
    {
        Http::fake([
            self::UNIFIED => Http::response([
                'resultado' => false,
                'descripcion' => 'Firma inválida',
                'descripcion_errores' => [['mensaje_error' => 'Firma rechazada, llave=' . InfileFixtures::SIGNING_KEY]],
            ], 200),
        ]);

        try {
            $this->provider()->issue(InfileFixtures::document(), InfileFixtures::credentials());
            $this->fail('Se esperaba RejectedByCertifierException.');
        } catch (RejectedByCertifierException $exception) {
            $this->assertStringContainsString('Firma inválida', $exception->getMessage());
            $this->assertStringNotContainsString(InfileFixtures::SIGNING_KEY, $exception->getMessage());
            $this->assertStringNotContainsString(InfileFixtures::SIGNING_KEY, implode(' ', $exception->certifierMessages()));
        }
    }

    public function test_nit_receptor_rechazado_se_informa_sin_reintento(): void
    {
        $this->assertRechazoSinReintento('La simulación no reconoce el NIT del receptor');
    }

    public function test_nit_emisor_rechazado_se_informa_sin_reintento(): void
    {
        $this->assertRechazoSinReintento('El emisor de la prueba carece de habilitación');
    }

    private function assertRechazoSinReintento(string $mensaje): void
    {
        Http::fake([self::UNIFIED => Http::response($this->rechazo($mensaje), 200)]);

        try {
            $this->provider(['retries' => 2])->issue(InfileFixtures::document(), InfileFixtures::credentials());
            $this->fail('Se esperaba RejectedByCertifierException.');
        } catch (RejectedByCertifierException $exception) {
            $this->assertStringContainsString($mensaje, $exception->getMessage());
        }

        Http::assertSentCount(1);
    }

    public function test_distincion_de_limite_diario(): void
    {
        $this->markTestIncomplete(
            'Pendiente de confirmar con Infile cómo comunica un límite diario. '
            . 'El driver trata HTTP 429 como rechazo genérico.'
        );
    }

    public function test_recuperacion_del_uuid_ante_identificador_repetido(): void
    {
        $this->markTestIncomplete(
            'Pendiente de verificar en pruebas la recuperación del UUID mediante el mismo Identificador.'
        );
    }

    public function test_codigo_en_el_cuerpo_con_http_200_debe_mapearse_a_su_excepcion(): void
    {
        $this->markTestIncomplete(
            'Pendiente de confirmar con Infile si existe un campo de código estable en rechazos con HTTP 200. '
            . 'El driver interpreta HTTP y resultado.'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(string $name): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/Fixtures/infile/' . $name), true, flags: JSON_THROW_ON_ERROR);
    }
}
