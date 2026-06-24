<?php

namespace App\Support\Faculty;

final readonly class FacultyCourseAction
{
    public function __construct(
        public string $label,
        public string $description,
        public ?string $routeName,
        public ?array $routeParameters,
        public bool $isActionable,
        public string $status,
    ) {}

    public function badgeStyle(): string
    {
        return $this->status;
    }
}
