<?php

declare(strict_types=1);

namespace RolfThomas\DdevProjectMenu;

class FigletTitle
{
    private const FONT_FILE = __DIR__ . '/../fonts/terminus.flf';

    private int $height;
    private string $hardblank;
    /** @var array<int, string[]> */
    private array $chars = [];

    public function __construct()
    {
        $this->loadFont(self::FONT_FILE);
    }

    public function render(string $text): string
    {
        $lines = array_fill(0, $this->height, '');

        foreach (mb_str_split($text) as $char) {
            $charLines = $this->getChar(mb_ord($char));
            for ($row = 0; $row < $this->height; $row++) {
                $lines[$row] .= $charLines[$row] ?? '';
            }
        }

        $output = '';
        foreach ($lines as $line) {
            $line = str_replace($this->hardblank, ' ', $line);
            $output .= rtrim($line) . "\n";
        }

        $colored = implode("\n", array_map(
            fn(string $l) => "\033[1;32m" . $l . "\033[0m",
            explode("\n", rtrim($output))
        ));

        return $colored . "\n";
    }

    private function loadFont(string $path): void
    {
        $content = file_get_contents($path);
        if ($content === false) {
            throw new \RuntimeException("Cannot read font file: $path");
        }

        $lines = explode("\n", $content);

        // Header: flf2a<hardblank> height baseline maxLength oldLayout commentLines [printDir [fullLayout [codeTagCount]]]
        $header = explode(' ', $lines[0]);
        $this->hardblank = mb_substr($header[0], -1);
        $this->height    = (int)$header[1];
        $commentLines    = (int)($header[5] ?? 0);

        $dataLines = array_slice($lines, 1 + $commentLines);

        // Detect the end-of-char marker: last non-empty char of the last line of the first char block
        // We read $this->height lines — the last one ends with the marker (doubled = end of char)
        $endMarker = $this->detectEndMarker($dataLines);

        $index = 0;
        $total = count($dataLines);

        // Load ASCII 32–126 (standard chars)
        for ($ascii = 32; $ascii <= 126 && $index < $total; $ascii++) {
            [$charData, $index] = $this->readChar($dataLines, $index, $endMarker);
            $this->chars[$ascii] = $charData;
        }

        // Load any additional code-tagged chars (e.g. extended Unicode)
        while ($index < $total) {
            $tagLine = trim($dataLines[$index] ?? '');
            if ($tagLine === '') {
                $index++;
                continue;
            }
            $codePoint = $this->parseCodeTag($tagLine);
            $index++;
            if ($codePoint === null) {
                continue;
            }
            [$charData, $index] = $this->readChar($dataLines, $index, $endMarker);
            $this->chars[$codePoint] = $charData;
        }
    }

    private function detectEndMarker(array $dataLines): string
    {
        // Standard FLF uses '@' as end marker; detect from first char's last line
        $lastLine = rtrim($dataLines[$this->height - 1] ?? '');
        $last = mb_substr($lastLine, -1);
        return $last !== '' ? $last : '@';
    }

    /**
     * Reads one character block from dataLines starting at $index.
     * Supports both fixed end-markers (@) and per-char end-markers
     * (as used by flfgen-generated fonts like terminus.flf where the
     * marker is the ASCII character itself).
     *
     * @param  string[] $dataLines
     * @return array{string[], int}
     */
    private function readChar(array $dataLines, int $index, string $endMarker): array
    {
        $charData = [];
        $total = count($dataLines);
        $endMarker = null; // detect dynamically per char

        for ($row = 0; $row < $this->height && $index < $total; $row++) {
            $line = rtrim($dataLines[$index++], "\r");
            $trimmed = rtrim($line);

            if ($endMarker === null) {
                // Detect end marker from first line: last char repeated = marker
                $last = mb_substr($trimmed, -1);
                $secondLast = mb_substr($trimmed, -2, 1);
                if ($last === $secondLast && $last !== '') {
                    // Last line of char (double marker) — marker is $last
                    $endMarker = $last;
                    $charData[] = mb_substr($trimmed, 0, -2);
                    break;
                }
                // Single marker at end
                if (mb_strlen($trimmed) > 0) {
                    $endMarker = mb_substr($trimmed, -1);
                    $charData[] = mb_substr($trimmed, 0, -1);
                } else {
                    $charData[] = '';
                }
            } else {
                // Check if this is the last line (double end marker)
                $last = mb_substr($trimmed, -1);
                $secondLast = mb_substr($trimmed, -2, 1);
                if ($last === $endMarker && $secondLast === $endMarker) {
                    $charData[] = mb_substr($trimmed, 0, -2);
                    break;
                }
                // Strip single end marker
                if (mb_substr($trimmed, -1) === $endMarker) {
                    $charData[] = mb_substr($trimmed, 0, -1);
                } else {
                    $charData[] = $trimmed;
                }
            }
        }

        // Pad to full height if needed
        while (count($charData) < $this->height) {
            $charData[] = '';
        }

        return [$charData, $index];
    }

    private function parseCodeTag(string $line): ?int
    {
        // FLF code tags: decimal, 0xHex, 0Octal
        if (preg_match('/^(-?\d+|0x[0-9a-fA-F]+|0[0-7]+)/i', $line, $m)) {
            $raw = $m[1];
            if (str_starts_with(strtolower($raw), '0x')) {
                return hexdec(substr($raw, 2));
            }
            if (str_starts_with($raw, '0') && strlen($raw) > 1) {
                return octdec(substr($raw, 1));
            }
            return (int)$raw;
        }
        return null;
    }

    /** @return string[] */
    private function getChar(int $ascii): array
    {
        if (isset($this->chars[$ascii])) {
            return $this->chars[$ascii];
        }
        return $this->chars[32] ?? array_fill(0, $this->height, '');
    }
}
