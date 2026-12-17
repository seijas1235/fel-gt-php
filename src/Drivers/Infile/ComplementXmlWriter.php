<?php

declare(strict_types=1);

namespace TechPos\FelGt\Drivers\Infile;

use DateTimeImmutable;
use DOMDocument;
use DOMElement;
use TechPos\FelGt\Data\Complement;
use TechPos\FelGt\Data\Document;
use TechPos\FelGt\Data\ReferenceNote;
use TechPos\FelGt\Enums\DocumentType;
use TechPos\FelGt\Exceptions\ConfigurationException;
use TechPos\FelGt\Support\Money;

/**
 * Complementos de `DatosEmision/Complementos` para Infile: Exportacion, Cambiaria, Especial y la
 * referencia de notas (NCRE/NDEB), que se genera desde `Document::referenceNote`.
 *
 * Convenciones de los valores de `Complement::$values` (decisión en docs/DECISIONES-F3.md):
 * - Exportacion: nombres de campo del XML (INCOTERM, NombreExportador...). Otro nombre se rechaza.
 * - Cambiaria: «NumeroAbono.n», «FechaVencimiento.n» y «MontoAbono.n» con n = 1, 2...
 * - Especial: RetencionISR, RetencionIVA, TotalMenosRetenciones y, opcional, TipoEspecial (atributo
 *   de `Receptor`; lo lee XmlBuilder).
 */
final class ComplementXmlWriter
{
    public const NAME_EXPORT = 'Exportacion';
    public const NAME_CAMBIARIA = 'Cambiaria';
    public const NAME_SPECIAL = 'Especial';
    public const NAME_NOTES = 'Notas';

    private const URI_EXPORT = 'http://www.sat.gob.gt/fel/exportacion.xsd';
    private const URI_CAMBIARIA = 'http://www.sat.gob.gt/fel/cambiaria.xsd';
    private const URI_SPECIAL = 'http://www.sat.gob.gt/fel/especial.xsd';
    private const URI_NOTES = 'http://www.sat.gob.gt/fel/notas.xsd';

    /**
     * Incoterms de la tabla oficial (R p.82). ZZZ = «Otros, especificar en la transmisión electrónica».
     */
    public const INCOTERMS = ['EXW', 'FCA', 'FAS', 'FOB', 'CFR', 'CIF', 'CPT', 'CIP', 'DDP', 'DAP', 'DAT', 'ZZZ'];

    private const EXPORT_FIELDS = [
        'NombreConsignatarioODestinatario',
        'DireccionConsignatarioODestinatario',
        'CodigoConsignatarioODestinatario',
        'NombreComprador',
        'DireccionComprador',
        'CodigoComprador',
        'OtraReferencia',
        'INCOTERM',
        'NombreExportador',
        'CodigoExportador',
    ];

    private const SPECIAL_FIELDS = ['RetencionISR', 'RetencionIVA', 'TotalMenosRetenciones'];

    private const ABONO_FIELDS = ['NumeroAbono', 'FechaVencimiento', 'MontoAbono'];

    /**
     * Tipos de documento que admite cada complemento.
     */
    private const ALLOWED_BY_NAME = [
        self::NAME_EXPORT => ['FACT', 'FCAM'],
        self::NAME_CAMBIARIA => ['FCAM', 'FCAP'],
        self::NAME_SPECIAL => ['FESP'],
    ];

    /**
     * @param array<string, string> $namespaces espacios de nombres por complemento (configuración)
     */
    public function __construct(
        private readonly array $namespaces,
        private readonly string $dteNamespace,
    ) {
    }

    /**
     * @return list<string> errores de validación de los complementos del documento
     */
    public function check(Document $document): array
    {
        $errors = [];
        $seen = [];

        foreach ($document->complements as $complement) {
            $name = $complement->name;

            if (isset($seen[$name])) {
                $errors[] = "complemento {$name}: repetido";
            }

            $seen[$name] = true;

            if (!isset(self::ALLOWED_BY_NAME[$name])) {
                $errors[] = "complemento {$name}: no soportado por el driver Infile";

                continue;
            }

            if (!in_array($document->type->value, self::ALLOWED_BY_NAME[$name], true)) {
                $errors[] = "complemento {$name}: no permitido en {$document->type->value}";

                continue;
            }

            $errors = array_merge($errors, $this->checkValues($complement));
        }

        if (in_array($document->type, [DocumentType::CambiariaInvoice, DocumentType::SmallTaxpayerCambiaria], true)
            && !isset($seen[self::NAME_CAMBIARIA])) {
            $errors[] = "complemento Cambiaria: obligatorio en {$document->type->value}";
        }

        if ($document->type === DocumentType::SpecialInvoice && !isset($seen[self::NAME_SPECIAL])) {
            $errors[] = 'complemento Especial: obligatorio en FESP';
        }

        return $errors;
    }

    /**
     * Tipo especial del receptor en FESP (atributo `Receptor/@TipoEspecial`), o null.
     */
    public static function specialReceiverType(Document $document): ?string
    {
        foreach ($document->complements as $complement) {
            if ($complement->name === self::NAME_SPECIAL && isset($complement->values['TipoEspecial'])) {
                return trim($complement->values['TipoEspecial']);
            }
        }

        return null;
    }

    public static function hasExport(Document $document): bool
    {
        foreach ($document->complements as $complement) {
            if ($complement->name === self::NAME_EXPORT) {
                return true;
            }
        }

        return false;
    }

    /**
     * Escribe los complementos del documento (y la referencia de notas) dentro de `Complementos`.
     */
    public function write(DOMDocument $dom, DOMElement $complementos, Document $document): void
    {
        foreach ($document->complements as $complement) {
            match ($complement->name) {
                self::NAME_EXPORT => $this->writeExport($dom, $complementos, $complement),
                self::NAME_CAMBIARIA => $this->writeCambiaria($dom, $complementos, $complement),
                self::NAME_SPECIAL => $this->writeSpecial($dom, $complementos, $complement),
                default => null,
            };
        }

        if ($document->referenceNote !== null) {
            $this->writeReferenceNote($dom, $complementos, $document->referenceNote);
        }
    }

    /**
     * @return list<string>
     */
    private function checkValues(Complement $complement): array
    {
        return match ($complement->name) {
            self::NAME_EXPORT => $this->checkExport($complement),
            self::NAME_CAMBIARIA => $this->checkCambiaria($complement),
            self::NAME_SPECIAL => $this->checkSpecial($complement),
            default => [],
        };
    }

    /**
     * @return list<string>
     */
    private function checkExport(Complement $complement): array
    {
        $errors = [];

        foreach (array_keys($complement->values) as $key) {
            if (!in_array((string) $key, self::EXPORT_FIELDS, true)) {
                $errors[] = "complemento Exportacion: campo «{$key}» no reconocido";
            }
        }

        $incoterm = $complement->values['INCOTERM'] ?? '';

        if (!in_array($incoterm, self::INCOTERMS, true)) {
            $errors[] = 'complemento Exportacion: INCOTERM inválido o ausente';
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    private function checkCambiaria(Complement $complement): array
    {
        $errors = [];
        $indexes = [];

        foreach ($complement->values as $key => $value) {
            if (preg_match('/^(NumeroAbono|FechaVencimiento|MontoAbono)\.(\d+)$/', (string) $key, $matches) !== 1) {
                $errors[] = "complemento Cambiaria: campo «{$key}» no reconocido";

                continue;
            }

            $indexes[$matches[2]] = true;

            if ($matches[1] === 'MontoAbono' && !Money::isDecimal($value)) {
                $errors[] = "complemento Cambiaria: {$key} debe ser decimal";
            }

            if ($matches[1] === 'FechaVencimiento' && !$this->isDate($value)) {
                $errors[] = "complemento Cambiaria: {$key} debe tener formato AAAA-MM-DD";
            }
        }

        if ($indexes === []) {
            $errors[] = 'complemento Cambiaria: se requiere al menos un abono';
        }

        foreach (array_keys($indexes) as $index) {
            foreach (self::ABONO_FIELDS as $field) {
                if (!array_key_exists("{$field}.{$index}", $complement->values)) {
                    $errors[] = "complemento Cambiaria: falta {$field}.{$index}";
                }
            }
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    private function checkSpecial(Complement $complement): array
    {
        $errors = [];

        foreach (self::SPECIAL_FIELDS as $field) {
            if (!isset($complement->values[$field]) || !Money::isDecimal($complement->values[$field])) {
                $errors[] = "complemento Especial: {$field} es obligatorio y decimal";
            }
        }

        foreach (array_keys($complement->values) as $key) {
            if ((string) $key !== 'TipoEspecial' && !in_array((string) $key, self::SPECIAL_FIELDS, true)) {
                $errors[] = "complemento Especial: campo «{$key}» no reconocido";
            }
        }

        return $errors;
    }

    private function writeExport(DOMDocument $dom, DOMElement $complementos, Complement $complement): void
    {
        $namespace = $this->namespace(self::NAME_EXPORT);
        $wrapper = $this->wrapper($dom, $complementos, self::NAME_EXPORT, self::URI_EXPORT);
        $root = XmlHelper::append($dom, $wrapper, $namespace, 'cex:Exportacion', null, ['Version' => '1']);
        XmlHelper::declareNamespace($root, 'cex', $namespace);

        foreach (self::EXPORT_FIELDS as $field) {
            if (isset($complement->values[$field])) {
                XmlHelper::append($dom, $root, $namespace, "cex:{$field}", $complement->values[$field]);
            }
        }
    }

    private function writeCambiaria(DOMDocument $dom, DOMElement $complementos, Complement $complement): void
    {
        $namespace = $this->namespace(self::NAME_CAMBIARIA);
        $wrapper = $this->wrapper($dom, $complementos, self::NAME_CAMBIARIA, self::URI_CAMBIARIA);
        $root = XmlHelper::append($dom, $wrapper, $namespace, 'cfc:AbonosFacturaCambiaria', null, ['Version' => '1']);
        XmlHelper::declareNamespace($root, 'cfc', $namespace);

        foreach ($this->abonoIndexes($complement) as $index) {
            $abono = XmlHelper::append($dom, $root, $namespace, 'cfc:Abono');

            foreach (self::ABONO_FIELDS as $field) {
                XmlHelper::append($dom, $abono, $namespace, "cfc:{$field}", $complement->values["{$field}.{$index}"]);
            }
        }
    }

    private function writeSpecial(DOMDocument $dom, DOMElement $complementos, Complement $complement): void
    {
        $namespace = $this->namespace(self::NAME_SPECIAL);
        $wrapper = $this->wrapper($dom, $complementos, self::NAME_SPECIAL, self::URI_SPECIAL);
        $root = XmlHelper::append($dom, $wrapper, $namespace, 'cfe:RetencionesFacturaEspecial', null, ['Version' => '1']);
        XmlHelper::declareNamespace($root, 'cfe', $namespace);

        foreach (self::SPECIAL_FIELDS as $field) {
            XmlHelper::append($dom, $root, $namespace, "cfe:{$field}", $complement->values[$field]);
        }
    }

    private function writeReferenceNote(DOMDocument $dom, DOMElement $complementos, ReferenceNote $note): void
    {
        $namespace = $this->namespace('ReferenciasNota');
        $wrapper = $this->wrapper($dom, $complementos, self::NAME_NOTES, self::URI_NOTES);
        $reference = XmlHelper::append($dom, $wrapper, $namespace, 'cno:ReferenciasNota', null, [
            'Version' => '0.0',
            'NumeroAutorizacionDocumentoOrigen' => $note->authorizationUuid,
            'SerieDocumentoOrigen' => $note->series,
            'NumeroDocumentoOrigen' => $note->number,
            'FechaEmisionDocumentoOrigen' => $note->originIssuedAt->format('Y-m-d\TH:i:sP'),
            'MotivoAjuste' => $note->reason,
        ]);
        XmlHelper::declareNamespace($reference, 'cno', $namespace);
    }

    /**
     * Crea `dte:Complemento` con sus atributos de identificación y devuelve el nodo contenedor.
     */
    private function wrapper(DOMDocument $dom, DOMElement $complementos, string $name, string $uri): DOMElement
    {
        return XmlHelper::append($dom, $complementos, $this->dteNamespace, 'dte:Complemento', null, [
            'IDComplemento' => $name,
            'NombreComplemento' => $name,
            'URIComplemento' => $uri,
        ]);
    }

    /**
     * @return list<string>
     */
    private function abonoIndexes(Complement $complement): array
    {
        $indexes = [];

        foreach (array_keys($complement->values) as $key) {
            if (preg_match('/^NumeroAbono\.(\d+)$/', (string) $key, $matches) === 1) {
                $indexes[] = $matches[1];
            }
        }

        usort($indexes, static fn (string $a, string $b): int => (int) $a <=> (int) $b);

        return $indexes;
    }

    private function namespace(string $complement): string
    {
        $namespace = $this->namespaces[$complement] ?? '';

        if ($namespace === '') {
            throw new ConfigurationException("infile: falta el namespace del complemento «{$complement}».");
        }

        return $namespace;
    }

    private function isDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
