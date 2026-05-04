# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this package does

`rolf-thomas/ddev-project-menu` is a PHP CLI tool that renders an interactive TUI (terminal UI) when running `ddev project` inside a DDEV project. It scans `private/scripts/*.sh` for scripts annotated with metadata comments, then presents them in a keyboard-navigable menu with a figlet title and a help panel.

## Development setup

```bash
composer install
```

There is no test suite. Manual testing requires a TTY terminal — the TUI cannot be tested via `php -r` pipes alone. Quick smoke test without TTY:

```bash
# Verify script discovery and figlet rendering (no interactive TUI)
php -r "
require 'vendor/autoload.php';
\$f = new RolfThomas\DdevProjectMenu\FigletTitle();
echo \$f->render('TestProject');
\$d = new RolfThomas\DdevProjectMenu\ScriptDiscovery('private/scripts');
foreach (\$d->discover() as \$i) { echo \$i->group . ': ' . \$i->label . PHP_EOL; }
"
```

Full TUI test: install into a DDEV project as a path repository and run `ddev project`.

## Local integration into a host project

In the host project's `composer.json`:

```json
"repositories": {
    "ddev-project-menu": {
        "type": "path",
        "url": "/Users/rtl/Code/Tools/ddev-project-menu",
        "options": { "symlink": true }
    }
},
"require-dev": {
    "rolf-thomas/ddev-project-menu": "@dev"
}
```

The DDEV custom command goes in `.ddev/commands/host/project` (runs on host, not in container — required for interactive TTY).

## Architecture

### Entry point

`bin/ddev-project-menu` resolves the autoloader (works both standalone and when installed as a vendor dependency), then calls `Application::run(getcwd())`.

### Data flow

```
Application::run($projectRoot)
    → reads .ddev/config.yaml for project name
    → FigletTitle::render($name)       — terminus.flf font, outputs ANSI green
    → ScriptDiscovery::discover()      — scans private/scripts/*.sh
    → InteractiveMenu::run()           — blocking TUI loop
```

### Script metadata convention

Scripts are included in the menu only if they have a `@label` annotation. All tags are read from the leading comment block (stops at first non-comment line):

```bash
# @label       Short menu label
# @description Help text shown in the right panel (multiple lines supported)
# @confirm     true   # asks for confirmation before executing
# @group       GroupName  # default: "Sonstige"
```

Scripts without `@label` are silently skipped (used for sourced helpers like `functions.sh`, `ask.sh`).

### FigletTitle — custom FLF parser

`FigletTitle` contains a hand-written FLF font parser (no external library) to avoid `psr/container` version conflicts when installed alongside TYPO3. It handles both standard FLF end-markers (`@`) and the per-character end-markers used by `flfgen`-generated fonts (like `terminus.flf`, where each line ends with the ASCII character itself as marker).

The font file is `fonts/terminus.flf` (from the xero/figlet-fonts repo). To switch fonts, change `FONT_FILE` in `FigletTitle` and drop the `.flf` file into `fonts/`. The parser handles standard ASCII (32–126) plus code-tagged extended characters.

### InteractiveMenu rendering

The TUI uses raw ANSI escape sequences directly (no TUI framework at runtime). Layout is a two-column split: 40% left (menu list with group headers), 60% right (help panel for the selected item). Terminal size is queried via `tput`. The menu scrolls to keep the selection centred. `stty -icanon -echo` enables raw keypress reading; `stty sane` restores it in a `finally` block.

When a script is executed (`passthru`), raw mode is disabled so the script's own interactive prompts (e.g. `ask.sh`) work normally.
