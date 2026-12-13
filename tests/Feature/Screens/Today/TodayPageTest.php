<?php

namespace Tests\Feature\Screens\Today;

use App\Domain\Delivery\Enums\AlertKind;
use App\Domain\Delivery\Enums\ApprovalSource;
use App\Domain\Delivery\Enums\DeliverableStatus;
use App\Domain\Delivery\Enums\TaskKind;
use App\Domain\Delivery\Models\Alert;
use App\Domain\Delivery\Models\Approval;
use App\Domain\Delivery\Models\Block;
use App\Domain\Delivery\Models\Deliverable;
use App\Domain\Delivery\Models\Phase;
use App\Domain\Delivery\Models\Task;
use App\Domain\Delivery\Models\WorkOrder;
use App\Livewire\Today\CustomerServiceDashboard;
use App\Livewire\Today\DesignerDashboard;
use App\Livewire\Today\ManagerDashboard;
use App\Livewire\Today\ReviewerSection;
use App\Livewire\Today\SalesDashboard;
use App\Livewire\Today\TodayPage;
use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class TodayPageTest extends TestCase
{
    use RefreshDatabase;

    private const PREVIEWER = 'owner@example.test';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-25 09:00:00'));
        config(['dashboard.role_preview_emails' => [self::PREVIEWER]]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function deliverable(DeliverableStatus $status, array $attributes = [], ?WorkOrder $workOrder = null): Deliverable
    {
        $workOrder ??= WorkOrder::factory()->create(['client_id' => Client::firstOrCreate(['name' => 'ACME SIGNS LLC'])->id]);

        return Deliverable::factory()->for($workOrder, 'workOrder')->inStatus($status)->create($attributes);
    }

    private function task(Deliverable $deliverable, array $attributes = []): Task
    {
        return Task::factory()->create(['order_id' => $deliverable->id, ...$attributes]);
    }

    private function previewer(): User
    {
        return User::factory()->admin()->create(['email' => self::PREVIEWER]);
    }

    // Designer --------------------------------------------------------------------------------------------------------

    public function test_designer_sees_today_carried_over_planned_pieces_and_work_not_on_the_plan(): void
    {
        $designer = User::factory()->designer()->create(['wip_limit' => 4]);
        $mine = $this->deliverable(DeliverableStatus::IN_DESIGN, ['assignee_id' => $designer->id]);
        $this->task($mine, ['title' => 'Today task', 'scheduled_date' => '2026-11-25', 'points' => 3]);
        $this->task($mine, ['title' => 'Yesterday task', 'scheduled_date' => '2026-11-24']);
        $this->task($mine, ['title' => 'Finished yesterday', 'scheduled_date' => '2026-11-24', 'status' => 'done', 'completed_at' => '2026-11-24 15:00:00']);
        $this->task($mine, ['title' => 'Friday task', 'scheduled_date' => '2026-11-27']);
        $this->deliverable(DeliverableStatus::READY, ['assignee_id' => $designer->id, 'planned_for' => '2026-11-25', 'task_name' => 'Planned piece']);
        $this->deliverable(DeliverableStatus::READY, ['assignee_id' => $designer->id, 'task_name' => 'Loose piece']);
        $blocked = $this->deliverable(DeliverableStatus::IN_DESIGN, ['assignee_id' => $designer->id, 'task_name' => 'Blocked piece']);
        Block::factory()->create(['deliverable_id' => $blocked->id]);
        $this->deliverable(DeliverableStatus::CLIENT_REVIEW, ['assignee_id' => $designer->id, 'task_name' => 'Sent piece']);

        $this->actingAs($designer)->get(route('today'))->assertOk()->assertSee('Today task');

        Livewire::actingAs($designer)->test(DesignerDashboard::class, ['personId' => $designer->id])
            ->assertSeeInOrder(['Yesterday task', 'Planned piece', 'Today task'])
            ->assertDontSee('Finished yesterday')
            ->assertSee('Friday task')
            ->assertSee('Loose piece')->assertDontSee('Blocked piece')
            ->assertSee('Sent piece')
            ->assertSee('Acme Signs LLC')
            ->assertSee('1 / 4');
    }

    public function test_ticking_a_gate_task_moves_the_card_and_undo_reopens_it(): void
    {
        $designer = User::factory()->designer()->create();
        $planned = $this->deliverable(DeliverableStatus::IN_DESIGN, ['assignee_id' => $designer->id]);
        $gate = Task::factory()->gate(TaskKind::GATE_SEND_PROOF, DeliverableStatus::INTERNAL_REVIEW)
            ->create(['order_id' => $planned->id, 'scheduled_date' => '2026-11-25']);

        Livewire::actingAs($designer)->test(DesignerDashboard::class, ['personId' => $designer->id])
            ->call('toggleTask', $gate->id)
            ->assertSet('undoTaskId', $gate->id)
            ->call('undoTask')
            ->assertSet('undoTaskId', null);

        $this->assertSame(DeliverableStatus::IN_DESIGN, $planned->refresh()->status);
        $this->assertFalse($gate->refresh()->isDone());

        Livewire::actingAs($designer)->test(DesignerDashboard::class, ['personId' => $designer->id])->call('toggleTask', $gate->id);
        $this->assertSame(DeliverableStatus::INTERNAL_REVIEW, $planned->refresh()->status);
    }

    public function test_designer_cannot_tick_or_open_someone_elses_day(): void
    {
        $designer = User::factory()->designer()->create();
        $other = User::factory()->designer()->create();
        $theirs = $this->deliverable(DeliverableStatus::IN_DESIGN, ['assignee_id' => $other->id]);
        $task = $this->task($theirs, ['scheduled_date' => '2026-11-25']);

        Livewire::actingAs($designer)->test(DesignerDashboard::class, ['personId' => $designer->id])
            ->call('toggleTask', $task->id)->assertDispatched('toast', type: 'error');
        $this->assertFalse($task->refresh()->isDone());

        Livewire::actingAs($designer)->test(DesignerDashboard::class, ['personId' => $other->id])->assertForbidden();
        Livewire::actingAs($designer)->test(DesignerDashboard::class, ['personId' => $other->id, 'readOnly' => true])->assertForbidden();
    }

    public function test_follow_up_due_can_be_marked_done(): void
    {
        $designer = User::factory()->designer()->create();
        $silent = $this->deliverable(DeliverableStatus::CLIENT_REVIEW, ['assignee_id' => $designer->id, 'task_name' => 'Silent piece']);
        $alert = Alert::factory()->create(['deliverable_id' => $silent->id, 'user_id' => $designer->id, 'kind' => AlertKind::CLIENT_FOLLOW_UP_2]);
        Alert::factory()->create(['deliverable_id' => $silent->id, 'user_id' => $designer->id, 'kind' => AlertKind::CLIENT_FOLLOW_UP_3, 'due_on' => '2026-11-30']);

        $component = Livewire::actingAs($designer)->test(DesignerDashboard::class, ['personId' => $designer->id])
            ->assertSee(AlertKind::CLIENT_FOLLOW_UP_2->label())
            ->assertDontSee(AlertKind::CLIENT_FOLLOW_UP_3->label());

        $component->call('resolveAlert', $alert->id)->assertDontSee(AlertKind::CLIENT_FOLLOW_UP_2->label());
        $this->assertNotNull($alert->refresh()->resolved_at);
    }

    // Reviewer --------------------------------------------------------------------------------------------------------

    public function test_reviewer_approves_requests_changes_and_sends_a_ready_batch(): void
    {
        $camila = User::factory()->coordinator()->reviewer()->create();
        $workOrder = WorkOrder::factory()->create(['client_id' => Client::create(['name' => 'KUYEN'])->id]);
        $phase = Phase::factory()->create(['work_order_id' => $workOrder->id, 'name' => 'Location']);
        $first = $this->deliverable(DeliverableStatus::INTERNAL_REVIEW, ['phase_id' => $phase->id, 'task_name' => 'First'], $workOrder);
        $second = $this->deliverable(DeliverableStatus::INTERNAL_REVIEW, ['phase_id' => $phase->id, 'task_name' => 'Second'], $workOrder);
        $behind = $this->deliverable(DeliverableStatus::IN_DESIGN, ['phase_id' => $phase->id, 'task_name' => 'Still designing'], $workOrder);

        $component = Livewire::actingAs($camila)->test(ReviewerSection::class)
            ->assertSee('0 / 2 approved')->assertSee('Still designing');

        $component->call('sendBatch', $workOrder->id, $phase->id)->assertDispatched('toast', type: 'error');
        $this->assertSame(DeliverableStatus::INTERNAL_REVIEW, $first->refresh()->status);

        $component->call('approve', $first->id)->assertSee('1 / 2 approved');
        $component->call('startRequestChanges', $second->id)->set('changesNote', '')->call('requestChanges')->assertHasErrors('changesNote');
        $component->set('changesNote', 'Fix the logo')->call('requestChanges')->assertHasNoErrors();
        $this->assertSame(DeliverableStatus::IN_DESIGN, $second->refresh()->status);

        $component->call('sendBatch', $workOrder->id, $phase->id);
        $this->assertSame(DeliverableStatus::CLIENT_REVIEW, $first->refresh()->status);
        $this->assertSame(DeliverableStatus::IN_DESIGN, $behind->refresh()->status);
        $this->assertTrue(Approval::where('deliverable_id', $first->id)->where('source', ApprovalSource::REVIEWER->value)->exists());
    }

    public function test_reviewer_queue_is_forbidden_without_the_flag(): void
    {
        $designer = User::factory()->designer()->create();

        Livewire::actingAs($designer)->test(ReviewerSection::class)->assertForbidden();
        Livewire::actingAs($designer)->test(ReviewerSection::class, ['readOnly' => true])->assertForbidden();
    }

    // Manager ---------------------------------------------------------------------------------------------------------

    public function test_manager_sees_the_team_promises_at_risk_work_to_plan_and_decisions(): void
    {
        $admin = User::factory()->admin()->create();
        $designer = User::factory()->designer()->create(['name' => 'Euraliz', 'wip_limit' => 3]);
        $late = WorkOrder::factory()->create(['client_id' => Client::create(['name' => 'LATE CLIENT'])->id, 'promised_date' => '2026-11-20']);
        $piece = $this->deliverable(DeliverableStatus::IN_DESIGN, ['assignee_id' => $designer->id, 'task_name' => 'Late piece'], $late);
        $this->task($piece, ['scheduled_date' => '2026-11-25', 'status' => 'done', 'completed_at' => '2026-11-25 08:30:00', 'points' => 2]);
        $this->task($piece, ['scheduled_date' => '2026-11-25']);
        $this->deliverable(DeliverableStatus::READY, ['task_name' => 'Nobody piece']);
        $stuck = $this->deliverable(DeliverableStatus::IN_DESIGN, ['task_name' => 'Stuck piece']);
        Block::factory()->create(['deliverable_id' => $stuck->id]);
        $this->deliverable(DeliverableStatus::INTERNAL_REVIEW, ['task_name' => 'Review piece']);

        Livewire::actingAs($admin)->test(ManagerDashboard::class)
            ->assertSee('Euraliz')->assertSee('1/2')->assertSee('1/3')
            ->assertSee('Late Client')
            ->assertSee('Nobody piece')
            ->assertSee('Stuck piece')
            ->assertSee('Review piece');
    }

    public function test_admin_gets_the_shop_view_and_can_look_at_a_designers_day_read_only(): void
    {
        $admin = User::factory()->admin()->create();
        $designer = User::factory()->designer()->create(['name' => 'Euraliz']);
        $this->task($this->deliverable(DeliverableStatus::IN_DESIGN, ['assignee_id' => $designer->id]), ['title' => 'Her task', 'scheduled_date' => '2026-11-25']);

        Livewire::actingAs($admin)->test(TodayPage::class)
            ->assertSet('view', 'admin')->assertSee('Last 8 weeks')
            ->call('show', 'designer')
            ->assertSet('view', 'designer')->assertSet('personId', $designer->id)
            ->assertSee('Her task')->assertSee('Read-only');
    }

    public function test_coordinator_who_reviews_gets_both_tabs(): void
    {
        $camila = User::factory()->coordinator()->reviewer()->create();

        Livewire::actingAs($camila)->test(TodayPage::class)
            ->assertSet('view', 'manager')
            ->assertSet('own', ['manager', 'reviewer'])
            ->call('show', 'reviewer')->assertSet('view', 'reviewer')->assertSet('personId', $camila->id)
            ->assertDontSee('Read-only');
    }

    // Customer service and sales -------------------------------------------------------------------------------------

    public function test_customer_service_sees_blocks_to_resolve_and_hand_overs(): void
    {
        $service = User::factory()->customerService()->create();
        $blocked = $this->deliverable(DeliverableStatus::IN_DESIGN, ['task_name' => 'Waiting on files']);
        Block::factory()->create(['deliverable_id' => $blocked->id]);
        $this->deliverable(DeliverableStatus::PRODUCED, ['task_name' => 'Ready to hand over']);
        $this->deliverable(DeliverableStatus::INTAKE, ['task_name' => 'Brand new request']);

        Livewire::actingAs($service)->test(TodayPage::class)->assertSet('view', 'customer_service');

        Livewire::actingAs($service)->test(CustomerServiceDashboard::class, ['personId' => $service->id])
            ->assertSee('Acme Signs LLC')->assertSee(route('resolver'), false)
            ->assertSee('Ready to hand over')
            ->assertSee('Brand new request');
    }

    public function test_sales_sees_new_work_and_finished_work_to_invoice(): void
    {
        $sales = User::factory()->sales()->create();
        $fresh = WorkOrder::factory()->create(['client_id' => Client::create(['name' => 'NEW CLIENT'])->id]);
        $this->deliverable(DeliverableStatus::INTAKE, [], $fresh);
        $finished = WorkOrder::factory()->create(['client_id' => Client::create(['name' => 'FINISHED CLIENT'])->id, 'created_at' => '2026-10-01']);
        $this->deliverable(DeliverableStatus::DONE, ['closed_at' => '2026-11-20 10:00:00'], $finished);

        Livewire::actingAs($sales)->test(TodayPage::class)->assertSet('view', 'sales');

        Livewire::actingAs($sales)->test(SalesDashboard::class)
            ->assertSee('New Client')
            ->assertSee('Finished Client');

        Livewire::actingAs(User::factory()->designer()->create())->test(SalesDashboard::class)->assertForbidden();
    }

    // Role preview ----------------------------------------------------------------------------------------------------

    public function test_previewer_can_open_every_role_as_any_person_read_only(): void
    {
        $owner = $this->previewer();
        $cesar = User::factory()->designer()->create(['name' => 'Cesar']);
        $ana = User::factory()->designer()->create(['name' => 'Ana']);
        $this->task($this->deliverable(DeliverableStatus::IN_DESIGN, ['assignee_id' => $cesar->id]), ['title' => 'Cesar task', 'scheduled_date' => '2026-11-25']);
        $this->task($this->deliverable(DeliverableStatus::IN_DESIGN, ['assignee_id' => $ana->id]), ['title' => 'Ana task', 'scheduled_date' => '2026-11-25']);
        User::factory()->coordinator()->reviewer()->create(['name' => 'Camila']);
        User::factory()->customerService()->create(['name' => 'Lucia']);

        $page = Livewire::actingAs($owner)->test(TodayPage::class)
            ->assertSet('available', TodayPage::DASHBOARDS)
            ->assertSee('View as')
            ->assertDontSee('Read-only');

        $page->call('show', 'designer')
            ->assertSet('personId', $ana->id)
            ->assertSee('Ana task')->assertSee('Preview: this is what Ana sees. Read-only.')
            ->call('pickPerson', $cesar->id)
            ->assertSee('Cesar task')->assertDontSee('Ana task');

        foreach (['manager', 'reviewer', 'customer_service', 'sales'] as $view) {
            $page->call('show', $view)->assertSet('view', $view)->assertOk()->assertSee('Read-only');
        }

        Livewire::actingAs($owner)->withQueryParams(['view' => 'designer', 'person' => $cesar->id])->test(TodayPage::class)
            ->assertSet('view', 'designer')->assertSet('personId', $cesar->id)->assertSee('Cesar task');
        $this->get(route('today', ['view' => 'sales']))->assertOk()->assertSee('To invoice');
    }

    public function test_previewed_dashboards_refuse_every_change(): void
    {
        $owner = $this->previewer();
        $cesar = User::factory()->designer()->create();
        $task = $this->task($this->deliverable(DeliverableStatus::IN_DESIGN, ['assignee_id' => $cesar->id]), ['scheduled_date' => '2026-11-25']);
        $alert = Alert::factory()->create(['user_id' => $cesar->id, 'deliverable_id' => $task->order_id]);
        $camila = User::factory()->coordinator()->reviewer()->create();
        $review = $this->deliverable(DeliverableStatus::INTERNAL_REVIEW);

        Livewire::actingAs($owner)->test(DesignerDashboard::class, ['personId' => $cesar->id, 'readOnly' => true])
            ->assertSee('disabled', false)
            ->call('toggleTask', $task->id)->assertForbidden();
        Livewire::actingAs($owner)->test(DesignerDashboard::class, ['personId' => $cesar->id, 'readOnly' => true])
            ->call('resolveAlert', $alert->id)->assertForbidden();
        Livewire::actingAs($owner)->test(ReviewerSection::class, ['reviewerId' => $camila->id, 'readOnly' => true])
            ->assertDontSee('Approve')
            ->call('approve', $review->id)->assertForbidden();

        $this->assertFalse($task->refresh()->isDone());
        $this->assertNull($alert->refresh()->resolved_at);
        $this->assertSame(DeliverableStatus::INTERNAL_REVIEW, $review->refresh()->status);
    }

    public function test_people_outside_the_preview_list_only_get_their_own_dashboards(): void
    {
        $admin = User::factory()->admin()->create();
        $designer = User::factory()->designer()->create();

        Livewire::actingAs($admin)->test(TodayPage::class)
            ->assertSet('available', ['admin', 'designer'])
            ->assertDontSee('View as')
            ->call('show', 'sales')->assertSet('view', 'admin');

        Livewire::actingAs($designer)->withQueryParams(['view' => 'manager', 'person' => $admin->id])->test(TodayPage::class)
            ->assertSet('view', 'designer')->assertSet('personId', $designer->id)
            ->call('pickPerson', $admin->id)->assertSet('personId', $designer->id);

        Livewire::actingAs($designer)->test(ManagerDashboard::class, ['readOnly' => true])->assertForbidden();
        Livewire::actingAs($designer)->test(CustomerServiceDashboard::class, ['personId' => $designer->id, 'readOnly' => true])->assertForbidden();
    }

    // Every view ------------------------------------------------------------------------------------------------------

    public function test_every_dashboard_renders_in_both_locales(): void
    {
        $owner = $this->previewer();
        $designer = User::factory()->designer()->create();
        User::factory()->coordinator()->reviewer()->create();
        User::factory()->customerService()->create();
        $this->task($this->deliverable(DeliverableStatus::IN_DESIGN, ['assignee_id' => $designer->id]), ['scheduled_date' => '2026-11-25']);
        $this->deliverable(DeliverableStatus::INTERNAL_REVIEW);
        $this->deliverable(DeliverableStatus::PRODUCED);

        foreach (['en', 'es'] as $locale) {
            app()->setLocale($locale);

            foreach (TodayPage::DASHBOARDS as $view) {
                $this->actingAs($owner)->get(route('today', ['view' => $view]))->assertOk()->assertDontSee('enums.');
            }
        }
    }

    public function test_dashboards_do_not_run_queries_per_row(): void
    {
        $designer = User::factory()->designer()->create();
        $admin = User::factory()->admin()->create();
        $make = function (int $count) use ($designer): void {
            for ($i = 0; $i < $count; $i++) {
                $deliverable = $this->deliverable(DeliverableStatus::IN_DESIGN, ['assignee_id' => $designer->id]);
                Task::factory()->gate(TaskKind::GATE_SEND_PROOF, DeliverableStatus::INTERNAL_REVIEW)->create(['order_id' => $deliverable->id, 'scheduled_date' => '2026-11-25']);
                $this->deliverable(DeliverableStatus::CLIENT_REVIEW, ['assignee_id' => $designer->id]);
                $this->deliverable(DeliverableStatus::READY);
            }
        };
        $count = function (string $component, array $parameters, User $viewer): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            Livewire::actingAs($viewer)->test($component, $parameters);

            return count(DB::getQueryLog());
        };

        $make(2);
        $designerFew = $count(DesignerDashboard::class, ['personId' => $designer->id], $designer);
        $managerFew = $count(ManagerDashboard::class, ['withPulse' => true], $admin);
        $make(8);

        $this->assertLessThanOrEqual($designerFew + 2, $count(DesignerDashboard::class, ['personId' => $designer->id], $designer));
        $this->assertLessThanOrEqual($managerFew + 2, $count(ManagerDashboard::class, ['withPulse' => true], $admin));
    }
}
