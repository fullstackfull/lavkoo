<?php

namespace Tests\Support;

/**
 * What a PDF prints, read back, so a test can tell whose product a sheet is for without a PDF library.
 *
 * Both generators this application uses write their text into a Flate-compressed content stream, in two shapes: dompdf as a (string) inside a
 * `TJ` array, and mPDF -- which {@see \App\Traits\PdfGenerator} uses for every panel document -- as a `<hex> Tj`, the hex being the bytes of
 * the text. Reading both costs one more pattern and lets a document from either be asserted on; a stream written by one carries nothing matching
 * the other, so neither reader sees text the other put there.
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

            if (preg_match_all('/\[\((.*?)\)\] TJ/', $content, $matches)) {
                array_push($pieces, ...$matches[1]);
            }

            if (preg_match_all('/<([0-9A-Fa-f]+)>\s*Tj/', $content, $matches)) {
                array_push($pieces, ...array_map(static fn (string $hex): string => (string) hex2bin($hex), $matches[1]));
            }
        }

        return implode(' ', $pieces);
    }
}
