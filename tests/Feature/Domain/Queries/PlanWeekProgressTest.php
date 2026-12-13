<?php

namespace Tests\Feature\Domain\Queries;

use App\Application\Delivery\Queries\PlanWeekProgress;
use App\Application\Delivery\Queries\PlanWeekQuery;
use App\Domain\Delivery\Enums\DeliverableStatus;
use App\Domain\Delivery\Enums\TaskAudience;
use App\Domain\Delivery\Models\Deliverable;
use App\Domain\Delivery\Models\Task;
use App\Domain\Delivery\Models\TaskTemplate;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PlanWeekProgressTest extends QueryTestCase
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    private function task(Deliverable $deliverable, string $day, string $title, array $attributes = []): Task
    {
        return Task::factory()->create(['order_id' => $deliverable->id, 'scheduled_date' => $day, 'title' => $title, ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function doneTask(Deliverable $deliverable, string $day, string $title, string $finishedOn, array $attributes = []): Task
    {
        return $this->task($deliverable, $day, $title, ['status' => 'done', 'completed_at' => $finishedOn.' 15:00:00', ...$attributes]);
    }

    public function test_today_week_plan_kept_carry_over_and_day_strip(): void
    {
        $ana = User::factory()->designer()->create(['wip_limit' => 10]);
        $piece = $this->makeDeliverable(DeliverableStatus::IN_DESIGN, null, ['assignee_id' => $ana->id]);
        $this->task($piece, '2026-11-18', 'From last week', ['points' => 2]);
        $this->doneTask($piece, '2026-11-23', 'Kept on Monday', '2026-11-23', ['points' => 2]);
        $this->task($piece, '2026-11-24', 'Still open from Tuesday', ['points' => 3]);
        $this->doneTask($piece, '2026-11-24', 'Finished a day late', '2026-11-25', ['points' => 1]);
        $this->task($piece, '2026-11-25', 'Open today', ['points' => 5]);
        $this->doneTask($piece, '2026-11-25', 'Done today', '2026-11-25', ['points' => 1]);
        $this->task($piece, '2026-11-26', 'Tomorrow', ['points' => 1]);
        $this->makeDeliverable(DeliverableStatus::READY, null, ['assignee_id' => $ana->id, 'planned_for' => '2026-11-25']);

        $plan = app(PlanWeekQuery::class)->run(Carbon::parse('2026-11-23'), today: Carbon::parse('2026-11-25'));
        $progress = app(PlanWeekProgress::class)->for($plan, $plan->rows, Carbon::parse('2026-11-25 10:00'));

        $this->assertSame('2026-11-25', $progress['today']['date']->toDateString());
        $this->assertSame(['total' => 4, 'done' => 1, 'points' => 8, 'pointsDone' => 1], array_diff_key($progress['today'], ['date' => 0]), 'Today counts the carried task and the planned piece without tasks.');
        $this->assertSame(['total' => 8, 'done' => 3, 'points' => 15, 'pointsDone' => 4], $progress['week'], 'The week counts the planned piece without tasks, like its day.');
        $this->assertSame(['kept' => 2, 'due' => 5], $progress['onTime'], 'Done on or before its day counts; a late finish and open past work do not.');
        $this->assertSame(2, $progress['carried']);
        $this->assertSame(
            [['2026-11-23', 1, 1, false, true], ['2026-11-24', 2, 1, false, true], ['2026-11-25', 4, 1, true, false], ['2026-11-26', 1, 0, false, false], ['2026-11-27', 0, 0, false, false]],
            array_map(fn (array $day): array => [$day['date']->toDateString(), $day['total'], $day['done'], $day['isToday'], $day['isPast']], $progress['days']),
        );
    }

    public function test_a_past_week_has_no_today_and_an_empty_week_has_no_plan_kept(): void
    {
        $plan = app(PlanWeekQuery::class)->run(Carbon::parse('2026-11-23'), today: Carbon::parse('2026-12-10'));
        $progress = app(PlanWeekProgress::class)->for($plan, $plan->rows, Carbon::parse('2026-12-10'));

        $this->assertNull($progress['today']);
        $this->assertNull($progress['onTime']);
        $this->assertSame(['total' => 0, 'done' => 0, 'points' => 0, 'pointsDone' => 0], $progress['week']);
        $this->assertSame([], $progress['groups']);
    }

    public function test_tasks_are_grouped_by_type_most_open_first_with_other_tasks_last(): void
    {
        app()->setLocale('en');
        DB::table('task_templates')->delete();
        TaskTemplate::create(['name_en' => 'Follow up with client', 'name_es' => 'Seguimiento cliente', 'audience' => 'client', 'sort' => 1]);
        TaskTemplate::create(['name_en' => 'Prepare production files', 'name_es' => 'Poner en alta', 'audience' => 'production', 'sort' => 2]);
        $ana = User::factory()->designer()->create(['wip_limit' => 10]);
        $piece = $this->makeDeliverable(DeliverableStatus::IN_DESIGN, null, ['assignee_id' => $ana->id]);
        $laterFiles = $this->task($piece, '2026-11-26', 'Poner en alta: FLYERS');
        $earlierFiles = $this->task($piece, '2026-11-24', 'poner en ALTA');
        $doneFiles = $this->doneTask($piece, '2026-11-23', 'Poner en alta: BUSINESS CARDS', '2026-11-23');
        $followUp = $this->task($piece, '2026-11-25', 'Seguimiento cliente');
        $free = collect(['Draw logo', 'Pick colors', 'Mock up sign'])->map(fn (string $title): Task => $this->task($piece, '2026-11-25', $title));

        $plan = app(PlanWeekQuery::class)->run(Carbon::parse('2026-11-23'), today: Carbon::parse('2026-11-25'));
        $groups = app(PlanWeekProgress::class)->for($plan, $plan->rows, Carbon::parse('2026-11-25'))['groups'];

        $this->assertSame(['Prepare production files', 'Follow up with client', 'Other tasks'], array_column($groups, 'label'));
        $this->assertSame([TaskAudience::PRODUCTION, TaskAudience::CLIENT, TaskAudience::DESIGN], array_column($groups, 'audience'));
        $this->assertSame([$earlierFiles->id, $laterFiles->id], $groups[0]['open']->pluck('id')->all(), 'Open tasks run by day.');
        $this->assertSame([$doneFiles->id], $groups[0]['done']->pluck('id')->all());
        $this->assertSame([$followUp->id], $groups[1]['open']->pluck('id')->all());
        $this->assertEqualsCanonicalizing($free->pluck('id')->all(), $groups[2]['open']->pluck('id')->all(), 'Other tasks stays last even with the most open.');
    }
}
