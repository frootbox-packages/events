<?php

/*
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Frootbox\Events\Blocks;

use Frootbox\Core\Action\ActionException;
use Frootbox\Core\Component\BlockContext;
use Frootbox\Core\Component\BlockController;
use Frootbox\Core\Page\EditMode;
use Frootbox\Core\Url\Urls;
use Frootbox\Core\View\Delivery;
use Frootbox\Database\EntityNotFoundException;
use Frootbox\Events\Courses\BookingForm;
use Frootbox\Events\Courses\BookingSession;
use Frootbox\Events\Courses\ChannelAccess;
use Frootbox\Events\Courses\CourseRendering;
use Frootbox\Events\Courses\Courses;
use Frootbox\Events\Courses\Provider\Detail;
use Frootbox\Events\Courses\Provider\Field;
use Frootbox\Events\Courses\Provider\FieldKind;
use Frootbox\Events\Courses\Provider\FieldOption;
use Frootbox\Events\Courses\Provider\LegalText;

/**
 * The booking form for the date in ?date= (decision 0351): the date with
 * price and free seats, the number of attendees (a button that leads back
 * with the new number and keeps the entries, so fields and total fit), the
 * person who books, the attendees with the fields asked of each, the
 * fields of the booking, the legal texts and the button. Never in the
 * page cache.
 * A further channel as in CourseDates (decision 0360).
 */
final readonly class CourseBooking implements BlockController
{
    private const string ACTION = 'frootbox/events/date.show';

    public function __construct(
        private Courses $courses,
        private CourseRendering $rendering,
        private ChannelAccess $access,
        private BookingSession $session,
        private Urls $urls,
        private Delivery $delivery,
        private EditMode $editMode,
    ) {}

    public function data(BlockContext $context): array
    {
        $this->delivery->withoutCache();
        $flash = $this->session->takeFlash();
        $id = $context->query('date') ?? '';
        $chosen = \is_string($context->options['channel'] ?? null) ? $context->options['channel'] : '';
        $base = ['editing' => $this->editMode->active(), 'flash' => $flash];

        if (!$this->courses->connected()) {
            return ['state' => 'none', ...$base];
        }

        if (!$this->access->shows($chosen, $context->target)) {
            return ['state' => 'restricted', ...$base];
        }

        // After the booking the date stays below the thanks, so the person sees what they booked.
        if (true === ($flash['success'] ?? false)) {
            try {
                $done = '' === $id ? null : $this->rendering->date($this->courses->date(self::ACTION, $id, $chosen), $context->language, false);
            } catch (ActionException|EntityNotFoundException) {
                $done = null;
            }

            return ['state' => 'done', 'date' => $done, ...$base];
        }

        if ('' === $id) {
            return ['state' => 'choose', ...$base];
        }

        try {
            $channel = $this->courses->channel(self::ACTION, $chosen);
            $date = $this->courses->date(self::ACTION, $id, $chosen);
        } catch (EntityNotFoundException) {
            return ['state' => 'missing', ...$base];
        } catch (ActionException $error) {
            return ['state' => 'error', 'error' => (string) $error->template, ...$base];
        }

        $shown = $this->rendering->date($date, $context->language, false);

        if (!$date->bookable()) {
            return ['state' => 'closed', 'date' => $shown, ...$base];
        }

        $values = $flash['values'] ?? [];
        $max = $date->maxAttendees($channel);
        $sent = \is_array($values['attendees'] ?? null) ? \count($values['attendees']) : 0;
        $wanted = $context->query('attendees');
        $count = max(1, min($max, null !== $wanted && ctype_digit($wanted) ? (int) $wanted : max(1, $sent)));
        $page = null === $context->target ? '/' : $this->urls->href($context->target, $context->language) ?? '/';
        $here = $page . '?' . http_build_query(['date' => $date->id, 'attendees' => $count]);

        return [
            'state' => 'ready',
            ...$base,
            'date' => $shown,
            'page' => $page,
            'hidden' => [
                '_return' => $here,
                '_language' => $context->language,
                'date' => $date->id,
                'key' => self::key($values, $date->id),
                'expectedGross' => (string) $date->totalGross($count),
                // A further channel and, for a restricted one, the access of this page (decision 0360).
                ...('' === $chosen ? [] : ['channel' => $chosen]),
                ...array_filter(['access' => $this->access->issue($chosen, $context->target)], static fn(?string $access): bool => null !== $access),
            ],
            'trap' => BookingForm::TRAP,
            'count' => $count,
            'counts' => $max > 1 ? range(1, $max) : [],
            'total' => 0 === $date->totalGross($count) ? null : CourseRendering::money($date->totalGross($count), $date->currency, $context->language),
            'address' => $channel->requires(Detail::Address),
            'phone' => $channel->requires(Detail::Phone),
            'birth' => $channel->requires(Detail::DateOfBirth),
            'recount' => BookingForm::RECOUNT,
            'countName' => BookingForm::COUNT,
            'fields' => self::fields($date->fields),
            'attendeeFields' => self::fields($date->attendeeFields),
            'legal' => array_map(static fn(LegalText $text): array => ['key' => $text->key, 'title' => $text->title, 'url' => $text->url, 'text' => $text->text, 'required' => $text->required], $channel->legal),
            'values' => $values,
            'errors' => $flash['errors'] ?? [],
        ];
    }

    /**
     * The fields of a kind the module knows, as the view shows them. The
     * default fills a field until someone sent the form.
     *
     * @param list<Field> $fields
     *
     * @return list<array<string, mixed>>
     */
    private static function fields(array $fields): array
    {
        return array_map(static fn(Field $field): array => [
            'key' => $field->key,
            'title' => $field->title,
            'kind' => $field->kind?->value,
            'required' => $field->required,
            'options' => array_map(static fn(FieldOption $option): array => ['value' => $option->value, 'title' => $option->title], $field->options),
            'placeholder' => $field->placeholder,
            'hint' => $field->hint,
            'default' => FieldKind::Checkbox === $field->kind ? \in_array(strtolower($field->default ?? ''), ['1', 'true', 'yes', 'on'], true) : $field->default,
        ], array_values(array_filter($fields, static fn(Field $field): bool => null !== $field->kind)));
    }

    /**
     * The key of a try for this date that came back with an error, so sending
     * again books once even if the provider booked without answering in time;
     * a new key otherwise.
     *
     * @param array<string, mixed> $values the entries of the try before
     */
    private static function key(array $values, string $date): string
    {
        $kept = $values['key'] ?? null;

        return \is_string($kept) && ($values['date'] ?? null) === $date && 1 === preg_match('/^[\x21-\x7E]{8,128}$/D', $kept) ? $kept : bin2hex(random_bytes(16));
    }
}
