<?php

namespace Tests\Support;

/**
 * What a PDF prints, read back, so a test can tell whose product a sheet is for without a PDF library.
 *
 * Both generators this application uses write their text into a Flate-compressed content stream, in two shapes: dompdf as a (string) inside a
 * `TJ` array, and mPDF -- which {@see \App\Traits\PdfGenerator} uses for every panel document -- as a `<hex> Tj`, the hex being the bytes of
 * the text. With a typeface of its own, as `App\Services\Documents\Paper` gives it, mPDF writes the two bytes of each character instead, in a
 * `(string) Tj` or in the pieces of a `TJ` array. Reading all of them lets a document from either be asserted on; Arabic is written there in the
 * joined shapes of the typeface, which are no letters any more, so only Latin text and figures can be looked for.
 */
trait ReadsPdfText
{
    protected function textOfPdf(string $pdf): string
    {
        preg_match_all('/stream\r?\n(.*?)endstream/s', $pdf, $streams);

        $pieces = [];
        foreach ($streams[1] as $stream) {
            $content = @gzuncompress($stream);
            if ($content === false) {
                continue;
            }

            preg_match_all('/\[((?:\((?:\\\\.|[^\\\\()])*\)|[^\]()])*)\]\s*TJ|(\((?:\\\\.|[^\\\\()])*\))\s*Tj/s', $content, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                preg_match_all('/\(((?:\\\\.|[^\\\\()])*)\)/s', $match[2] ?? $match[1], $strings);
                $text = implode('', array_map(static fn (string $string): string => stripcslashes($string), $strings[1]));
                $pieces[] = str_contains($text, "\0") ? mb_convert_encoding($text, 'UTF-8', 'UTF-16BE') : $text;
            }

            if (preg_match_all('/<([0-9A-Fa-f]+)>\s*Tj/', $content, $matches)) {
                array_push($pieces, ...array_map(static fn (string $hex): string => (string) hex2bin($hex), $matches[1]));
            }
        }

        return implode(' ', $pieces);
    }
}
