<?php

declare(strict_types=1);

namespace Technovation\FelGt\Drivers\Infile;

use DOMDocument;
use DOMElement;
use Technovation\FelGt\Exceptions\ValidationException;

/**
 * Utilidades para construir XML con DOMDocument: los valores se escapan por la propia API de DOM
 * y los caracteres no permitidos por XML 1.0 se rechazan antes de llegar al documento.
 */
final class XmlHelper
{
    public const XMLNS_NAMESPACE = 'http://www.w3.org/2000/xmlns/';

    private const INVALID_XML_CHARACTERS = '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u';

    private const XML_NAME = '/^[A-Za-z_][A-Za-z0-9_.-]*$/';

    /**
     * Agrega un elemento hijo con prefijo de namespace, texto y atributos (ya validados).
     *
     * @param array<string, string> $attributes
     */
    public static function append(
        DOMDocument $document,
        DOMElement $parent,
        string $namespace,
        string $qualifiedName,
        ?string $text = null,
        array $attributes = [],
    ): DOMElement {
        $element = $document->createElementNS($namespace, $qualifiedName);

        foreach ($attributes as $name => $value) {
            self::assertName($name, 'atributo');
            self::assertText($value, $name);
            $element->setAttribute($name, $value);
        }

        if ($text !== null) {
            self::assertText($text, $qualifiedName);
            $element->appendChild($document->createTextNode($text));
        }

        $parent->appendChild($element);

        return $element;
    }

    public static function declareNamespace(DOMElement $element, string $prefix, string $namespace): void
    {
        $element->setAttributeNS(self::XMLNS_NAMESPACE, 'xmlns:' . $prefix, $namespace);
    }

    public static function isText(string $value): bool
    {
        return preg_match(self::INVALID_XML_CHARACTERS, $value) !== 1;
    }

    public static function isName(string $name): bool
    {
        return preg_match(self::XML_NAME, $name) === 1;
    }

    public static function assertText(string $value, string $field): void
    {
        if (!self::isText($value)) {
            throw ValidationException::withErrors(["{$field}: contiene caracteres no permitidos en XML"]);
        }
    }

    public static function assertName(string $name, string $field): void
    {
        if (!self::isName($name)) {
            throw ValidationException::withErrors(["{$field}: nombre XML inválido"]);
        }
    }
}
