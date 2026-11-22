<?php

/*
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Frootbox\Events\Courses\Provider;

use DateTimeImmutable;

/**
 * Someone who takes part, with the answers to the fields the date asks of
 * every attendee.
 */
final readonly class Attendee
{
    /**
     * @param array<string, bool|string> $fields answers by key of the field
     */
    public function __construct(
        public string $firstName,
        public string $lastName,
        public ?DateTimeImmutable $dateOfBirth = null,
        public array $fields = [],
    ) {}
}
