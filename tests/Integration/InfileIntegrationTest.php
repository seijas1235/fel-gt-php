<?php

declare(strict_types=1);

namespace TechPos\FelGt\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use TechPos\FelGt\Data\InfileCredentials;
use TechPos\FelGt\Data\VoidRequest;
use TechPos\FelGt\Enums\Environment;
use TechPos\FelGt\FelGtManager;
use TechPos\FelGt\Tests\Unit\Drivers\Infile\InfileFixtures;

/**
 * Emite una FACT de prueba en el ambiente de pruebas de Infile y la anula.
 *
 * Variables requeridas: FEL_GT_INTEGRATION_INFILE_BASE_URL, _NIT, _USER, _SIGNING_KEY, _API_KEY,
 * _IDENTIFIER, _PATH_UNIFIED y _PATH_SIGN. Opcional: FEL_GT_INTEGRATION_ISSUER_NAME.
 * Las rutas de Infile siguen por confirmar (docs/DECISIONES-F3.md); por eso se pasan por variable.
 */
final class InfileIntegrationTest extends FelIntegrationTestCase
{
    public function test_issues_a_test_invoice_and_voids_it(): void
    {
        $env = $this->requireEnvironment([
            'FEL_GT_INTEGRATION_INFILE_BASE_URL',
            'FEL_GT_INTEGRATION_INFILE_NIT',
            'FEL_GT_INTEGRATION_INFILE_USER',
            'FEL_GT_INTEGRATION_INFILE_SIGNING_KEY',
            'FEL_GT_INTEGRATION_INFILE_API_KEY',
            'FEL_GT_INTEGRATION_INFILE_IDENTIFIER',
            'FEL_GT_INTEGRATION_INFILE_PATH_UNIFIED',
            'FEL_GT_INTEGRATION_INFILE_PATH_SIGN',
        ]);

        $credentials = new InfileCredentials(
            user: $env['FEL_GT_INTEGRATION_INFILE_USER'],
            signingKey: $env['FEL_GT_INTEGRATION_INFILE_SIGNING_KEY'],
            apiKey: $env['FEL_GT_INTEGRATION_INFILE_API_KEY'],
            identifier: $env['FEL_GT_INTEGRATION_INFILE_IDENTIFIER'],
            environment: Environment::Test,
            baseUrl: $env['FEL_GT_INTEGRATION_INFILE_BASE_URL'],
            paths: [
                'unified' => $env['FEL_GT_INTEGRATION_INFILE_PATH_UNIFIED'],
                'sign' => $env['FEL_GT_INTEGRATION_INFILE_PATH_SIGN'],
            ],
        );

        $nit = $env['FEL_GT_INTEGRATION_INFILE_NIT'];
        $document = $this->testInvoice($nit, $this->optionalEnvironment('FEL_GT_INTEGRATION_ISSUER_NAME'));
        $driver = $this->app->make(FelGtManager::class)->driver('infile');

        $issued = $driver->issue($document, $credentials);

        $this->assertTrue($issued->success);
        $this->assertNotSame('', $issued->uuid);

        $voided = $driver->void(new VoidRequest(
            uuid: $issued->uuid,
            reason: 'Anulacion de prueba con datos ficticios',
            date: new DateTimeImmutable('now', new DateTimeZone('America/Guatemala')),
            issuerTaxId: $nit,
            receiverId: InfileFixtures::RECEIVER_NIT,
            originIssuedAt: $document->issuedAt,
        ), $credentials);

        $this->assertTrue($voided->confirmed);
        $this->assertSame($issued->uuid, $voided->uuid);
    }
}
