<?php

namespace App\Domain\Delivery\Support;

use App\Domain\Delivery\Enums\TaskAudience;
use App\Domain\Delivery\Enums\TaskKind;
use App\Domain\Delivery\Models\Task;
use App\Domain\Delivery\Models\TaskTemplate;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Str;

/**
 * What kind of task a task is and who it is for. Tasks carry a free title, so the type is the template the title
 * starts with ("Poner en alta: BUSINESS CARDS" is "Prepare production files"), else its alert kind, its legacy type or
 * its gate. Templates load once per request.
 */
#[Scoped]
class TaskTypes
{
    /** @var list<array{name: string, template: TaskTemplate}>|null normalized names, longest first */
    private ?array $templates = null;

    /**
     * The task's type for grouping, or null for free-form work.
     */
    public function typeOf(Task $task): ?string
    {
        if ($template = $this->templateOf($task)) {
            return $template->nameFor(app()->getLocale());
        }

        if ($this->isAlert($task)) {
            return __((string) $task->title_key);
        }

        $legacy = (string) $task->getAttribute('type');
        if ($legacy !== '' && $this->normalize($legacy) !== 'subtarea') {
            return Str::ucfirst(mb_strtolower($legacy));
        }

        return $task->kind !== null && $task->kind !== TaskKind::WORK ? $task->kind->label() : null;
    }

    /**
     * Who the task is for: where its gate leads, its template, its alert, its legacy category; else design work.
     */
    public function audienceOf(Task $task): TaskAudience
    {
        if ($task->kind !== null && $task->kind !== TaskKind::WORK && ($audience = TaskAudience::forStatus($task->advances_to))) {
            return $audience;
        }

        if (($template = $this->templateOf($task)) && $template->audience !== null) {
            return $template->audience;
        }

        if ($this->isAlert($task)) {
            return $task->title_key === 'enums.alert_kind.reviewer_follow_up' ? TaskAudience::REVIEWER : TaskAudience::CLIENT;
        }

        return TaskAudience::forLegacyCategory($task->getAttribute('category')) ?? TaskAudience::DESIGN;
    }

    public function templateOf(Task $task): ?TaskTemplate
    {
        foreach ([$task->title, $task->getAttribute('type')] as $text) {
            $normalized = $this->normalize((string) $text);

            if ($normalized === '' || $normalized === 'subtarea') {
                continue;
            }

            foreach ($this->templates() as $candidate) {
                if (str_starts_with($normalized, $candidate['name'])) {
                    return $candidate['template'];
                }
            }
        }

        return null;
    }

    private function isAlert(Task $task): bool
    {
        return filled($task->title_key) && str_starts_with((string) $task->title_key, 'enums.alert_kind.');
    }

    /**
     * @return list<array{name: string, template: TaskTemplate}>
     */
    private function templates(): array
    {
        if ($this->templates !== null) {
            return $this->templates;
        }

        $this->templates = [];
        foreach (TaskTemplate::query()->orderBy('sort')->orderBy('id')->get() as $template) {
            foreach (array_unique(array_filter([$this->normalize((string) $template->name_es), $this->normalize((string) $template->name_en)])) as $name) {
                $this->templates[] = ['name' => $name, 'template' => $template];
            }
        }

        // Longest names first, so a longer template name wins over a shorter one it starts with.
        usort($this->templates, fn (array $a, array $b): int => mb_strlen($b['name']) <=> mb_strlen($a['name']));

        return $this->templates;
    }

    private function normalize(string $text): string
    {
        return trim(preg_replace('/\s+/', ' ', mb_strtolower(Str::ascii($text))) ?? '');
    }
}
