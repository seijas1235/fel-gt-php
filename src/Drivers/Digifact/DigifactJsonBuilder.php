<?php

declare(strict_types=1);

namespace TechPos\FelGt\Drivers\Digifact;

use TechPos\FelGt\Catalogs\PhraseRules;
use TechPos\FelGt\Data\Address;
use TechPos\FelGt\Data\Complement;
use TechPos\FelGt\Data\DigifactCredentials;
use TechPos\FelGt\Data\Document;
use TechPos\FelGt\Data\DocumentTotals;
use TechPos\FelGt\Data\Item;
use TechPos\FelGt\Data\Phrase;
use TechPos\FelGt\Data\ReferenceNote;
use TechPos\FelGt\Data\Receiver;
use TechPos\FelGt\Data\TaxAmount;
use TechPos\FelGt\Data\VoidRequest;
use TechPos\FelGt\Enums\DocumentType;
use TechPos\FelGt\Enums\IdentificationType;
use TechPos\FelGt\Enums\ItemType;
use TechPos\FelGt\Enums\TaxType;
use TechPos\FelGt\Exceptions\UnsupportedOperationException;
use TechPos\FelGt\Exceptions\ValidationException;
use TechPos\FelGt\Support\GuatemalaClock;
use TechPos\FelGt\Support\Money;
use TechPos\FelGt\Support\Nit;
use TechPos\FelGt\Tax\TaxCalculator;

/**
 * Arma el JSON NUC de Digifact desde el DTO `Document`, y los cuerpos de anulación y de nota de
 * crédito total. No firma: Digifact certifica con el JSON.
 *
 * Alcance de F4: solo IVA afecto (unidad gravable 1). Impuestos distintos del IVA, exentos,
 * exportación, adenda libre y frases con resolución quedan como UnsupportedOperationException
 * (docs/DECISIONES-F4.md). Los nombres de campo que Digifact escribe así (AdditionlInfo,
 * AditionalInfo, AditionalData) se envían literales, como en los repos de referencia.
 */
final class DigifactJsonBuilder
{
    private const ADENDA_VALIDATION_NAME = 'VALIDAR_REFERENCIA_INTERNA';
    private const ADENDA_VALIDATE = 'VALIDAR';
    private const DATE_FORMAT = 'Y-m-d';
    private const SAT_DATE_TIME_FORMAT = 'Y-m-d\TH:i:s';
    private const ABONO_PATTERN = '/^(NumeroAbono|FechaVencimiento|MontoAbono)\.(\d+)$/';

    private const SPECIAL_FIELDS = ['RetencionISR', 'RetencionIVA', 'TotalMenosRetenciones'];

    /**
     * Complementos que Digifact acepta en F4.
     *
     * @var list<string>
     */
    private const SUPPORTED_COMPLEMENTS = ['Cambiaria', 'Especial'];

    public function __construct(
        private readonly TaxCalculator $calculator,
        private readonly PhraseRules $phraseRules,
    ) {
    }

    /**
     * @return array<string, mixed> JSON NUC listo para `v2/transform/nuc_json`
     *
     * @throws UnsupportedOperationException para lo que F4 no cubre
     * @throws ValidationException para datos incompletos o frases no válidas
     */
    public function certify(Document $document): array
    {
        $this->assertSupportedFeatures($document);

        $errors = array_merge($this->phraseRules->check($document), $this->complementErrors($document));

        if ($errors !== []) {
            throw ValidationException::withErrors($errors);
        }

        $totals = $this->calculator->calculateDocument($document);
        $grandTotal = $document->items === [] ? (string) $document->grandTotal : $totals->grandTotal;

        return [
            'Version' => '1.00',
            'CountryCode' => 'GT',
            'Header' => [
                'DocType' => $document->type->value,
                'IssuedDateTime' => $document->issuedAt->format('Y-m-d\TH:i:sP'),
                'Currency' => $document->currency->value,
            ],
            'Seller' => $this->seller($document),
            'Buyer' => $this->buyer($document->receiver),
            'ThirdParties' => null,
            'Items' => $this->items($document, $totals),
            'Totals' => [
                'TotalTaxes' => [
                    'TotalTax' => [['Description' => 'IVA', 'Amount' => $totals->taxTotals[TaxType::Iva->value] ?? '0.00']],
                ],
                'GrandTotal' => ['InvoiceTotal' => $grandTotal],
            ],
            'AdditionalDocumentInfo' => [
                'AdditionalInfo' => $this->additionalInfo($document),
            ],
        ];
    }

    /**
     * Cuerpo de `CancelFelGT`. La clave del NIT es `TaxId` (producción observada en kakaw; el portal
     * documenta `Taxid`): por confirmar en el ambiente de pruebas.
     *
     * @return array<string, string>
     *
     * @throws ValidationException si faltan datos del DTE original
     */
    public function cancel(VoidRequest $request, DigifactCredentials $credentials): array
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

        if ($errors !== []) {
            throw ValidationException::withErrors($errors);
        }

        return [
            'TaxId' => self::digits((string) $request->issuerTaxId),
            'Autorizacion' => $request->uuid,
            'IdReceptor' => (string) $request->receiverId,
            'FechaEmisionDocumentoAnular' => GuatemalaClock::convert($request->originIssuedAt)->format(self::SAT_DATE_TIME_FORMAT),
            'MotivoAnulacion' => $request->reason,
            'Username' => $credentials->user,
        ];
    }

    /**
     * Cuerpo de `cert/ncredtotal`: nota de crédito total sobre una autorización existente.
     *
     * @return array<string, string>
     */
    public function creditNoteTotal(ReferenceNote $note, DigifactCredentials $credentials, string $reference): array
    {
        return [
            'Staxid' => self::digits($credentials->taxId),
            'Authnumber' => $note->authorizationUuid,
            'FechaEmision' => GuatemalaClock::now()->format('Y-m-d H:i:s'),
            'MotivoAjuste' => $note->reason,
            'ReferenciaInterna' => $reference,
            'Formatos' => 'xml',
            'Username' => $credentials->user,
        ];
    }

    /**
     * Solo dígitos del NIT o CUI, sin guiones ni espacios.
     */
    public static function digits(string $value): string
    {
        return (string) preg_replace('/\D/', '', Nit::normalize($value));
    }

    /**
     * Elementos del documento que F4 no cubre. Se comprueban antes de armar nada.
     *
     * @throws UnsupportedOperationException
     */
    private function assertSupportedFeatures(Document $document): void
    {
        if ($document->addenda !== []) {
            throw new UnsupportedOperationException('Digifact (F4): la adenda libre no está soportada (docs/DECISIONES-F4.md).');
        }

        foreach ($document->complements as $complement) {
            if (!in_array($complement->name, self::SUPPORTED_COMPLEMENTS, true)) {
                throw new UnsupportedOperationException("Digifact (F4): el complemento {$complement->name} no está soportado.");
            }
        }

        foreach ($document->phrases as $phrase) {
            if ($phrase->attributes !== []) {
                throw new UnsupportedOperationException('Digifact (F4): las frases con atributos (resolución) no están soportadas.');
            }
        }

        foreach ($document->items as $item) {
            $this->assertIvaOnly($item);
        }
    }

    /**
     * @throws UnsupportedOperationException si el ítem lleva un impuesto distinto del IVA afecto
     */
    private function assertIvaOnly(Item $item): void
    {
        foreach ($item->taxes as $tax) {
            if ($tax->type !== TaxType::Iva) {
                throw new UnsupportedOperationException("Digifact (F4): el impuesto {$tax->type->value} no está soportado.");
            }

            if ($tax->isExempt()) {
                throw new UnsupportedOperationException('Digifact (F4): el IVA exento (unidad gravable 2) no está soportado; por confirmar.');
            }
        }
    }

    /**
     * @return list<string>
     */
    private function complementErrors(Document $document): array
    {
        $errors = [];
        $complements = $this->complementsByName($document);

        if ($document->type === DocumentType::CambiariaInvoice) {
            $cambiaria = $complements['Cambiaria'] ?? null;

            if ($cambiaria === null) {
                $errors[] = 'complemento Cambiaria: obligatorio en FCAM';
            } else {
                $errors = array_merge($errors, $this->abonoErrors($cambiaria));
            }
        }

        if ($document->type === DocumentType::SpecialInvoice) {
            $especial = $complements['Especial'] ?? null;

            if ($especial === null) {
                $errors[] = 'complemento Especial: obligatorio en FESP';
            } else {
                foreach (self::SPECIAL_FIELDS as $field) {
                    if (!isset($especial->values[$field]) || !Money::isDecimal((string) $especial->values[$field])) {
                        $errors[] = "complemento Especial: {$field} es obligatorio y debe ser decimal";
                    }
                }
            }

            if ($document->phrases !== []) {
                $errors[] = 'frases: Digifact no admite frases en FESP (por confirmar)';
            }
        }

        return $errors;
    }

    /**
     * @return array<string, Complement>
     */
    private function complementsByName(Document $document): array
    {
        $byName = [];

        foreach ($document->complements as $complement) {
            $byName[$complement->name] = $complement;
        }

        return $byName;
    }

    /**
     * @return list<string>
     */
    private function abonoErrors(Complement $cambiaria): array
    {
        $groups = $this->abonoGroups($cambiaria);

        if ($groups === []) {
            return ['complemento Cambiaria: se requiere al menos un abono'];
        }

        $errors = [];

        foreach ($groups as $index => $fields) {
            foreach (['NumeroAbono', 'FechaVencimiento', 'MontoAbono'] as $field) {
                if (!isset($fields[$field])) {
                    $errors[] = "complemento Cambiaria: falta {$field}.{$index}";
                }
            }

            if (isset($fields['MontoAbono']) && !Money::isDecimal($fields['MontoAbono'])) {
                $errors[] = "complemento Cambiaria: MontoAbono.{$index} debe ser decimal";
            }
        }

        return $errors;
    }

    /**
     * Abonos agrupados por índice: [índice => [NumeroAbono, FechaVencimiento, MontoAbono]].
     *
     * @return array<int, array<string, string>>
     */
    private function abonoGroups(Complement $cambiaria): array
    {
        $groups = [];

        foreach ($cambiaria->values as $key => $value) {
            if (preg_match(self::ABONO_PATTERN, (string) $key, $matches) === 1) {
                $groups[(int) $matches[2]][$matches[1]] = (string) $value;
            }
        }

        ksort($groups);

        return $groups;
    }

    /**
     * @return array<string, mixed>
     */
    private function seller(Document $document): array
    {
        $issuer = $document->issuer;
        $seller = [
            'TaxID' => self::digits($issuer->taxId),
            'TaxIDAdditionalInfo' => [
                ['Name' => 'AfiliacionIVA', 'Data' => null, 'Value' => $issuer->vatAffiliation->value],
            ],
            'Name' => $issuer->legalName,
            'BranchInfo' => [
                'Code' => $issuer->establishmentCode,
                'Name' => $issuer->tradeName,
                'AddressInfo' => $this->address($issuer->address),
            ],
        ];

        if ($issuer->email !== null) {
            $seller['Contact'] = ['EmailList' => ['Email' => [$issuer->email]]];
        }

        if ($document->phrases !== []) {
            $seller['AdditionlInfo'] = $this->phrases($document->phrases);
        }

        return $seller;
    }

    /**
     * @return array<string, mixed>
     */
    private function buyer(Receiver $receiver): array
    {
        $buyer = match ($receiver->identificationType) {
            IdentificationType::ConsumerFinal => ['TaxID' => 'CF'],
            IdentificationType::Nit => ['TaxID' => self::digits($receiver->identifier)],
            IdentificationType::Cui => ['TaxID' => self::digits($receiver->identifier), 'TaxIDType' => 'CUI'],
            default => throw new UnsupportedOperationException(
                "Digifact (F4): el tipo de identificación {$receiver->identificationType->value} no está soportado."
            ),
        };

        $buyer['Name'] = $receiver->name;

        if ($receiver->address !== null) {
            $buyer['AddressInfo'] = $this->address($receiver->address);
        }

        if ($receiver->email !== null) {
            $buyer['Contact'] = ['EmailList' => ['Email' => [$receiver->email]]];
        }

        return $buyer;
    }

    /**
     * @return array<string, string>
     */
    private function address(Address $address): array
    {
        return [
            'Address' => $address->line,
            'City' => $address->municipality,
            'District' => $address->municipality,
            'State' => $address->department,
            'Country' => $address->country,
        ];
    }

    /**
     * Frases como pares TipoFrase/Escenario; cada frase es un grupo (Data = número de grupo).
     *
     * @param list<Phrase> $phrases
     *
     * @return list<array<string, string|null>>
     */
    private function phrases(array $phrases): array
    {
        $info = [];

        foreach ($phrases as $index => $phrase) {
            $group = (string) ($index + 1);
            $info[] = ['Name' => 'TipoFrase', 'Data' => $group, 'Value' => (string) $phrase->type];
            $info[] = ['Name' => 'Escenario', 'Data' => $group, 'Value' => (string) $phrase->scenario];
        }

        return $info;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function items(Document $document, DocumentTotals $totals): array
    {
        $items = [];

        foreach ($document->items as $index => $item) {
            $line = $totals->lines[$index];
            $discount = Money::round($item->discount, Money::LINE_SCALE);

            $items[] = [
                'Number' => (string) ($index + 1),
                'Codes' => null,
                'Type' => $this->itemTypeName($item->type),
                'Description' => $item->description,
                'Qty' => Money::round($item->quantity, Money::LINE_SCALE),
                'UnitOfMeasure' => $item->unit,
                'Price' => Money::round($item->unitPrice, Money::LINE_SCALE),
                'Discounts' => Money::compare($discount, '0') > 0
                    ? ['Discount' => [['Amount' => $discount]]]
                    : null,
                'Taxes' => $line->taxes === [] ? null : [
                    'Tax' => array_map(
                        static fn (TaxAmount $tax): array => [
                            'Code' => '1',
                            'Description' => 'IVA',
                            'TaxableAmount' => $tax->base,
                            'Amount' => $tax->amount,
                        ],
                        $line->taxes,
                    ),
                ],
                'Totals' => ['TotalItem' => $line->lineTotal],
            ];
        }

        return $items;
    }

    private function itemTypeName(ItemType $type): string
    {
        return match ($type) {
            ItemType::Good => 'Bien',
            ItemType::Service => 'Servicio',
        };
    }

    /**
     * Adenda ADENDA (referencia de idempotencia) más los complementos del documento.
     *
     * @return list<array<string, mixed>>
     */
    private function additionalInfo(Document $document): array
    {
        $entries = [[
            'Code' => $document->reference->value,
            'Type' => 'ADENDA',
            'AditionalInfo' => [
                ['Name' => self::ADENDA_VALIDATION_NAME, 'Data' => null, 'Value' => self::ADENDA_VALIDATE],
            ],
        ]];

        if ($document->referenceNote !== null) {
            $note = $document->referenceNote;
            $entries[] = [
                'Code' => $document->type->value,
                'Type' => 'COMPLEMENTO',
                'AditionalInfo' => [
                    ['Name' => 'NumeroAutorizacionDocumentoOrigen', 'Data' => null, 'Value' => $note->authorizationUuid],
                    ['Name' => 'FechaEmisionDocumentoOrigen', 'Data' => null, 'Value' => $note->originIssuedAt->format(self::DATE_FORMAT)],
                    ['Name' => 'MotivoAjuste', 'Data' => null, 'Value' => $note->reason],
                    ['Name' => 'NumeroDocumentoOrigen', 'Data' => null, 'Value' => $note->number],
                    ['Name' => 'SerieDocumentoOrigen', 'Data' => null, 'Value' => $note->series],
                ],
            ];
        }

        $complements = $this->complementsByName($document);

        if (isset($complements['Cambiaria'])) {
            $entries[] = [
                'Code' => 'FCAMB',
                'Type' => 'COMPLEMENTO',
                'AditionalData' => ['Data' => $this->abonoData($complements['Cambiaria'])],
            ];
        }

        if (isset($complements['Especial'])) {
            $especial = $complements['Especial'];
            $fields = [];

            foreach (self::SPECIAL_FIELDS as $field) {
                $fields[] = ['Name' => $field, 'Data' => null, 'Value' => Money::round((string) $especial->values[$field], Money::TOTAL_SCALE)];
            }

            $entries[] = ['Code' => 'FESP', 'Type' => 'COMPLEMENTO', 'AditionalInfo' => $fields];
        }

        return $entries;
    }

    /**
     * @return list<array{Info: list<array<string, string|null>>}>
     */
    private function abonoData(Complement $cambiaria): array
    {
        $data = [];

        foreach ($this->abonoGroups($cambiaria) as $index => $fields) {
            $data[] = ['Info' => [
                ['Name' => 'NumeroAbono', 'Data' => null, 'Value' => (string) $index],
                ['Name' => 'FechaVencimiento', 'Data' => null, 'Value' => $fields['FechaVencimiento']],
                ['Name' => 'MontoAbono', 'Data' => null, 'Value' => Money::round($fields['MontoAbono'], Money::TOTAL_SCALE)],
            ]];
        }

        return $data;
    }
}
