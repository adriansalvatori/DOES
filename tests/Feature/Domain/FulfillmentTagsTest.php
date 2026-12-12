<?php

namespace Tests\Feature\Domain;

use App\Application\Delivery\Actions\UpdateWorkOrderDetails;
use App\Domain\Delivery\Enums\DeliverableStatus;
use App\Domain\Delivery\Enums\FulfillmentMethod;
use App\Domain\Delivery\Models\WorkOrder;
use App\Domain\Delivery\Support\FulfillmentTags;
use Illuminate\Support\Facades\DB;

class FulfillmentTagsTest extends DeliveryTestCase
{
    public function test_one_how_it_gets_there_tag_per_work_order_and_it_names_the_method(): void
    {
        $tags = app(FulfillmentTags::class);

        $this->assertSame(['PICASSO', 'CLIENTE'], $tags->keepOne(['PICASSO', 'INSTALACION', 'CLIENTE'], ['PICASSO', 'INSTALACION']));
        $this->assertSame(['PICASSO', 'INSTALACION'], $tags->keepOne(['PICASSO', 'INSTALACION'], []));
        $this->assertSame(FulfillmentMethod::INSTALLATION, $tags->methodFor(['picasso', 'instalacion']));
        $this->assertNull($tags->methodFor(['PICASSO', 'FALTA ALGO']));
        $this->assertSame(['ENVIAR CURRIER', 'PICASSO'], $tags->withMethod(['INSTALACION', 'PICASSO'], FulfillmentMethod::SHIPPING));
        $this->assertSame(['PICASSO'], $tags->withMethod(['INSTALACION', 'PICASSO'], FulfillmentMethod::DELIVERY), 'No type stands for delivery, so the tag just goes.');
        $this->assertNull($tags->withMethod(['INSTALACION'], null));
    }

    public function test_changing_the_fulfillment_method_on_the_work_order_swaps_its_tag_and_logs_both(): void
    {
        $workOrder = WorkOrder::factory()->create(['installation_types' => ['INSTALACION', 'PICASSO'], 'fulfillment_method' => FulfillmentMethod::INSTALLATION]);
        $piece = $this->deliverable(DeliverableStatus::IN_DESIGN, [], $workOrder);

        $diff = app(UpdateWorkOrderDetails::class)($workOrder, ['fulfillment_method' => 'shipping'], $this->manager());

        $this->assertSame(['ENVIAR CURRIER', 'PICASSO'], $workOrder->fresh()->installation_types);
        $this->assertSame(['old' => ['INSTALACION', 'PICASSO'], 'new' => ['ENVIAR CURRIER', 'PICASSO']], $diff['installation_types']);
        $this->assertSame(1, $this->eventCount($piece, 'work_order_updated'));
    }

    public function test_the_promised_date_reset_keeps_only_delivery_dates(): void
    {
        $promised = WorkOrder::factory()->create(['promised_date' => '2026-12-31']);
        $older = $this->deliverable(DeliverableStatus::IN_DESIGN, [], $promised);
        $newer = $this->deliverable(DeliverableStatus::IN_DESIGN, [], $promised);
        DB::table('orders')->where('id', $older->id)->update(['delivery_due_date' => '2026-11-01', 'updated_at' => '2026-11-01 10:00:00']);
        DB::table('orders')->where('id', $newer->id)->update(['delivery_due_date' => '2026-11-20', 'updated_at' => '2026-11-05 10:00:00']);
        $fromTrello = WorkOrder::factory()->create(['promised_date' => '2026-12-15']);
        $this->deliverable(DeliverableStatus::IN_DESIGN, [], $fromTrello);

        (require database_path('migrations/2026_12_12_171943_reset_work_order_promised_dates_to_delivery_dates.php'))->up();

        $this->assertSame('2026-11-20', $promised->fresh()->promised_date->toDateString(), 'The most recently updated card with a delivery date.');
        $this->assertNull($fromTrello->fresh()->promised_date);
    }
}
