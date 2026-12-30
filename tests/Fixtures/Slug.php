<?php

declare(strict_types=1);

namespace Igne\ErrorContract\Tests\Fixtures;

use Igne\ErrorContract\Pattern;
use Igne\ErrorContract\PatternRule;

/**
 * As an application writes a rule of patterns.
 */
final class Slug extends PatternRule
{
    public function patterns(): array
    {
        return [
            new Pattern('slug.characters', '^[a-z0-9-]+$', 'The :attribute may only have lowercase letters, digits and dashes.'),
            new Pattern('slug.start', '^[a-z]', 'The :attribute must start with a letter.'),
        ];
    }
}
