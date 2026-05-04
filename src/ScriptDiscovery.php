<?php

declare(strict_types=1);

namespace RolfThomas\DdevProjectMenu;

class ScriptDiscovery
{
    public function __construct(
        private readonly string $scriptsDir,
    ) {}

    /** @return MenuItem[] */
    public function discover(): array
    {
        $pattern = rtrim($this->scriptsDir, '/') . '/*.sh';
        $files = glob($pattern);

        if ($files === false || $files === []) {
            return [];
        }

        $items = [];
        foreach ($files as $file) {
            $item = $this->parse($file);
            if ($item !== null) {
                $items[] = $item;
            }
        }

        usort($items, fn(MenuItem $a, MenuItem $b) =>
            strcmp($a->group, $b->group) ?: strcmp($a->label, $b->label)
        );

        return $items;
    }

    private function parse(string $file): ?MenuItem
    {
        $handle = fopen($file, 'r');
        if ($handle === false) {
            return null;
        }

        $label = null;
        $descriptionLines = [];
        $confirm = false;
        $group = 'Sonstige';

        while (($line = fgets($handle)) !== false) {
            $line = rtrim($line);

            if (!str_starts_with($line, '#')) {
                if ($label !== null) {
                    break;
                }
                continue;
            }

            if (preg_match('/^#\s*@label\s+(.+)$/', $line, $m)) {
                $label = trim($m[1]);
            } elseif (preg_match('/^#\s*@description\s+(.+)$/', $line, $m)) {
                $descriptionLines[] = trim($m[1]);
            } elseif (preg_match('/^#\s*@confirm\s+true$/i', $line)) {
                $confirm = true;
            } elseif (preg_match('/^#\s*@group\s+(.+)$/', $line, $m)) {
                $group = trim($m[1]);
            }
        }

        fclose($handle);

        if ($label === null) {
            return null;
        }

        return new MenuItem(
            label: $label,
            description: implode("\n", $descriptionLines),
            path: $file,
            confirm: $confirm,
            group: $group,
        );
    }
}
