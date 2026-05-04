<?php

declare(strict_types=1);

namespace RolfThomas\DdevProjectMenu;

class InteractiveMenu
{
    private int $selectedIndex = 0;

    /** @param MenuItem[] $items */
    public function __construct(
        private readonly array $items,
        private readonly string $title,
    ) {}

    public function run(): void
    {
        if ($this->items === []) {
            echo "Keine Scripts mit @label gefunden in private/scripts/\n";
            return;
        }

        $this->enableRawMode();

        try {
            $this->loop();
        } finally {
            $this->disableRawMode();
            $this->showCursor();
            echo "\n";
        }
    }

    private function loop(): void
    {
        while (true) {
            $this->render();
            $key = $this->readKey();

            match ($key) {
                'UP'    => $this->moveUp(),
                'DOWN'  => $this->moveDown(),
                'ENTER' => $this->execute(),
                'q', 'Q', 'CTRL_C' => $this->quit(),
                default => null,
            };
        }
    }

    private function render(): void
    {
        $this->clearScreen();
        $this->hideCursor();

        // Title (figlet already rendered and colored in Application)
        echo $this->title;

        [$termWidth, $termHeight] = $this->terminalSize();
        $leftWidth  = (int)($termWidth * 0.40);
        $rightWidth = $termWidth - $leftWidth - 3; // 3 for " │ "

        $this->renderBorderTop($leftWidth, $rightWidth);

        $groups = $this->groupItems();
        $flatList = $this->buildFlatList($groups);
        $visibleCount = $termHeight - 10; // rough estimate of header rows

        [$scrollOffset] = $this->calcScroll($flatList, $visibleCount);

        $visibleSlice = array_slice($flatList, $scrollOffset, $visibleCount);

        $selected = $this->items[$this->selectedIndex];
        $helpLines = $this->buildHelpLines($selected, $rightWidth);
        $helpLineIndex = 0;

        foreach ($visibleSlice as $row) {
            $helpLine = $helpLines[$helpLineIndex] ?? '';
            $helpLineIndex++;

            if ($row['type'] === 'group') {
                $groupLabel = '  ' . $row['label'];
                $leftPart   = "\033[2m" . $this->padRight($groupLabel, $leftWidth) . "\033[0m";
            } elseif ($row['type'] === 'item') {
                $item = $row['item'];
                $isSelected = ($item === $selected);

                if ($isSelected) {
                    $prefix    = ' ▶ ';
                    $labelText = $this->padRight($prefix . $item->label, $leftWidth);
                    $leftPart  = "\033[7m" . $labelText . "\033[0m";
                } else {
                    $prefix    = '   ';
                    $labelText = $this->padRight($prefix . $item->label, $leftWidth);
                    $leftPart  = $labelText;
                }
            } else {
                $leftPart = $this->padRight('', $leftWidth);
            }

            echo '│' . $leftPart . '│ ' . $this->padRight($helpLine, $rightWidth) . "\n";
        }

        $this->renderBorderBottom($leftWidth, $rightWidth);
    }

    private function renderBorderTop(int $left, int $right): void
    {
        echo '├' . str_repeat('─', $left) . '┬' . str_repeat('─', $right + 2) . "┤\n";
    }

    private function renderBorderBottom(int $left, int $right): void
    {
        echo '└' . str_repeat('─', $left) . '┴' . str_repeat('─', $right + 2) . "┘\n";
    }

    /** @return array<int, array{type: string, label?: string, item?: MenuItem}> */
    private function buildFlatList(array $groups): array
    {
        $flat = [];
        foreach ($groups as $groupName => $items) {
            $flat[] = ['type' => 'group', 'label' => $groupName];
            foreach ($items as $item) {
                $flat[] = ['type' => 'item', 'item' => $item];
            }
            $flat[] = ['type' => 'spacer'];
        }
        return $flat;
    }

    /** @return array<string, MenuItem[]> */
    private function groupItems(): array
    {
        $groups = [];
        foreach ($this->items as $item) {
            $groups[$item->group][] = $item;
        }
        return $groups;
    }

    /** @return string[] */
    private function buildHelpLines(MenuItem $item, int $width): array
    {
        $lines = [];
        $lines[] = "\033[1m" . $item->label . "\033[0m";
        $lines[] = '';

        $descLines = explode("\n", wordwrap($item->description, $width - 2, "\n", true));
        foreach ($descLines as $dl) {
            $lines[] = $dl;
        }

        $lines[] = '';

        if ($item->confirm) {
            $lines[] = "\033[33m⚠  Bestätigung erforderlich\033[0m";
            $lines[] = '';
        }

        $lines[] = "\033[2m[Enter]  Ausführen\033[0m";
        $lines[] = "\033[2m[Q]      Beenden\033[0m";
        $lines[] = "\033[2m[↑↓]     Navigation\033[0m";

        return $lines;
    }

    /** @return int[] [scrollOffset] */
    private function calcScroll(array $flatList, int $visibleCount): array
    {
        // Find flat index of selected item
        $selectedItem = $this->items[$this->selectedIndex];
        $flatIndex = 0;
        foreach ($flatList as $i => $row) {
            if ($row['type'] === 'item' && $row['item'] === $selectedItem) {
                $flatIndex = $i;
                break;
            }
        }

        $scrollOffset = max(0, $flatIndex - (int)($visibleCount / 2));
        $scrollOffset = min($scrollOffset, max(0, count($flatList) - $visibleCount));

        return [$scrollOffset];
    }

    private function moveUp(): void
    {
        if ($this->selectedIndex > 0) {
            $this->selectedIndex--;
        }
    }

    private function moveDown(): void
    {
        if ($this->selectedIndex < count($this->items) - 1) {
            $this->selectedIndex++;
        }
    }

    private function execute(): void
    {
        $item = $this->items[$this->selectedIndex];

        $this->disableRawMode();
        $this->showCursor();
        $this->clearScreen();

        if ($item->confirm) {
            echo "\033[33mBestätigung:\033[0m " . $item->label . "\n";
            echo "Wirklich ausführen? [j/N] ";
            $answer = trim(fgets(STDIN) ?: '');
            if (!in_array(strtolower($answer), ['j', 'y'], true)) {
                echo "Abgebrochen.\n";
                sleep(1);
                $this->enableRawMode();
                return;
            }
        }

        echo "\033[1;32m▶ " . $item->label . "\033[0m\n";
        echo str_repeat('─', 60) . "\n";

        passthru('bash ' . escapeshellarg($item->path));

        echo "\n" . str_repeat('─', 60) . "\n";
        echo "Drücke eine Taste um zurückzukehren...";

        $this->enableRawMode();
        $this->readKey();
    }

    private function quit(): never
    {
        exit(0);
    }

    private function readKey(): string
    {
        $char = fread(STDIN, 1);

        if ($char === "\033") {
            $seq = fread(STDIN, 2);
            return match ($seq) {
                '[A' => 'UP',
                '[B' => 'DOWN',
                '[C' => 'RIGHT',
                '[D' => 'LEFT',
                default => 'ESC',
            };
        }

        if ($char === "\r" || $char === "\n") {
            return 'ENTER';
        }

        if ($char === "\003") { // Ctrl+C
            return 'CTRL_C';
        }

        return $char ?? '';
    }

    private function enableRawMode(): void
    {
        system('stty -icanon -echo min 1 time 0');
    }

    private function disableRawMode(): void
    {
        system('stty sane');
    }

    private function hideCursor(): void
    {
        echo "\033[?25l";
    }

    private function showCursor(): void
    {
        echo "\033[?25h";
    }

    private function clearScreen(): void
    {
        echo "\033[2J\033[H";
    }

    /** @return int[] */
    private function terminalSize(): array
    {
        $width  = (int)shell_exec('tput cols 2>/dev/null') ?: 120;
        $height = (int)shell_exec('tput lines 2>/dev/null') ?: 40;
        return [$width, $height];
    }

    private function padRight(string $text, int $width): string
    {
        $visibleLength = mb_strlen(preg_replace('/\033\[[0-9;]*m/', '', $text) ?? '');
        $padding = max(0, $width - $visibleLength);
        return $text . str_repeat(' ', $padding);
    }
}
