<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Api;

use ErnestDefoe\Estuary\Sources;
use Flarum\Api\Context;
use Flarum\Api\Schema;
use Flarum\User\User;

/**
 * The filter chips for the forum payload: the sources in the feed that the actor could see anything
 * from, in the admin's order. Administrators also get every registered source, for the settings page.
 * Settings and permissions only: no query.
 */
class ForumFields
{
    public function __construct(private readonly Sources $sources)
    {
    }

    /** @return list<Schema\Arr> */
    public function __invoke(): array
    {
        return [
            Schema\Arr::make('estuarySources')
                ->get(fn (object $forum, Context $context): array => $this->chips($context->getActor())),
            Schema\Arr::make('estuaryAllSources')
                ->visible(fn (object $forum, Context $context): bool => $context->getActor()->isAdmin())
                ->get(fn (): array => array_map(fn (array $row) => [
                    'key' => $row['source']->key(),
                    'label' => $row['source']->label(),
                    'icon' => $row['source']->icon(),
                    'on' => $row['on'],
                    'chip' => $row['chip'],
                ], $this->sources->arranged())),
        ];
    }

    /** @return list<array{key: string, label: string, icon: string, color: string|null, chip: bool}> */
    private function chips(User $actor): array
    {
        $chips = [];
        foreach ($this->sources->arranged() as $row) {
            $source = $row['source'];
            if ($row['on'] && $source->available($actor)) {
                // The colour goes into a style attribute: a #hex colour or nothing, whatever a source returns.
                $color = $source->color();
                $chips[] = [
                    'key' => $source->key(),
                    'label' => $source->label(),
                    'icon' => $source->icon(),
                    'color' => $color !== null && preg_match('/^#[0-9a-f]{3,8}$/i', $color) === 1 ? $color : null,
                    'chip' => $row['chip'],
                ];
            }
        }

        return $chips;
    }
}
