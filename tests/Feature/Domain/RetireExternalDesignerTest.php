<?php

namespace Tests\Feature\Domain;

use App\Domain\Delivery\Enums\DeliverableStatus;
use App\Domain\Delivery\Models\Alert;
use App\Domain\Delivery\Models\Task;
use App\Models\Designer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RetireExternalDesignerTest extends DeliveryTestCase
{
    private function migrate(): void
    {
        (require database_path('migrations/2026_12_12_191249_move_external_designer_work_to_euraliz.php'))->up();
    }

    /**
     * @return array{0: User, 1: Designer}
     */
    private function person(string $name, string $slug, bool $external = false): array
    {
        $user = User::factory()->designer()->create(['name' => $name]);
        $designer = Designer::create(['name' => $name, 'slug' => $slug, 'active' => true, 'user_id' => $user->id, 'is_external' => $external]);
        $user->update(['designer_id' => $designer->id]);

        return [$user, $designer];
    }

    public function test_the_external_designers_work_moves_to_euraliz_and_he_is_deleted(): void
    {
        [$external, $legacyExternal] = $this->person('Diseñador Externo', 'disenador-externo', external: true);
        [$euraliz, $legacyEuraliz] = $this->person('Euralíz Bravo', 'euraliz');
        $piece = $this->deliverable(DeliverableStatus::READY, ['assignee_id' => $external->id, 'designer_id' => $legacyExternal->id]);
        $shared = $this->deliverable(DeliverableStatus::IN_DESIGN, ['assignee_id' => $euraliz->id]);
        DB::table('designer_order')->insert([
            ['order_id' => $piece->id, 'designer_id' => $legacyExternal->id],
            ['order_id' => $shared->id, 'designer_id' => $legacyExternal->id],
            ['order_id' => $shared->id, 'designer_id' => $legacyEuraliz->id],
        ]);
        $task = Task::factory()->create(['order_id' => $shared->id, 'assignee_user_id' => $external->id]);
        $alert = Alert::factory()->create(['deliverable_id' => $piece->id, 'user_id' => $external->id]);
        $untouched = $this->deliverable(DeliverableStatus::READY, ['assignee_id' => null]);

        $this->migrate();

        $this->assertSame($euraliz->id, $piece->refresh()->assignee_id);
        $this->assertSame($legacyEuraliz->id, $piece->designer_id);
        $this->assertSame($euraliz->id, $task->refresh()->assignee_user_id);
        $this->assertSame($euraliz->id, $alert->refresh()->user_id);
        $this->assertNull($untouched->refresh()->assignee_id);
        $this->assertSame(
            [[$piece->id, $legacyEuraliz->id], [$shared->id, $legacyEuraliz->id]],
            DB::table('designer_order')->orderBy('order_id')->get()->map(fn ($row): array => [$row->order_id, $row->designer_id])->all(),
        );
        $this->assertDatabaseHas('order_events', ['order_id' => $piece->id, 'event_type' => 'assignee_changed', 'previous_value' => 'Diseñador Externo', 'new_value' => 'Euralíz Bravo']);
        $this->assertDatabaseMissing('order_events', ['order_id' => $shared->id, 'event_type' => 'assignee_changed']);
        $this->assertDatabaseMissing('users', ['id' => $external->id]);
        $this->assertDatabaseMissing('designers', ['id' => $legacyExternal->id]);
    }

    public function test_it_does_nothing_when_either_person_is_missing(): void
    {
        [$external] = $this->person('Diseñador Externo', 'disenador-externo', external: true);
        $piece = $this->deliverable(DeliverableStatus::READY, ['assignee_id' => $external->id]);

        $this->migrate();

        $this->assertSame($external->id, $piece->refresh()->assignee_id);
        $this->assertDatabaseHas('users', ['id' => $external->id]);
    }
}
