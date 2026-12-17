<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Extend;

use ErnestDefoe\Estuary\Source\Source;
use Flarum\Extend\ExtenderInterface;
use Flarum\Extension\Extension;
use Illuminate\Contracts\Container\Container;

/**
 * Adds to the feed from another extension. Wrap it so it only runs while Estuary is enabled, and list
 * `ernestdefoe/estuary` in your composer.json `suggest` and `extra.flarum-extension.optional-dependencies`:
 *
 *     (new Flarum\Extend\Conditional())->whenExtensionEnabled('ernestdefoe-estuary', fn () => [
 *         (new ErnestDefoe\Estuary\Extend\Feed())->source(MySource::class),
 *     ]),
 */
class Feed implements ExtenderInterface
{
    /** @var list<class-string<Source>> */
    private array $sources = [];

    /** @var list<class-string> */
    private array $constraints = [];

    /** @param class-string<Source> $class a Source (usually a QuerySource), built by the container */
    public function source(string $class): static
    {
        $this->sources[] = $class;

        return $this;
    }

    /**
     * An invokable `(Illuminate\Database\Eloquent\Builder $discussions, Flarum\User\User $actor): void`
     * that narrows every discussion the feed shows (discussions and anything built on them, like
     * Anthology chapters). For rules visibility lets moderators past, such as approval.
     *
     * @param class-string $class
     */
    public function constrainDiscussions(string $class): static
    {
        $this->constraints[] = $class;

        return $this;
    }

    public function extend(Container $container, ?Extension $extension = null): void
    {
        $container->extend('ernestdefoe-estuary.sources', fn (array $sources) => [...$sources, ...$this->sources]);
        $container->extend('ernestdefoe-estuary.discussion-constraints', fn (array $constraints) => [...$constraints, ...$this->constraints]);
    }
}
