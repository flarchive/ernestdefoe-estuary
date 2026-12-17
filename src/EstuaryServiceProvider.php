<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary;

use ErnestDefoe\Estuary\Discussions\VisibleDiscussions;
use ErnestDefoe\Estuary\Source\Source;
use Flarum\Foundation\AbstractServiceProvider;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Contracts\Container\Container;

class EstuaryServiceProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        // Filled by Extend\Feed, from this extension and any other.
        $this->container->bind('ernestdefoe-estuary.sources', fn () => []);
        $this->container->bind('ernestdefoe-estuary.discussion-constraints', fn () => []);

        $this->container->singleton(Sources::class, fn (Container $container) => new Sources(
            $container,
            $container->make(SettingsRepositoryInterface::class),
            self::sourceClasses($container->make('ernestdefoe-estuary.sources')),
        ));

        $this->container->singleton(VisibleDiscussions::class, fn (Container $container) => new VisibleDiscussions(
            self::constraints($container, $container->make('ernestdefoe-estuary.discussion-constraints')),
        ));
    }

    /** @return list<class-string<Source>> */
    private static function sourceClasses(mixed $classes): array
    {
        $valid = [];
        foreach (is_array($classes) ? $classes : [] as $class) {
            if (is_string($class) && is_a($class, Source::class, true)) {
                $valid[] = $class;
            }
        }

        return $valid;
    }

    /** @return list<callable(\Illuminate\Database\Eloquent\Builder<\Flarum\Discussion\Discussion>, \Flarum\User\User): void> */
    private static function constraints(Container $container, mixed $classes): array
    {
        $constraints = [];
        foreach (is_array($classes) ? $classes : [] as $class) {
            $constraint = is_string($class) ? $container->make($class) : null;
            if (is_callable($constraint)) {
                $constraints[] = $constraint;
            }
        }

        return $constraints;
    }
}
