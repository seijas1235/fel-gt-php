<?php

declare(strict_types=1);

namespace Technovation\FelGt\Drivers\Infile;

use DOMDocument;
use Technovation\FelGt\Data\VoidRequest;
use Technovation\FelGt\Exceptions\ValidationException;
use Technovation\FelGt\Support\Nit;

/**
 * Genera el XML de anulación con los atributos de los ejemplos de INFILE.
 * El namespace y la versión se pueden configurar.
 */
final class AnnulmentXmlBuilder
{
    public function __construct(private readonly InfileSettings $settings)
    {
    }

    /**
     * @throws ValidationException si faltan los datos del DTE original
     */
    public function build(VoidRequest $request): string
    {
        $errors = [];

        if ($request->issuerTaxId === null || !Nit::isValid($request->issuerTaxId)) {
            $errors[] = 'anulacion.nit_emisor: obligatorio y válido';
        }

        if ($request->receiverId === null || trim($request->receiverId) === '') {
            $errors[] = 'anulacion.id_receptor: obligatorio';
        }

        if ($request->originIssuedAt === null) {
            $errors[] = 'anulacion.fecha_emision_original: obligatoria';
        }

        if ($request->receiverId !== null && !XmlHelper::isText($request->receiverId)) {
            $errors[] = 'anulacion.id_receptor: contiene caracteres no permitidos en XML';
        }

        if (!XmlHelper::isText($request->reason)) {
            $errors[] = 'anulacion.motivo: contiene caracteres no permitidos en XML';
        }

        if ($errors !== []) {
            throw ValidationException::withErrors($errors);
        }

        $namespace = $this->settings->annulmentNamespace;
        $dom = new DOMDocument('1.0', 'UTF-8');

        $root = $dom->createElementNS($namespace, 'dte:GTAnulacionDocumento');
        $dom->appendChild($root);
        XmlHelper::declareNamespace($root, 'dte', $namespace);
        $root->setAttribute('Version', $this->settings->annulmentVersion);

        $sat = XmlHelper::append($dom, $root, $namespace, 'dte:SAT');
        $annulment = XmlHelper::append($dom, $sat, $namespace, 'dte:AnulacionDTE', null, ['ID' => 'DatosCertificados']);

        XmlHelper::append($dom, $annulment, $namespace, 'dte:DatosGenerales', null, [
            'ID' => 'DatosAnulacion',
            'NumeroDocumentoAAnular' => $request->uuid,
            'NITEmisor' => Nit::normalize((string) $request->issuerTaxId),
            'IDReceptor' => (string) $request->receiverId,
            'FechaEmisionDocumentoAnular' => $request->originIssuedAt?->format('Y-m-d\TH:i:sP') ?? '',
            'FechaHoraAnulacion' => $request->date->format('Y-m-d\TH:i:sP'),
            'MotivoAnulacion' => $request->reason,
        ]);

        return (string) $dom->saveXML();
    }
}
