<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary;

use ErnestDefoe\Estuary\Source\ClaimsDiscussions;
use ErnestDefoe\Estuary\Source\Source;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Contracts\Container\Container;

/**
 * Every registered source, in the admin's order. The setting `ernestdefoe-estuary.sources` is a JSON
 * list of {key, on, chip}: on = in the feed at all, chip = selected when the page opens. A source the
 * admin has not arranged yet (a newly enabled extension) is on, selected, and goes last.
 */
class Sources
{
    /** @var list<Source>|null */
    private ?array $all = null;

    /** @param list<class-string<Source>> $classes */
    public function __construct(
        private readonly Container $container,
        private readonly SettingsRepositoryInterface $settings,
        private readonly array $classes,
    ) {
    }

    /** @return list<Source> every registered source, unique by key, in registration order */
    public function all(): array
    {
        if ($this->all === null) {
            $byKey = [];
            foreach ($this->classes as $class) {
                $source = $this->container->make($class);
                if ($source instanceof Source) {
                    $byKey[$source->key()] ??= $source;
                }
            }
            $this->all = array_values($byKey);
        }

        return $this->all;
    }

    /**
     * Every source with the admin's choices, in the admin's order.
     *
     * @return list<array{source: Source, on: bool, chip: bool}>
     */
    public function arranged(): array
    {
        $bySetting = [];
        foreach ($this->setting() as $row) {
            $bySetting[$row['key']] = $row;
        }

        $known = [];
        $added = [];
        foreach ($this->all() as $source) {
            $row = $bySetting[$source->key()] ?? null;
            $entry = ['source' => $source, 'on' => $row['on'] ?? true, 'chip' => $row['chip'] ?? true];
            if ($row !== null) {
                $known[$source->key()] = $entry;
            } else {
                $added[] = $entry;
            }
        }

        $ordered = [];
        foreach (array_keys($bySetting) as $key) {
            if (isset($known[$key])) {
                $ordered[] = $known[$key];
            }
        }

        return [...$ordered, ...$added];
    }

    /** @return list<Source> sources in the feed, in order */
    public function enabled(): array
    {
        return array_values(array_map(
            fn (array $row) => $row['source'],
            array_filter($this->arranged(), fn (array $row) => $row['on']),
        ));
    }

    /** @return list<ClaimsDiscussions> registered sources that own discussions, in the feed or not */
    public function claimingDiscussions(): array
    {
        return array_values(array_filter($this->all(), fn (Source $source) => $source instanceof ClaimsDiscussions));
    }

    /** @return list<array{key: string, on: bool, chip: bool}> */
    private function setting(): array
    {
        $raw = $this->settings->get('ernestdefoe-estuary.sources');
        $rows = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        if (! is_array($rows)) {
            return [];
        }

        $clean = [];
        foreach ($rows as $row) {
            if (is_array($row) && is_string($row['key'] ?? null)) {
                $clean[] = ['key' => $row['key'], 'on' => ($row['on'] ?? true) !== false, 'chip' => ($row['chip'] ?? true) !== false];
            }
        }

        return $clean;
    }
}
