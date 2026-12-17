<?php

declare(strict_types=1);

namespace TechPos\FelGt\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use TechPos\FelGt\Data\DigifactCredentials;
use TechPos\FelGt\Data\VoidRequest;
use TechPos\FelGt\Enums\Environment;
use TechPos\FelGt\FelGtManager;

/**
 * Certifica una FACT de prueba en el ambiente de pruebas de Digifact y la anula.
 *
 * Variables requeridas: FEL_GT_INTEGRATION_DIGIFACT_NIT, _USER y _PASSWORD. Opcional:
 * FEL_GT_INTEGRATION_DIGIFACT_BASE_URL (si no, la URL oficial de pruebas de config/fel-gt.php).
 * La anulacion (CancelFelGT) no esta verificada en el ambiente de pruebas (docs/DECISIONES-F4.md):
 * si esta prueba falla en la anulacion, el fallo es informativo y no un defecto del emisor de prueba.
 */
final class DigifactIntegrationTest extends FelIntegrationTestCase
{
    public function test_certifies_a_test_invoice_and_voids_it(): void
    {
        $env = $this->requireEnvironment([
            'FEL_GT_INTEGRATION_DIGIFACT_NIT',
            'FEL_GT_INTEGRATION_DIGIFACT_USER',
            'FEL_GT_INTEGRATION_DIGIFACT_PASSWORD',
        ]);

        $credentials = new DigifactCredentials(
            taxId: $env['FEL_GT_INTEGRATION_DIGIFACT_NIT'],
            user: $env['FEL_GT_INTEGRATION_DIGIFACT_USER'],
            password: $env['FEL_GT_INTEGRATION_DIGIFACT_PASSWORD'],
            environment: Environment::Test,
            baseUrl: $this->optionalEnvironment('FEL_GT_INTEGRATION_DIGIFACT_BASE_URL'),
        );

        $nit = $env['FEL_GT_INTEGRATION_DIGIFACT_NIT'];
        $document = $this->testInvoice($nit, $this->optionalEnvironment('FEL_GT_INTEGRATION_ISSUER_NAME'));
        $driver = $this->app->make(FelGtManager::class)->driver('digifact');

        $issued = $driver->issue($document, $credentials);

        $this->assertTrue($issued->success);
        $this->assertNotSame('', $issued->uuid);

        $voided = $driver->void(new VoidRequest(
            uuid: $issued->uuid,
            reason: 'Anulacion de prueba con datos ficticios',
            date: new DateTimeImmutable('now', new DateTimeZone('America/Guatemala')),
            issuerTaxId: $nit,
            originIssuedAt: $document->issuedAt,
        ), $credentials);

        $this->assertTrue($voided->confirmed);
    }
}
