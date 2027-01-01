<?php

namespace App\Services\Fulfillment\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * A SOAP 1.1 message (document/literal) written out of a list of fields and read back into one.
 *
 * The fields are written in the order they are given, because a contract that says `sequence` refuses them in any other. A null is a field that has to
 * be there and has no value (`xsi:nil`); what may be left out is left out by not naming it. An answer that brings a document type is not read at all:
 * nothing a carrier sends needs one, and it is how a parser is made to open files and addresses.
 */
final class SoapBody
{
    public const CONTENT_TYPE = 'text/xml; charset=utf-8';

    private const ENVELOPE = 'http://schemas.xmlsoap.org/soap/envelope/';
    private const INSTANCE = 'http://www.w3.org/2001/XMLSchema-instance';

    private const NOT_LOGGED = [
        'ClientInfo', 'Shipper', 'Consignee', 'ThirdParty', 'PartyAddress', 'Contact', 'Address', 'PickupAddress', 'PickupContact', 'LabelURL', 'LabelFileContents',
        'FileContents', 'FileUrl', 'Comments',
    ];

    /**
     * @param array<string, mixed> $fields
     * @param array<string, string> $foreign namespaces of elements that are not of this contract, by the name of the element
     */
    public static function write(string $request, string $namespace, array $fields, array $foreign = []): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $envelope = $document->appendChild($document->createElementNS(self::ENVELOPE, 'soap:Envelope'));
        $envelope->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xsi', self::INSTANCE);
        $body = $envelope->appendChild($document->createElementNS(self::ENVELOPE, 'soap:Body'));
        self::put($body->appendChild($document->createElementNS($namespace, $request)), $namespace, $fields, $foreign);

        return (string) $document->saveXML();
    }

    /** @return array<string, mixed>|null what the body of the message holds, by the names of its elements; null where it is no such message */
    public static function read(string $xml): ?array
    {
        if (trim($xml) === '' || stripos($xml, '<!DOCTYPE') !== false) {
            return null;
        }

        $before = libxml_use_internal_errors(true);
        $document = new DOMDocument();
        $isRead = $document->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $body = $isRead ? $document->getElementsByTagNameNS(self::ENVELOPE, 'Body')->item(0) : null;
        $held = $body === null ? null : self::valueOf($body);

        return is_array($held) ? $held : null;
    }

    /**
     * The elements of a list, whichever way it came: one element alone is read as itself and several as a list.
     *
     * @return list<mixed>
     */
    public static function listed(mixed $held): array
    {
        return match (true) {
            $held === null, $held === '', $held === [] => [],
            is_array($held) && array_is_list($held) => $held,
            default => [$held],
        };
    }

    /**
     * What a log may keep of an answer: no address, no contact, no paper and no link to one. A link to a waybill opens the customer's name and door to
     * whoever holds it, and an answer that could not be read may hold anything, so of that one only the length is kept.
     *
     * @param array<string, mixed>|null $held
     * @return array<string, mixed>
     */
    public static function forLog(?array $held, string $raw = ''): array
    {
        if ($held === null) {
            return ['unread_bytes' => strlen($raw)];
        }

        return array_map(static fn (mixed $value): mixed => is_array($value) ? self::forLog($value) : $value, array_diff_key($held, array_flip(self::NOT_LOGGED)));
    }

    /** @param array<string, mixed> $fields @param array<string, string> $foreign */
    private static function put(DOMElement $parent, string $namespace, array $fields, array $foreign): void
    {
        foreach ($fields as $name => $value) {
            $space = $foreign[$name] ?? $namespace;
            foreach (is_array($value) && array_is_list($value) && $value !== [] ? $value : [$value] as $one) {
                $element = $parent->appendChild($parent->ownerDocument->createElementNS($space, $space === $namespace ? $name : 'other:' . $name));
                match (true) {
                    is_array($one) => self::put($element, $namespace, $one, $foreign),
                    $one === null => $element->setAttributeNS(self::INSTANCE, 'xsi:nil', 'true'),
                    default => $element->appendChild($parent->ownerDocument->createTextNode(self::written($one))),
                };
            }
        }
    }

    private static function written(mixed $value): string
    {
        // A control character is not allowed in XML at all, and one in a customer's address must not stop a parcel.
        return is_bool($value) ? ($value ? 'true' : 'false') : (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $value);
    }

    private static function valueOf(DOMNode $node): mixed
    {
        $held = [];
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $held[$child->localName][] = self::valueOf($child);
            }
        }
        if ($held !== []) {
            return array_map(static fn (array $values): mixed => count($values) === 1 ? $values[0] : $values, $held);
        }

        return $node instanceof DOMElement && $node->getAttributeNS(self::INSTANCE, 'nil') === 'true' ? null : trim($node->textContent);
    }
}
