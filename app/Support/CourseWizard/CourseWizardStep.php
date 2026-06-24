<?php

namespace App\Support\CourseWizard;

enum CourseWizardStep: string
{
    case CREATE = 'create';
    case QUARTERS = 'quarters';
    case DECISIONS = 'decisions';
    case INDUSTRY = 'industry';
    case FACULTY = 'faculty';
    case DEPLOY = 'deploy';

    /**
     * @return array<int, self>
     */
    public static function ordered(): array
    {
        return [
            self::CREATE,
            self::QUARTERS,
            self::DECISIONS,
            self::INDUSTRY,
            self::FACULTY,
            self::DEPLOY,
        ];
    }

    public static function fromRouteSegment(string $segment): self
    {
        return self::tryFrom($segment) ?? self::CREATE;
    }

    public function label(): string
    {
        return match ($this) {
            self::CREATE => 'Course setup',
            self::QUARTERS => 'Quarters',
            self::DECISIONS => 'Decisions',
            self::INDUSTRY => 'Industry',
            self::FACULTY => 'Faculty',
            self::DEPLOY => 'Deploy',
        };
    }

    public function routeName(): string
    {
        return match ($this) {
            self::CREATE => 'admin.courses.create',
            self::QUARTERS => 'admin.courses.wizard.quarters',
            self::DECISIONS => 'admin.courses.wizard.decisions',
            self::INDUSTRY => 'admin.courses.wizard.industry',
            self::FACULTY => 'admin.courses.wizard.faculty',
            self::DEPLOY => 'admin.courses.wizard.deploy',
        };
    }

    public function position(): int
    {
        return array_search($this, self::ordered(), true) + 1;
    }

    public function requiresCourse(): bool
    {
        return $this !== self::CREATE;
    }
}
