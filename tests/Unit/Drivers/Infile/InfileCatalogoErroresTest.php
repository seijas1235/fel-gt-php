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
 * Escenarios de error del catálogo de códigos de Infile (ERROR_401 a ERROR_602) simulados con
 * Http::fake. Los escenarios se redactaron aquí con la estructura de TechPOS; no se copió el
 * código ni el texto de la fuente (rodmarzavala/infile-php, MIT, ver NOTICE).
 *
 * Lo que el driver hace hoy se verifica con pruebas normales. Los códigos que el catálogo
 * distingue y el driver aún no distingue se marcan como incompletos, con su motivo, para que
 * queden visibles en la salida de PHPUnit (ver docs/DECISIONES-F3.md, sección de catálogo).
 */
final class InfileCatalogoErroresTest extends TestCase
{
    private const UNIFIED = 'https://infile-pruebas.invalid/por-confirmar/proceso-unificado';

    protected function provider(array $config = []): InfileProvider
    {
        return InfileProvider::fromConfig(InfileFixtures::config(['retry_sleep_ms' => 0] + $config));
    }

    /**
     * @return array<string, mixed>
     */
    private function rechazo(string $codigo, string $mensaje): array
    {
        return [
            'resultado' => false,
            'descripcion' => "{$codigo}: rechazo del certificador (ficticio)",
            'descripcion_errores' => [['mensaje_error' => $mensaje]],
        ];
    }

    public function test_error_401_credenciales_invalidas_es_error_de_autenticacion_sin_reintento(): void
    {
        Http::fake([self::UNIFIED => Http::response($this->rechazo('ERROR_401', 'Credenciales inválidas (ficticio)'), 401)]);

        $this->expectException(AuthenticationException::class);

        try {
            $this->provider(['retries' => 2])->issue(InfileFixtures::document(), InfileFixtures::credentials());
        } finally {
            Http::assertSentCount(1);
        }
    }

    public function test_error_403_permisos_insuficientes_es_error_de_autenticacion_sin_reintento(): void
    {
        Http::fake([self::UNIFIED => Http::response($this->rechazo('ERROR_403', 'Usuario sin permiso (ficticio)'), 403)]);

        $this->expectException(AuthenticationException::class);

        try {
            $this->provider(['retries' => 2])->issue(InfileFixtures::document(), InfileFixtures::credentials());
        } finally {
            Http::assertSentCount(1);
        }
    }

    public function test_error_601_falla_dos_veces_y_luego_exito_reenvia_el_mismo_identificador(): void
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
        Http::assertSent(fn ($request): bool => $request->hasHeader('Identificador', 'TEST-0001'));
    }

    public function test_error_602_falla_definitiva_tras_agotar_reintentos_sin_filtrar_secretos(): void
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

    public function test_error_501_xml_no_valido_se_informa_con_los_mensajes_del_certificador(): void
    {
        Http::fake([
            self::UNIFIED => Http::response($this->rechazo('ERROR_501', 'Elemento Totales fuera de orden (ficticio)'), 200),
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

    public function test_error_502_firma_invalida_se_informa_y_enmascara_el_secreto_del_eco(): void
    {
        Http::fake([
            self::UNIFIED => Http::response([
                'resultado' => false,
                'descripcion' => 'Firma inválida',
                'descripcion_errores' => [['mensaje_error' => 'ERROR_502 llave=' . InfileFixtures::SIGNING_KEY]],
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

    public function test_error_471_nit_receptor_inexistente_se_informa_como_rechazo_sin_reintento(): void
    {
        $this->assertRechazoSinReintento('ERROR_471', 'NIT del receptor no existe (ficticio)');
    }

    public function test_error_472_nit_emisor_no_habilitado_se_informa_como_rechazo_sin_reintento(): void
    {
        $this->assertRechazoSinReintento('ERROR_472', 'NIT del emisor no habilitado (ficticio)');
    }

    private function assertRechazoSinReintento(string $codigo, string $mensaje): void
    {
        Http::fake([self::UNIFIED => Http::response($this->rechazo($codigo, $mensaje), 200)]);

        try {
            $this->provider(['retries' => 2])->issue(InfileFixtures::document(), InfileFixtures::credentials());
            $this->fail("Se esperaba RejectedByCertifierException para {$codigo}.");
        } catch (RejectedByCertifierException $exception) {
            $this->assertStringContainsString($mensaje, $exception->getMessage());
        }

        Http::assertSentCount(1);
    }

    public function test_error_429_limite_diario_debe_ser_limite_diario_y_no_rechazo_generico(): void
    {
        $this->markTestIncomplete(
            'Pendiente: el driver Infile no distingue ERROR_429 (límite diario de 2,000). Hoy lo trata como '
            . 'RejectedByCertifierException por ser HTTP 4xx. Ver docs/DECISIONES-F3.md.'
        );
    }

    public function test_error_503_duplicado_debe_devolver_el_uuid_original(): void
    {
        $this->markTestIncomplete(
            'Pendiente: el catálogo indica devolver el UUID original ante duplicado (idempotencia). El driver '
            . 'lo trata como rechazo. Ver docs/DECISIONES-F3.md.'
        );
    }

    public function test_codigo_en_el_cuerpo_con_http_200_debe_mapearse_a_su_excepcion(): void
    {
        $this->markTestIncomplete(
            'Pendiente: el driver no lee un campo «codigo» en el cuerpo (solo HTTP y «resultado»). Si Infile '
            . 'devuelve ERROR_401 o ERROR_429 con HTTP 200, hoy se trata como rechazo genérico. Ver docs/DECISIONES-F3.md.'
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
