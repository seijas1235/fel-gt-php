<?php

declare(strict_types=1);

namespace Technovation\FelGt\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use Technovation\FelGt\Data\InfileCredentials;
use Technovation\FelGt\Data\VoidRequest;
use Technovation\FelGt\Enums\Environment;
use Technovation\FelGt\FelGtManager;
use Technovation\FelGt\Tests\Unit\Drivers\Infile\InfileFixtures;

/**
 * Emite una FACT de prueba en el ambiente de pruebas de Infile y la anula.
 *
 * Variables requeridas: FEL_GT_INTEGRATION_INFILE_NIT, _USER, _SIGNING_KEY, _API_KEY e _IDENTIFIER.
 * Opcional: FEL_GT_INTEGRATION_ISSUER_NAME. Usa los hosts y rutas documentados en el manual de consumo
 * de Infile (config/fel-gt.php): firma en signer-emisores.feel.com.gt y certificacion/anulacion en
 * certificador.feel.com.gt, con el flujo separado (firma y luego certificacion).
 */
final class InfileIntegrationTest extends FelIntegrationTestCase
{
    public function test_issues_a_test_invoice_and_voids_it(): void
    {
        $env = $this->requireEnvironment([
            'FEL_GT_INTEGRATION_INFILE_NIT',
            'FEL_GT_INTEGRATION_INFILE_USER',
            'FEL_GT_INTEGRATION_INFILE_SIGNING_KEY',
            'FEL_GT_INTEGRATION_INFILE_API_KEY',
            'FEL_GT_INTEGRATION_INFILE_IDENTIFIER',
        ]);

        $credentials = new InfileCredentials(
            user: $env['FEL_GT_INTEGRATION_INFILE_USER'],
            signingKey: $env['FEL_GT_INTEGRATION_INFILE_SIGNING_KEY'],
            apiKey: $env['FEL_GT_INTEGRATION_INFILE_API_KEY'],
            identifier: $env['FEL_GT_INTEGRATION_INFILE_IDENTIFIER'],
            environment: Environment::Test,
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
