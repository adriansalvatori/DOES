<?php

namespace Tests\Feature\Leads;

use App\Domain\Delivery\Models\WorkOrder;
use App\Domain\Leads\Enums\LeadStatus;
use App\Domain\Leads\Enums\LostReason;
use App\Domain\Leads\Models\Lead;
use App\Domain\Leads\Models\LeadFile;
use App\Domain\Leads\Models\LeadItem;
use App\Livewire\CreateWorkOrder\CreateWorkOrderModal;
use App\Livewire\Leads\LeadsPage;
use App\Livewire\Notifications\NotificationCenter;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Media;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LeadsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_and_customer_service_see_leads_and_designers_do_not(): void
    {
        $lead = Lead::factory()->create(['name' => 'Ana Torres']);
        $file = LeadFile::factory()->for($lead)->arrived()->create();

        $this->actingAs(User::factory()->sales()->create())->get('/leads')->assertOk()->assertSee('Ana Torres');
        $this->actingAs(User::factory()->customerService()->create())->get('/leads')->assertOk();
        $this->actingAs(User::factory()->designer()->create());
        $this->get('/leads')->assertForbidden();
        $this->get(route('leads.files.show', $file))->assertForbidden();
        $this->get('/')->assertDontSee('href="/leads"', false);
    }

    public function test_a_lead_moves_through_its_statuses_with_a_history(): void
    {
        $user = User::factory()->sales()->create();
        $lead = Lead::factory()->create();
        $page = Livewire::actingAs($user)->test(LeadsPage::class)->call('openLead', $lead->id);

        $page->call('setStatus', 'contacted');
        $this->assertSame(LeadStatus::CONTACTED, $lead->fresh()->status);
        $this->assertNotNull($lead->fresh()->contacted_at);

        $page->call('setStatus', 'won');
        $this->assertSame(LeadStatus::CONTACTED, $lead->fresh()->status, 'only a work order wins a lead');

        $page->call('setStatus', 'lost')->assertSet('choosingReason', true)->call('lose', 'price');
        $this->assertSame(LostReason::PRICE, $lead->fresh()->lost_reason);
        $this->assertNotNull($lead->fresh()->closed_at);

        $page->call('setStatus', 'quoted');
        $this->assertNull($lead->fresh()->lost_reason);
        $this->assertNull($lead->fresh()->closed_at);

        $page->call('assign', (string) $user->id)->set('note', 'Called twice')->call('addNote')->assertSee('Called twice');
        $this->assertSame($user->id, $lead->fresh()->assignee_id);
        $this->assertSame(5, $lead->events()->count());
    }

    public function test_it_suggests_the_company_we_already_know_and_links_it_only_when_asked(): void
    {
        $client = Client::create(['name' => 'TAQUERIA EL SOL']);
        $contact = Contact::create(['name' => 'Ana', 'phone' => '305-555-0142']);
        $client->contacts()->attach($contact->id, ['is_primary' => true]);
        $stranger = Client::create(['name' => 'OTHER']);
        $lead = Lead::factory()->create(['phone' => '+1 (305) 555 0142']);

        $page = Livewire::actingAs(User::factory()->sales()->create())->test(LeadsPage::class)->call('openLead', $lead->id)->assertSee('Taqueria el Sol');
        $this->assertNull($lead->fresh()->client_id);

        $page->call('link', $stranger->id, null);
        $this->assertNull($lead->fresh()->client_id);
        $page->call('link', $client->id, $contact->id);
        $this->assertSame([$client->id, $contact->id], [$lead->fresh()->client_id, $lead->fresh()->contact_id]);
    }

    public function test_a_lead_becomes_a_work_order_with_its_products_files_and_contact(): void
    {
        $user = User::factory()->sales()->create();
        $lead = Lead::factory()->create(['name' => 'Ana Torres', 'company' => 'Taqueria El Sol', 'phone' => '3055550142', 'email' => 'ana@example.com']);
        LeadItem::factory()->for($lead)->create();
        LeadItem::factory()->for($lead)->create(['name' => 'Window graphics', 'quantity' => null, 'position' => 1, 'answers' => [['key' => 'size', 'label' => 'Size?', 'value' => '24 x 36 in']]]);
        LeadFile::factory()->for($lead)->arrived()->create();
        LeadFile::factory()->for($lead)->create(['key' => '02.png']);

        Livewire::actingAs($user)->test(CreateWorkOrderModal::class)
            ->call('open', null, null, $lead->id)
            ->assertSet('companyQuery', 'Taqueria El Sol')
            ->assertSet('deliverables.0.quantity', 500)
            ->assertSet('deliverables.1.size', '24 x 36 in')
            ->call('save')->assertHasNoErrors()->assertSet('submitError', null);

        $order = WorkOrder::sole();
        $lead->refresh();
        $this->assertSame(LeadStatus::WON, $lead->status);
        $this->assertSame([$order->id, $order->client_id, $order->contact_id], [$lead->work_order_id, $lead->client_id, $lead->contact_id]);
        $this->assertStringContainsString('24 x 36 in', $order->notes);
        $this->assertSame(['(305) 555-0142', 'ana@example.com'], [$order->contact->phone, $order->contact->email]);
        $this->assertSame($order->deliverables()->orderBy('id')->first()->getKey(), Media::sole()->order_id);

        // A second time does nothing.
        Livewire::actingAs($user)->test(CreateWorkOrderModal::class)->call('open', null, null, $lead->id)->assertSet('leadId', null);
    }

    public function test_a_designer_cannot_read_a_lead_through_the_work_order_form(): void
    {
        $lead = Lead::factory()->create(['company' => 'Private Co']);

        Livewire::actingAs(User::factory()->designer()->create())->test(CreateWorkOrderModal::class)
            ->call('open', null, null, $lead->id)->assertSet('leadId', null)->assertSet('companyQuery', '');
    }

    public function test_the_alert_opens_the_lead(): void
    {
        $user = User::factory()->sales()->create();
        $user->notifyNow(new SystemNotification('new_lead', 'New lead', 'Ana', leadId: 7));

        Livewire::actingAs($user)->test(NotificationCenter::class)
            ->call('markAsRead', $user->notifications()->sole()->id)->assertRedirect(route('leads', ['lead' => 7]));
    }
}
