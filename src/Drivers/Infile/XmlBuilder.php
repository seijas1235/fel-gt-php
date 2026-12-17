<?php

declare(strict_types=1);

namespace TechPos\FelGt\Drivers\Infile;

use DOMDocument;
use DOMElement;
use TechPos\FelGt\Catalogs\PhraseRules;
use TechPos\FelGt\Data\Address;
use TechPos\FelGt\Data\Document;
use TechPos\FelGt\Data\DocumentTotals;
use TechPos\FelGt\Data\ItemTotals;
use TechPos\FelGt\Data\Phrase;
use TechPos\FelGt\Data\TaxAmount;
use TechPos\FelGt\Enums\DocumentType;
use TechPos\FelGt\Exceptions\ValidationException;
use TechPos\FelGt\Support\Money;
use TechPos\FelGt\Support\Nit;
use TechPos\FelGt\Tax\TaxCalculator;

/**
 * Genera el DTE FEL (`GTDocumento/SAT/DTE/DatosEmision`) desde el DTO `Document`.
 *
 * Los importes salen de `TaxCalculator` (bcmath). Las frases se validan con `PhraseRules`. La
 * adenda (`SAT/Adenda`) toma las claves de `Document::$addenda` como elementos hijos; por ejemplo
 * `CorrelativoInterno`. Todo texto pasa por DOMDocument, que escapa los caracteres especiales.
 */
final class XmlBuilder
{
    private const DTE = 'dte';

    /** Valores de TipoEspecial del receptor según el XSD GT_Documento 0.2.0. */
    private const TIPOS_ESPECIALES = ['CUI', 'EXT'];

    public function __construct(
        private readonly InfileSettings $settings,
        private readonly TaxCalculator $calculator,
        private readonly PhraseRules $phraseRules,
        private readonly ComplementXmlWriter $complements,
    ) {
    }

    /**
     * @throws ValidationException con todos los errores locales del documento
     */
    public function build(Document $document): string
    {
        $errors = $this->validate($document);

        if ($errors !== []) {
            throw ValidationException::withErrors($errors);
        }

        $totals = $document->items === [] ? null : $this->calculator->calculateDocument($document);

        $dom = new DOMDocument('1.0', 'UTF-8');
        $root = $this->root($dom);
        $sat = XmlHelper::append($dom, $root, $this->dteNs(), 'dte:SAT', null, ['ClaseDocumento' => 'dte']);
        $dte = XmlHelper::append($dom, $sat, $this->dteNs(), 'dte:DTE', null, ['ID' => 'DatosCertificados']);
        $emission = XmlHelper::append($dom, $dte, $this->dteNs(), 'dte:DatosEmision', null, ['ID' => 'DatosEmision']);

        $this->writeGeneralData($dom, $emission, $document);
        $this->writeIssuer($dom, $emission, $document);
        $this->writeReceiver($dom, $emission, $document);
        $this->writePhrases($dom, $emission, $document->phrases);

        $this->writeItems($dom, $emission, $document, $totals);
        $this->writeTotals($dom, $emission, $document, $totals);

        if ($document->complements !== [] || $document->referenceNote !== null) {
            $complementos = XmlHelper::append($dom, $emission, $this->dteNs(), 'dte:Complementos');
            $this->complements->write($dom, $complementos, $document);
        }

        $this->writeAddenda($dom, $sat, $document->addenda);

        return (string) $dom->saveXML();
    }

    /**
     * @return list<string>
     */
    private function validate(Document $document): array
    {
        $errors = $this->phraseRules->check($document);
        $errors = array_merge($errors, $this->complements->check($document));

        if ($document->referenceNote !== null && !$document->type->requiresReferenceNote()) {
            $errors[] = 'documento.referencia_nota: solo aplica a NCRE y NDEB';
        }

        if (ComplementXmlWriter::hasExport($document)) {
            $errors = array_merge($errors, $this->validateExport($document));
        }

        if ($document->type === DocumentType::SpecialInvoice
            && ComplementXmlWriter::specialReceiverType($document) === null) {
            $errors[] = 'receptor.tipo_especial: obligatorio en FESP (complemento Especial, valor TipoEspecial)';
        }

        $specialType = ComplementXmlWriter::specialReceiverType($document);

        if ($specialType !== null && !in_array($specialType, self::TIPOS_ESPECIALES, true)) {
            $errors[] = "receptor.tipo_especial: «{$specialType}» no permitido; use CUI o EXT (enumeración del XSD GT_Documento 0.2.0)";
        }

        foreach ($document->addenda as $name => $value) {
            if (!XmlHelper::isName((string) $name)) {
                $errors[] = "adenda «{$name}»: nombre XML inválido";
            }

            $errors = array_merge($errors, $this->textErrors($value, "adenda.{$name}"));
        }

        foreach ($this->textFields($document) as $field => $value) {
            $errors = array_merge($errors, $this->textErrors($value, $field));
        }

        return $errors;
    }

    /**
     * Exportación: solo FACT y FCAM, con todos los ítems exentos (unidad gravable 2).
     *
     * @return list<string>
     */
    private function validateExport(Document $document): array
    {
        $errors = [];

        if (!in_array($document->type, [DocumentType::Invoice, DocumentType::CambiariaInvoice], true)) {
            $errors[] = 'exportación: solo permitida en FACT y FCAM';
        }

        foreach ($document->items as $index => $item) {
            $percentage = $item->percentageTax();

            if ($percentage !== null) {
                $errors[] = 'exportación: el ítem ' . ($index + 1) . ' debe ser exento (unidad gravable 2)';
            }
        }

        return $errors;
    }

    /**
     * @return array<string, string>
     */
    private function textFields(Document $document): array
    {
        $fields = [
            'emisor.razon_social' => $document->issuer->legalName,
            'emisor.nombre_comercial' => $document->issuer->tradeName,
            'emisor.codigo_establecimiento' => $document->issuer->establishmentCode,
            'emisor.direccion' => $document->issuer->address->line,
            'emisor.municipio' => $document->issuer->address->municipality,
            'emisor.departamento' => $document->issuer->address->department,
            'receptor.nombre' => $document->receiver->name,
            'receptor.identificador' => $document->receiver->identifier,
        ];

        foreach ($document->items as $index => $item) {
            $fields['item.' . ($index + 1) . '.descripcion'] = $item->description;
            $fields['item.' . ($index + 1) . '.unidad'] = $item->unit;
        }

        return $fields;
    }

    /**
     * @return list<string>
     */
    private function textErrors(string $value, string $field): array
    {
        return XmlHelper::isText($value) ? [] : ["{$field}: contiene caracteres no permitidos en XML"];
    }

    private function root(DOMDocument $dom): DOMElement
    {
        $root = $dom->createElementNS($this->dteNs(), 'dte:GTDocumento');
        $dom->appendChild($root);
        XmlHelper::declareNamespace($root, self::DTE, $this->dteNs());
        $root->setAttributeNS(XmlHelper::XMLNS_NAMESPACE, 'xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $root->setAttribute('Version', $this->settings->dteVersion);

        return $root;
    }

    private function writeGeneralData(DOMDocument $dom, DOMElement $emission, Document $document): void
    {
        $attributes = [
            'CodigoMoneda' => $document->currency->value,
            'FechaHoraEmision' => $document->issuedAt->format('Y-m-d\TH:i:sP'),
            'Tipo' => $document->type->value,
        ];

        if (ComplementXmlWriter::hasExport($document)) {
            $attributes['Exp'] = 'SI';
        }

        XmlHelper::append($dom, $emission, $this->dteNs(), 'dte:DatosGenerales', null, $attributes);
    }

    private function writeIssuer(DOMDocument $dom, DOMElement $emission, Document $document): void
    {
        $issuer = $document->issuer;
        $attributes = [
            'AfiliacionIVA' => $issuer->vatAffiliation->value,
            'CodigoEstablecimiento' => $issuer->establishmentCode,
            'NITEmisor' => Nit::normalize($issuer->taxId),
            'NombreComercial' => $issuer->tradeName,
            'NombreEmisor' => $issuer->legalName,
        ];

        if ($issuer->email !== null) {
            $attributes['CorreoEmisor'] = $issuer->email;
        }

        $element = XmlHelper::append($dom, $emission, $this->dteNs(), 'dte:Emisor', null, $attributes);
        $this->writeAddress($dom, $element, 'dte:DireccionEmisor', $issuer->address);
    }

    private function writeReceiver(DOMDocument $dom, DOMElement $emission, Document $document): void
    {
        $receiver = $document->receiver;
        $attributes = [
            'IDReceptor' => $receiver->identifier,
            'NombreReceptor' => $receiver->name,
        ];

        $specialType = ComplementXmlWriter::specialReceiverType($document);

        if ($specialType !== null) {
            $attributes['TipoEspecial'] = $specialType;
        }

        if ($receiver->email !== null) {
            $attributes['CorreoReceptor'] = $receiver->email;
        }

        $element = XmlHelper::append($dom, $emission, $this->dteNs(), 'dte:Receptor', null, $attributes);

        if ($receiver->address !== null) {
            $this->writeAddress($dom, $element, 'dte:DireccionReceptor', $receiver->address);
        }
    }

    private function writeAddress(DOMDocument $dom, DOMElement $parent, string $name, Address $address): void
    {
        $element = XmlHelper::append($dom, $parent, $this->dteNs(), $name);
        XmlHelper::append($dom, $element, $this->dteNs(), 'dte:Direccion', $address->line);
        XmlHelper::append($dom, $element, $this->dteNs(), 'dte:CodigoPostal', $address->postalCode);
        XmlHelper::append($dom, $element, $this->dteNs(), 'dte:Municipio', $address->municipality);
        XmlHelper::append($dom, $element, $this->dteNs(), 'dte:Departamento', $address->department);
        XmlHelper::append($dom, $element, $this->dteNs(), 'dte:Pais', $address->country);
    }

    /**
     * @param list<Phrase> $phrases
     */
    private function writePhrases(DOMDocument $dom, DOMElement $emission, array $phrases): void
    {
        if ($phrases === []) {
            return;
        }

        $frases = XmlHelper::append($dom, $emission, $this->dteNs(), 'dte:Frases');

        foreach ($phrases as $phrase) {
            $attributes = [
                'TipoFrase' => (string) $phrase->type,
                'CodigoEscenario' => (string) $phrase->scenario,
            ] + $phrase->attributes;

            XmlHelper::append($dom, $frases, $this->dteNs(), 'dte:Frase', null, $attributes);
        }
    }

    private function writeItems(DOMDocument $dom, DOMElement $emission, Document $document, ?DocumentTotals $totals): void
    {
        if ($totals === null) {
            return;
        }

        $items = XmlHelper::append($dom, $emission, $this->dteNs(), 'dte:Items');

        foreach ($document->items as $index => $item) {
            $lineTotals = $totals->lines[$index];
            $element = XmlHelper::append($dom, $items, $this->dteNs(), 'dte:Item', null, [
                'BienOServicio' => $item->type->value,
                'NumeroLinea' => (string) ($index + 1),
            ]);

            XmlHelper::append($dom, $element, $this->dteNs(), 'dte:Cantidad', $item->quantity);
            XmlHelper::append($dom, $element, $this->dteNs(), 'dte:UnidadMedida', $item->unit);
            XmlHelper::append($dom, $element, $this->dteNs(), 'dte:Descripcion', $item->description);
            XmlHelper::append($dom, $element, $this->dteNs(), 'dte:PrecioUnitario', $item->unitPrice);
            XmlHelper::append($dom, $element, $this->dteNs(), 'dte:Precio', $lineTotals->gross);
            XmlHelper::append($dom, $element, $this->dteNs(), 'dte:Descuento', $lineTotals->discount);
            $this->writeLineTaxes($dom, $element, $lineTotals);
            XmlHelper::append($dom, $element, $this->dteNs(), 'dte:Total', $lineTotals->lineTotal);
        }
    }

    private function writeLineTaxes(DOMDocument $dom, DOMElement $line, ItemTotals $lineTotals): void
    {
        if ($lineTotals->taxes === []) {
            return;
        }

        $taxes = XmlHelper::append($dom, $line, $this->dteNs(), 'dte:Impuestos');

        foreach ($lineTotals->taxes as $tax) {
            $this->writeTax($dom, $taxes, $tax);
        }
    }

    private function writeTax(DOMDocument $dom, DOMElement $taxes, TaxAmount $tax): void
    {
        $element = XmlHelper::append($dom, $taxes, $this->dteNs(), 'dte:Impuesto');
        XmlHelper::append($dom, $element, $this->dteNs(), 'dte:NombreCorto', $tax->type->value);
        XmlHelper::append($dom, $element, $this->dteNs(), 'dte:CodigoUnidadGravable', $tax->unitCode);
        XmlHelper::append($dom, $element, $this->dteNs(), 'dte:MontoGravable', $tax->base);

        if ($tax->quantity !== null) {
            XmlHelper::append($dom, $element, $this->dteNs(), 'dte:CantidadUnidadesGravables', $tax->quantity);
        }

        XmlHelper::append($dom, $element, $this->dteNs(), 'dte:MontoImpuesto', $tax->amount);
    }

    private function writeTotals(DOMDocument $dom, DOMElement $emission, Document $document, ?DocumentTotals $totals): void
    {
        $element = XmlHelper::append($dom, $emission, $this->dteNs(), 'dte:Totales');
        $taxTotals = XmlHelper::append($dom, $element, $this->dteNs(), 'dte:TotalImpuestos');

        if ($totals !== null) {
            foreach ($totals->taxTotals as $name => $amount) {
                XmlHelper::append($dom, $taxTotals, $this->dteNs(), 'dte:TotalImpuesto', null, [
                    'NombreCorto' => (string) $name,
                    'TotalMontoImpuesto' => $amount,
                ]);
            }
        }

        $grandTotal = $totals !== null ? $totals->grandTotal : Money::round((string) $document->grandTotal, Money::TOTAL_SCALE);
        XmlHelper::append($dom, $element, $this->dteNs(), 'dte:GranTotal', $grandTotal);
    }

    /**
     * @param array<string, string> $addenda
     */
    private function writeAddenda(DOMDocument $dom, DOMElement $sat, array $addenda): void
    {
        if ($addenda === []) {
            return;
        }

        $adenda = XmlHelper::append($dom, $sat, $this->dteNs(), 'dte:Adenda');

        foreach ($addenda as $name => $value) {
            XmlHelper::append($dom, $adenda, $this->dteNs(), 'dte:' . $name, $value);
        }
    }

    private function dteNs(): string
    {
        return $this->settings->dteNamespace;
    }
}
