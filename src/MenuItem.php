<?php

declare(strict_types=1);

namespace RolfThomas\DdevProjectMenu;

class MenuItem
{
    public function __construct(
        public readonly string $label,
        public readonly string $description,
        public readonly string $path,
        public readonly bool $confirm,
        public readonly string $group,
    ) {}
}
