<?php

namespace Tests\Feature\Screens\Ops;

use App\Application\Delivery\Queries\OverviewQuery;
use App\Domain\Delivery\Enums\CloseReason;
use App\Domain\Delivery\Enums\DeliverableStatus;
use App\Domain\Delivery\Enums\FulfillmentMethod;
use App\Domain\Delivery\Models\Deliverable;
use App\Domain\Delivery\Models\WorkOrder;
use App\Enums\InstallationKind;
use App\Livewire\Overview\OverviewPage;
use App\Models\Client;
use App\Models\InstallationType;
use App\Models\User;
use Livewire\Livewire;
use Tests\Feature\Domain\DeliveryTestCase;

class OverviewPageTest extends DeliveryTestCase
{
    private function workOrderWithPieces(string $number = 'WO 500', int $pieces = 2): WorkOrder
    {
        $client = Client::firstOrCreate(['name' => 'KUYEN MARIETTA']);
        $workOrder = WorkOrder::factory()->create(['number' => $number, 'client_id' => $client->id, 'promised_date' => '2026-10-10', 'estimate_invoice_number' => 'EST-1']);
        foreach (range(1, $pieces) as $index) {
            $this->deliverable(DeliverableStatus::IN_DESIGN, ['task_name' => "Piece {$index}", 'size' => '4x8', 'material' => 'Acrylic', 'quantity' => $index], $workOrder);
        }

        return $workOrder;
    }

    private function installationTypes(): void
    {
        foreach ([
            ['INSTALACION', InstallationKind::FULFILLMENT, FulfillmentMethod::INSTALLATION],
            ['CLIENTE', InstallationKind::FULFILLMENT, FulfillmentMethod::PICKUP],
            ['PICASSO', InstallationKind::PRODUCER, null],
            ['FALTA ALGO', InstallationKind::HEADS_UP, null],
        ] as $index => [$name, $kind, $method]) {
            InstallationType::query()->updateOrCreate(['name' => $name], ['kind' => $kind, 'fulfillment_method' => $method, 'color' => '#073763', 'style_type' => 'solid', 'bg_color' => '#073763', 'text_color' => '#ffffff', 'border_color' => '#073763', 'sort_order' => $index, 'is_active' => true]);
        }
    }

    public function test_only_admin_and_coordinator_may_open_it(): void
    {
        foreach ([User::factory()->designer()->create(), User::factory()->sales()->create(), $this->customerService()] as $user) {
            $this->actingAs($user)->get(route('overview'))->assertForbidden();
        }
        foreach ([User::factory()->admin()->create(), $this->manager()] as $user) {
            $this->actingAs($user)->get(route('overview'))->assertOk();
        }
    }

    public function test_lines_are_plain_rows_shaded_by_stage_and_the_accordion_loads_when_opened(): void
    {
        $designing = $this->workOrderWithPieces('WO 500', 3);
        $inProduction = WorkOrder::factory()->create(['number' => 'WO 501']);
        $this->deliverable(DeliverableStatus::IN_PRODUCTION, [], $inProduction);
        $finished = WorkOrder::factory()->create(['number' => 'WO 502']);
        $this->deliverable(DeliverableStatus::DONE, ['close_reason' => CloseReason::COMPLETED], $finished);
        $dropped = WorkOrder::factory()->create(['number' => 'WO 503']);
        $this->deliverable(DeliverableStatus::DONE, ['close_reason' => CloseReason::CANCELLED_BY_CLIENT], $dropped);

        $page = Livewire::actingAs($this->manager())->test(OverviewPage::class)
            ->assertSee('WO 500')->assertSee('Kuyen Marietta')
            ->assertDontSee('Piece 3')
            ->assertSeeHtml('data-wo="'.$inProduction->id.'"');
        $html = $page->html();

        $this->assertSame(4, substr_count($html, 'class="is-line'));
        $this->assertStringNotContainsString('wire:name="overview.page', $html, 'No component per line.');
        $this->assertMatchesRegularExpression('/is-line is-production" data-wo="'.$inProduction->id.'"/', $html);
        $this->assertMatchesRegularExpression('/is-line is-done" data-wo="'.$finished->id.'"/', $html);
        $this->assertMatchesRegularExpression('/is-line is-not-done" data-wo="'.$dropped->id.'"/', $html);

        $page->call('deliverables', [$designing->id]);
        $detail = $page->effects['returns'][0][$designing->id];
        $this->assertStringContainsString('Piece 3', $detail);
        $this->assertStringContainsString('Acrylic', $detail);
    }

    public function test_tabs_and_filters_narrow_the_list(): void
    {
        $this->workOrderWithPieces('WO 500');
        $done = WorkOrder::factory()->create(['number' => 'WO 600']);
        $this->deliverable(DeliverableStatus::DONE, ['task_name' => 'Finished'], $done);
        $backlog = WorkOrder::factory()->create(['number' => 'WO 700']);
        $this->deliverable(DeliverableStatus::INTAKE, ['in_backlog' => true], $backlog);

        $page = Livewire::actingAs($this->manager())->test(OverviewPage::class);
        $numbers = fn () => collect($page->instance()->rows()->items())->map(fn ($row) => $row->workOrder->number)->sort()->values()->all();

        $this->assertSame(['WO 500', 'WO 600'], $numbers());
        $page->call('setTab', 'done');
        $this->assertSame(['WO 600'], $numbers());
        $page->call('setTab', 'backlog');
        $this->assertSame(['WO 700'], $numbers());
        $page->call('setTab', 'all')->set('workOrderNumber', '500');
        $this->assertSame(['WO 500'], $numbers());
    }

    public function test_changing_a_filter_re_renders_the_lines_on_screen(): void
    {
        $this->workOrderWithPieces('WO 500', 1);
        $other = WorkOrder::factory()->create(['number' => 'WO 501', 'description' => 'FUERZA LATINA SIGN']);
        $this->deliverable(DeliverableStatus::IN_DESIGN, [], $other);

        $page = Livewire::actingAs($this->manager())->test(OverviewPage::class)
            ->assertSeeHtml('value="WO 500"')->assertSeeHtml('value="WO 501"');

        $page->set('search', 'fuerza latina')->assertSeeHtml('value="WO 501"')->assertDontSeeHtml('value="WO 500"');
        $page->call('clearFilter', 'search')->call('setTab', 'done')->assertDontSeeHtml('value="WO 501"');
    }

    public function test_a_set_due_date_is_always_red_and_an_empty_one_is_not(): void
    {
        $promised = $this->workOrderWithPieces('WO 500', 1);
        $promised->forceFill(['promised_date' => now()->addMonth()->toDateString()])->save();
        $open = WorkOrder::factory()->create(['number' => 'WO 501', 'promised_date' => null]);
        $this->deliverable(DeliverableStatus::IN_DESIGN, [], $open);

        $html = Livewire::actingAs($this->manager())->test(OverviewPage::class)->html();

        $this->assertMatchesRegularExpression('/data-wo="'.$promised->id.'".*?<td class="ov-c-due relative has-due"/s', $html);
        $this->assertMatchesRegularExpression('/data-wo="'.$open->id.'".*?<td class="ov-c-due relative" data-col="due"/s', $html);
    }

    public function test_scrolling_renders_the_next_hundred_lines_only(): void
    {
        foreach (range(1, 102) as $index) {
            $this->deliverable(DeliverableStatus::READY, [], WorkOrder::factory()->create(['number' => 'WO '.(1000 + $index)]));
        }

        $page = Livewire::actingAs($this->manager())->test(OverviewPage::class);
        $this->assertCount(100, $page->instance()->rows()->items());
        $this->assertSame(102, $page->instance()->rows()->total());

        $page->call('loadMore')->assertSet('page', 2);
        $this->assertSame(['WO 1002', 'WO 1001'], collect(app(OverviewQuery::class)->run($page->instance()->filters(), 100, page: 2)->items())->map(fn ($row) => $row->workOrder->number)->all(), 'The appended chunk holds only the rest.');
        $page->call('$refresh');
        $this->assertCount(102, $page->instance()->rows()->items(), 'A full render shows everything loaded so far.');

        $page->call('loadMore')->assertSet('page', 2);
        $page->set('search', 'WO 10')->assertSet('page', 1);
    }

    public function test_urgent_and_due_date_toggles_combine_with_tabs_and_old_links_still_work(): void
    {
        $urgent = $this->workOrderWithPieces('WO 500', 1);
        $urgent->deliverables()->first()->forceFill(['flag_codes' => ['urgent']])->save();
        $this->workOrderWithPieces('WO 501', 1);
        $numbers = fn ($page): array => collect($page->instance()->rows()->items())->map(fn ($row) => $row->workOrder->number)->sort()->values()->all();

        $page = Livewire::actingAs($this->manager())->test(OverviewPage::class)->call('setTab', 'active')->set('urgent', true);
        $this->assertSame(['WO 500'], $numbers($page));
        $page->assertSee(__('Urgent'))->call('clearFilter', 'urgent');
        $this->assertSame(['WO 500', 'WO 501'], $numbers($page));

        Livewire::withQueryParams(['tab' => 'urgent'])->actingAs($this->manager())->test(OverviewPage::class)
            ->assertSet('tab', 'all')->assertSet('urgent', true);
    }

    public function test_a_work_order_cell_saves_through_the_action_logs_old_and_new_and_returns_the_fresh_line(): void
    {
        $workOrder = $this->workOrderWithPieces('WO 500', 2);

        $page = Livewire::actingAs($this->manager())->test(OverviewPage::class)
            ->call('saveField', $workOrder->id, 'number', '501');
        $result = $page->effects['returns'][0];
        $this->assertTrue($result['ok']);
        $this->assertSame('WO 501', $result['value']);
        $this->assertStringContainsString('value="WO 501"', $result['row']);

        $page->call('saveField', $workOrder->id, 'estimate_invoice_number', 'INV-77')
            ->call('saveField', $workOrder->id, 'promised_date', '2026-12-01');

        $workOrder->refresh();
        $this->assertSame(['WO 501', 'INV-77', '2026-12-01'], [$workOrder->number, $workOrder->estimate_invoice_number, $workOrder->promised_date->toDateString()]);
        $piece = Deliverable::query()->where('work_order_id', $workOrder->id)->first();
        $event = $piece->events()->where('event_type', 'work_order_updated')->oldest('id')->first();
        $this->assertSame(['old' => 'WO 500', 'new' => 'WO 501'], $event->metadata['changes']['number']);
        $this->assertSame('WO 501', $this->legacyRow($piece)->wo_number);
    }

    public function test_a_duplicate_wo_number_is_refused_and_nothing_changes(): void
    {
        $first = $this->workOrderWithPieces('WO 500');
        $this->workOrderWithPieces('WO 501');

        Livewire::actingAs($this->manager())->test(OverviewPage::class)
            ->call('saveField', $first->id, 'number', 'WO 501')
            ->assertReturned(fn (array $result): bool => $result['ok'] === false && filled($result['message']));

        $this->assertSame('WO 500', $first->fresh()->number);
    }

    public function test_line_fields_apply_to_every_deliverable_or_to_one_from_the_accordion(): void
    {
        $workOrder = $this->workOrderWithPieces('WO 500', 2);
        [$first, $second] = Deliverable::query()->where('work_order_id', $workOrder->id)->orderBy('id')->get()->all();
        $page = Livewire::actingAs($this->manager())->test(OverviewPage::class);

        foreach (['production_note' => 'Rush job', 'delivery_note' => 'Dock B', 'email_date' => '2026-11-10', 'production_processed_at' => '2026-11-12', 'overview_checked' => '1'] as $field => $value) {
            $page->call('saveField', $workOrder->id, $field, $value);
        }
        foreach ([$first, $second] as $piece) {
            $row = $this->legacyRow($piece);
            $this->assertSame(['Rush job', 'Dock B', '2026-11-10', '2026-11-12', 1], [$row->production_note, $row->delivery_note, substr($row->email_date, 0, 10), substr($row->production_processed_at, 0, 10), (int) $row->overview_checked]);
        }

        $page->call('saveField', $workOrder->id, 'production_note', 'Only the first', $first->id);
        $result = $page->effects['returns'][0];
        $this->assertTrue($result['ok']);
        $this->assertStringContainsString('Only the first', $result['detail']);
        $this->assertStringContainsString('ui-varies', $result['row'], 'The line marks that its deliverables now differ.');
        $this->assertSame('Rush job', $this->legacyRow($second)->production_note);

        $other = $this->workOrderWithPieces('WO 600', 1)->deliverables()->first();
        $page->call('saveField', $workOrder->id, 'production_note', 'Nope', $other->id)->assertReturned(fn (array $result): bool => $result['ok'] === false);
        $this->assertNull($this->legacyRow($other)->production_note);
    }

    public function test_the_estimate_review_saves_and_unknown_reviewers_are_refused(): void
    {
        $workOrder = $this->workOrderWithPieces('WO 500', 2);
        $page = Livewire::actingAs($this->manager())->test(OverviewPage::class);

        $page->call('saveField', $workOrder->id, 'review_status', 'camila');
        $this->assertSame('CAMILA', $page->effects['returns'][0]['value']);
        $this->assertStringContainsString('INV', $page->effects['returns'][0]['row']);
        foreach ($workOrder->deliverables()->get() as $piece) {
            $this->assertSame('CAMILA', $this->legacyRow($piece)->review_status);
        }

        $page->call('saveField', $workOrder->id, 'review_status', 'Bob')->assertReturned(fn (array $result): bool => $result['ok'] === false);
    }

    public function test_the_designer_changes_for_the_whole_line_or_one_deliverable(): void
    {
        $workOrder = $this->workOrderWithPieces('WO 500', 2);
        $closed = $this->deliverable(DeliverableStatus::DONE, ['task_name' => 'Delivered piece'], $workOrder);
        $ana = $this->designer('Ana');
        $bea = $this->designer('Bea');
        [$first, $second] = Deliverable::query()->where('work_order_id', $workOrder->id)->whereKeyNot($closed->id)->orderBy('id')->get()->all();
        $page = Livewire::actingAs($this->manager())->test(OverviewPage::class);

        $page->call('assignDesigner', $workOrder->id, $ana->id);
        $this->assertTrue($page->effects['returns'][0]['ok']);
        $this->assertSame([$ana->id, $ana->id], [$first->fresh()->assignee_id, $second->fresh()->assignee_id]);
        $this->assertNull($closed->fresh()->assignee_id, 'Closed work keeps its designer.');

        $page->call('assignDesigner', $workOrder->id, $bea->id, $second->id);
        $this->assertSame([$ana->id, $bea->id], [$first->fresh()->assignee_id, $second->fresh()->assignee_id]);
        $this->assertStringContainsString('Bea', $page->effects['returns'][0]['detail']);

        $page->call('assignDesigner', $workOrder->id, null, $first->id);
        $this->assertNull($first->fresh()->assignee_id);
    }

    public function test_installation_tags_show_their_colors_and_the_how_it_gets_there_tag_is_the_fulfillment_method(): void
    {
        $this->installationTypes();
        $workOrder = $this->workOrderWithPieces('WO 500', 1);
        $page = Livewire::actingAs($this->manager())->test(OverviewPage::class);

        $page->call('saveField', $workOrder->id, 'installation_types', ['PICASSO', 'INSTALACION']);
        $this->assertSame(FulfillmentMethod::INSTALLATION, $workOrder->fresh()->fulfillment_method);
        $this->assertStringContainsString('background-color: #073763', $page->effects['returns'][0]['row']);

        $page->call('saveField', $workOrder->id, 'installation_types', ['PICASSO', 'INSTALACION', 'CLIENTE']);
        $this->assertSame(['PICASSO', 'CLIENTE'], $workOrder->fresh()->installation_types, 'One "how it gets there" tag: the newest wins.');
        $this->assertSame(FulfillmentMethod::PICKUP, $workOrder->fresh()->fulfillment_method);

        $page->call('saveField', $workOrder->id, 'installation_types', ['PICASSO', 'FALTA ALGO']);
        $this->assertNull($workOrder->fresh()->fulfillment_method, 'Removing it clears the method.');
    }

    public function test_only_lines_someone_else_changed_come_back_when_the_page_checks(): void
    {
        $changed = $this->workOrderWithPieces('WO 500', 1);
        $untouched = $this->workOrderWithPieces('WO 501', 1);
        $page = Livewire::actingAs($this->manager())->test(OverviewPage::class);

        $this->travel(5)->seconds();
        $changed->deliverables()->first()->forceFill(['production_note' => 'Edited elsewhere'])->save();

        $page->call('checkForChanges');
        $result = $page->effects['returns'][0];
        $this->assertSame([$changed->id], array_keys($result['rows']));
        $this->assertStringContainsString('Edited elsewhere', $result['rows'][$changed->id]);
        $this->assertSame(2, $result['total']);

        $page->call('checkForChanges');
        $this->assertSame([], $page->effects['returns'][0]['rows'], 'Each change comes back once.');
        $this->assertArrayNotHasKey($untouched->id, $result['rows']);
    }

    public function test_designers_are_refused_even_when_calling_the_methods_directly(): void
    {
        $workOrder = $this->workOrderWithPieces('WO 500');
        $lead = User::factory()->designer()->create(['is_lead' => true]);

        Livewire::actingAs($lead)->test(OverviewPage::class)->assertForbidden();

        $this->assertSame('WO 500', $workOrder->fresh()->number);
    }

    public function test_renders_in_both_locales_without_missing_keys_and_keeps_queries_flat(): void
    {
        $manager = $this->manager();
        $this->workOrderWithPieces('WO 500', 2);

        foreach (['en', 'es'] as $locale) {
            app()->setLocale($locale);
            Livewire::actingAs($manager)->test(OverviewPage::class)->assertSee(__('Order name'))->assertSee(__('Columns'))->assertDontSee('enums.');
        }

        $count = function () use ($manager): int {
            \DB::flushQueryLog();
            \DB::enableQueryLog();
            Livewire::actingAs($manager)->test(OverviewPage::class);
            $total = count(\DB::getQueryLog());
            \DB::disableQueryLog();

            return $total;
        };
        $count();
        $small = $count();
        foreach (range(1, 6) as $index) {
            $this->workOrderWithPieces('WO '.(800 + $index), 3);
        }

        $this->assertSame($small, $count());
    }
}
