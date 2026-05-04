<?php

declare(strict_types=1);

namespace RolfThomas\DdevProjectMenu;

class Application
{
    public static function run(string $projectRoot): void
    {
        $projectName = basename($projectRoot);

        // Read DDEV project name if available
        $ddevConfig = $projectRoot . '/.ddev/config.yaml';
        if (file_exists($ddevConfig)) {
            $yaml = file_get_contents($ddevConfig);
            if ($yaml !== false && preg_match('/^name:\s*(.+)$/m', $yaml, $m)) {
                $projectName = trim($m[1]);
            }
        }

        $figlet = new FigletTitle();
        $title  = $figlet->render($projectName);

        $scriptsDir = $projectRoot . '/private/scripts';
        $discovery  = new ScriptDiscovery($scriptsDir);
        $items      = $discovery->discover();

        $menu = new InteractiveMenu($items, $title);
        $menu->run();
    }
}
