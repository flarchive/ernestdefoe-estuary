<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Integration;

use ErnestDefoe\Estuary\Feed\Entry;
use ErnestDefoe\Estuary\Source\QuerySource;
use ErnestDefoe\Estuary\Text;
use ErnestDefoe\Syllabus\Course;
use ErnestDefoe\Syllabus\Uploads;
use Flarum\Http\UrlGenerator;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Syllabus courses, by the time they were published. Drafts never show, not even to their teachers. */
class SyllabusSource extends QuerySource
{
    public function __construct(
        private readonly Uploads $uploads,
        private readonly UrlGenerator $url,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function key(): string
    {
        return 'syllabus';
    }

    public function label(): string
    {
        return $this->translator->trans('ernestdefoe-estuary.lib.sources.syllabus');
    }

    public function icon(): string
    {
        return 'fas fa-graduation-cap';
    }

    public function color(): ?string
    {
        return '#3c8dbc';
    }

    public function available(User $actor): bool
    {
        return $actor->hasPermission('syllabus.view');
    }

    /** @return Builder<Course> */
    protected function query(User $actor): Builder
    {
        return Course::query()->visibleTo($actor)->where('syllabus_courses.status', 'published');
    }

    protected function publishedColumn(): string
    {
        return 'syllabus_courses.published_at';
    }

    public function present(array $items, User $actor): array
    {
        $type = $this->translator->trans('ernestdefoe-estuary.lib.types.course');
        $entries = [];
        foreach ($this->collect($items, Course::class) as $id => $course) {
            $level = match ($course->difficulty) {
                'beginner' => $this->translator->trans('ernestdefoe-estuary.lib.badges.course_beginner'),
                'intermediate' => $this->translator->trans('ernestdefoe-estuary.lib.badges.course_intermediate'),
                'advanced' => $this->translator->trans('ernestdefoe-estuary.lib.badges.course_advanced'),
                default => null,
            };
            $entries[$id] = new Entry(
                source: $this->key(),
                id: (int) $course->id,
                publishedAt: self::stamp($course->published_at),
                type: $type,
                title: (string) $course->title,
                url: $this->url->to('forum')->route('syllabus.course', ['id' => $course->id.'-'.$course->slug]),
                userId: $course->user_id !== null ? (int) $course->user_id : null,
                excerpt: Text::excerpt($course->summary !== null && $course->summary !== '' ? $course->summary : $course->description),
                imageUrl: $this->uploads->coverUrl($course),
                badges: $level !== null ? [['label' => $level]] : [],
            );
        }

        return $entries;
    }
}
