<?php

namespace Tests\Support\Odoo;

use DOMDocument;
use DOMElement;
use DOMXPath;
use InvalidArgumentException;
use stdClass;

/** XML-RPC from the side of the server, written apart from the codec of the shop so that a fault in one is not hidden by the same fault in the other. */
final class FakeOdooXml
{
    /** @return array{0: string, 1: list<mixed>} the method and its parameters */
    public static function call(string $body): array
    {
        $document = new DOMDocument();
        if ($body === '' || !@$document->loadXML($body)) {
            throw new InvalidArgumentException('This is not XML.');
        }
        $path = new DOMXPath($document);
        $parameters = [];
        foreach ($path->query('/methodCall/params/param/value') as $value) {
            $parameters[] = self::read($value);
        }

        return [trim((string) $path->evaluate('string(/methodCall/methodName)')), $parameters];
    }

    private static function read(DOMElement $value): mixed
    {
        $inside = null;
        foreach ($value->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $inside = $child;
                break;
            }
        }
        if ($inside === null) {
            return $value->textContent;
        }

        return match ($inside->nodeName) {
            'int', 'i4', 'i8' => preg_match('/^\s*[+-]?\d+\s*$/', $inside->textContent) === 1 ? (int) $inside->textContent : throw new InvalidArgumentException("invalid literal for int(): {$inside->textContent}"),
            'boolean' => trim($inside->textContent) === '1',
            'double' => is_numeric(trim($inside->textContent)) ? (float) $inside->textContent : throw new InvalidArgumentException("could not convert string to float: {$inside->textContent}"),
            'string', 'dateTime.iso8601' => $inside->textContent,
            'base64' => (string) base64_decode($inside->textContent, true),
            'nil' => null,
            'array' => self::many($inside),
            'struct' => self::struct($inside),
            default => throw new InvalidArgumentException("unknown type {$inside->nodeName}"),
        };
    }

    /** @return list<mixed> */
    private static function many(DOMElement $array): array
    {
        $found = [];
        foreach (self::children($array, 'data') as $data) {
            foreach (self::children($data, 'value') as $value) {
                $found[] = self::read($value);
            }
        }

        return $found;
    }

    /** @return array<string, mixed> */
    private static function struct(DOMElement $struct): array
    {
        $found = [];
        foreach (self::children($struct, 'member') as $member) {
            $found[self::children($member, 'name')[0]->textContent] = self::read(self::children($member, 'value')[0]);
        }

        return $found;
    }

    /** @return list<DOMElement> */
    private static function children(DOMElement $of, string $name): array
    {
        return array_values(array_filter(iterator_to_array($of->childNodes), static fn (mixed $node): bool => $node instanceof DOMElement && $node->nodeName === $name));
    }

    public static function answer(mixed $value): string
    {
        return "<?xml version='1.0'?>\n<methodResponse>\n<params>\n<param>\n" . self::write($value) . "</param>\n</params>\n</methodResponse>\n";
    }

    public static function fault(int $code, string $text): string
    {
        return "<?xml version='1.0'?>\n<methodResponse>\n<fault>\n" . self::write(['faultCode' => $code, 'faultString' => $text]) . "</fault>\n</methodResponse>\n";
    }

    private static function write(mixed $value): string
    {
        return '<value>' . match (true) {
            $value === null => throw new FakeOdooRefusesNothing(),
            is_bool($value) => '<boolean>' . (int) $value . '</boolean>',
            is_int($value) => "<int>{$value}</int>",
            is_float($value) => '<double>' . (floor($value) === $value && abs($value) < 1e15 ? sprintf('%.1f', $value) : json_encode($value)) . '</double>',
            is_string($value) => '<string>' . htmlspecialchars($value, ENT_XML1 | ENT_NOQUOTES) . '</string>',
            $value instanceof stdClass => self::members((array) $value),
            is_array($value) => array_is_list($value) ? '<array><data>' . implode("\n", array_map(self::write(...), $value)) . "</data></array>" : self::members($value),
        } . "</value>\n";
    }

    /** @param array<array-key, mixed> $members */
    private static function members(array $members): string
    {
        $written = '';
        foreach ($members as $name => $value) {
            $written .= '<member><name>' . htmlspecialchars((string) $name, ENT_XML1 | ENT_NOQUOTES) . '</name>' . self::write($value) . '</member>';
        }

        return "<struct>{$written}</struct>";
    }
}
