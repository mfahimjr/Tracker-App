<?php

namespace App\Support\Ai;

use Smalot\PdfParser\Config as PdfConfig;
use Smalot\PdfParser\Parser as PdfParser;
use Throwable;
use XMLReader;
use ZipArchive;

/**
 * Plain text from a stored file (tracker-2-phase4-ai, requirements 2.2 and 2.6). Macros, scripts and external
 * references are never run: Office files are read as zipped XML with entity loading off, and PDFs are parsed,
 * not rendered. Output is capped, and a file that would take too long fails with a short reason.
 */
class TextExtractor
{
    /** Types read here. Everything else, such as images and ZIP files, is skipped. */
    public const SUPPORTED = [
        'application/pdf',
        'text/plain', 'text/markdown', 'text/csv',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    ];

    public static function supports(?string $mime): bool
    {
        return in_array($mime, self::SUPPORTED, true);
    }

    /** @throws ExtractionFailed */
    public function extract(string $path, string $mime): string
    {
        $max = (int) config('ai.extractor.max_chars');
        $started = microtime(true);

        try {
            $text = match ($mime) {
                'application/pdf' => $this->pdf($path),
                'text/plain', 'text/markdown', 'text/csv' => $this->plain($path, $max),
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => $this->office($path, '#^word/document\.xml$#', ['w:p' => "\n"], $started),
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => $this->office($path, '#^xl/(sharedStrings|worksheets/sheet\d+)\.xml$#', ['si' => "\n", 'row' => "\n", 'c' => "\t"], $started),
                'application/vnd.openxmlformats-officedocument.presentationml.presentation' => $this->office($path, '#^ppt/slides/slide\d+\.xml$#', ['a:p' => "\n"], $started),
                default => throw new ExtractionFailed('Unsupported type.'),
            };
        } catch (ExtractionFailed $e) {
            throw $e;
        } catch (Throwable) {
            throw new ExtractionFailed('The file could not be read.');
        }

        $text = $this->normalise($text);

        return mb_substr($text, 0, $max);
    }

    private function plain(string $path, int $max): string
    {
        $raw = (string) file_get_contents($path, false, null, 0, $max * 4);
        $text = mb_check_encoding($raw, 'UTF-8') ? $raw : mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');

        return str_starts_with($text, "\u{FEFF}") ? substr($text, 3) : $text;
    }

    private function pdf(string $path): string
    {
        $config = new PdfConfig;
        // Images are not needed for text and are the costly part of big scanned files.
        $config->setRetainImageContent(false);
        $config->setDecodeMemoryLimit(64 * 1024 * 1024);
        $text = (new PdfParser([], $config))->parseFile($path)->getText();
        if (trim($text) === '') {
            throw new ExtractionFailed('No text layer (scanned PDFs are not read).');
        }

        return $text;
    }

    /**
     * Text nodes of the matching XML parts, in zip order, with breaks after the given elements.
     *
     * @param  array<string, string>  $breaks
     */
    private function office(string $path, string $parts, array $breaks, float $started): string
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new ExtractionFailed('The file is not a valid Office document.');
        }
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat && preg_match($parts, $stat['name'])) {
                if ($stat['size'] > (int) config('ai.extractor.max_zip_entry_bytes')) {
                    $zip->close();
                    throw new ExtractionFailed('A part of the file is too large to read.');
                }
                $names[] = $stat['name'];
            }
        }
        natsort($names);

        $out = '';
        foreach ($names as $name) {
            $xml = (string) $zip->getFromName($name);
            $out .= $this->xmlText($xml, $breaks)."\n";
            if (microtime(true) - $started > (int) config('ai.extractor.max_seconds')) {
                $zip->close();
                throw new ExtractionFailed('Reading the file took too long.');
            }
        }
        $zip->close();

        return $out;
    }

    /**
     * Streams the XML so memory stays flat. DTDs and entity substitution are refused, which blocks entity
     * expansion and external references.
     *
     * @param  array<string, string>  $breaks
     */
    private function xmlText(string $xml, array $breaks): string
    {
        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $xml)) {
            throw new ExtractionFailed('The file contains a DTD, which is not allowed.');
        }
        $reader = XMLReader::XML($xml, null, LIBXML_NONET | LIBXML_NOCDATA);
        if (! $reader instanceof XMLReader) {
            throw new ExtractionFailed('The file could not be read.');
        }
        $reader->setParserProperty(XMLReader::SUBST_ENTITIES, false);
        $reader->setParserProperty(XMLReader::LOADDTD, false);

        $out = '';
        while (@$reader->read()) {
            if ($reader->nodeType === XMLReader::TEXT || $reader->nodeType === XMLReader::CDATA) {
                $out .= $reader->value;
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT && isset($breaks[$reader->name])) {
                $out .= $breaks[$reader->name];
            }
        }
        $reader->close();

        return $out;
    }

    private function normalise(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[^\P{C}\n\t]+/u', ' ', $text) ?? $text;
        $text = preg_replace("/[ \t]+/u", ' ', $text) ?? $text;

        return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
    }
}
