<?php

namespace Tests\Feature\Website;

use App\Domain\Leads\Models\Lead;
use App\Infrastructure\Website\RequestSignature;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Media\FakesGoogleDrive;
use Tests\TestCase;

class WebsiteLeadApiTest extends TestCase
{
    use FakesGoogleDrive, RefreshDatabase;

    private const ID = '0c0f0d52-7d51-4b8c-9a55-1f3a2b6c7d10';

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['website.secret' => 'shared']);
    }

    public function test_a_lead_is_stored_with_its_products_and_files_and_alerts_sales(): void
    {
        $sales = User::factory()->sales()->create();
        $designer = User::factory()->designer()->create();
        $product = Product::factory()->create(['name' => 'Business cards']);

        $this->send('/api/website/leads', json_encode($this->lead()))->assertCreated()->assertJsonPath('url', route('leads', ['lead' => 1]));

        $lead = Lead::sole();
        $this->assertSame('(305) 555-0142', $lead->phone);
        $this->assertSame('ana@example.com', $lead->email);
        $this->assertSame($product->id, $lead->items[0]->product_id);
        $this->assertSame(500, $lead->items[0]->quantity);
        $this->assertNull($lead->items[1]->product_id);
        $this->assertFalse($lead->files[0]->hasArrived());
        $this->assertSame(0, Client::count() + Contact::count());
        $this->assertSame($lead->id, $sales->notifications()->sole()->data['lead_id']);
        $this->assertSame(0, $designer->notifications()->count());
    }

    public function test_sending_the_same_lead_again_changes_nothing(): void
    {
        $sales = User::factory()->sales()->create();
        $body = (string) json_encode($this->lead());

        $this->send('/api/website/leads', $body)->assertCreated();
        $this->send('/api/website/leads', $body)->assertOk();
        Lead::sole()->delete();
        $this->send('/api/website/leads', $body)->assertOk();

        $this->assertSame(1, Lead::withTrashed()->count());
        $this->assertSame(1, $sales->notifications()->count());
    }

    public function test_only_the_website_gets_in(): void
    {
        $body = (string) json_encode($this->lead());
        $good = RequestSignature::sign('POST', '/api/website/leads', $body, 'shared');

        $this->send('/api/website/leads', $body, '')->assertUnauthorized();
        $this->send('/api/website/leads', $body, RequestSignature::sign('POST', '/api/website/leads', $body, 'other'))->assertUnauthorized();
        $this->send('/api/website/leads', $body.' ', $good)->assertUnauthorized();
        $this->send('/api/website/leads?x=1', $body, $good)->assertUnauthorized();
        $this->send('/api/website/leads', $body, RequestSignature::sign('POST', '/api/website/leads', $body, 'shared', time() - 600))->assertUnauthorized();

        config(['website.secret' => '']);
        $this->send('/api/website/leads', $body, RequestSignature::sign('POST', '/api/website/leads', $body, ''))->assertServiceUnavailable();
        $this->assertSame(0, Lead::count());
    }

    public function test_a_lead_needs_a_way_to_answer_it(): void
    {
        $this->send('/api/website/leads', json_encode(['phone' => null, 'email' => null] + $this->lead()))->assertUnprocessable();
    }

    public function test_a_file_goes_to_its_leads_folder_in_drive_once(): void
    {
        $this->configureGoogleDrive();
        $this->fakeGoogleDrive();
        $this->send('/api/website/leads', json_encode($this->lead()))->assertCreated();
        $path = '/api/website/leads/'.self::ID.'/files/01-png';

        $this->send($path, (string) base64_decode(self::PNG))->assertCreated();
        $this->send($path, (string) base64_decode(self::PNG))->assertOk();

        $file = Lead::sole()->files[0];
        $this->assertTrue($file->hasArrived());
        $this->assertSame('image/png', $file->mime_type);
        $this->assertCount(1, $this->drive['files']);
        $this->assertSame(Lead::sole()->drive_folder_id, $this->drive['files'][$file->drive_file_id]['parent']);
        $this->assertNotNull($this->driveFolderPath('Website leads'));
    }

    public function test_a_file_waits_while_drive_is_not_connected_and_other_types_are_refused(): void
    {
        $this->send('/api/website/leads', json_encode($this->lead()))->assertCreated();
        $path = '/api/website/leads/'.self::ID.'/files/01-png';
        $this->send($path, (string) base64_decode(self::PNG))->assertServiceUnavailable();

        $this->configureGoogleDrive();
        $this->fakeGoogleDrive();
        $this->send($path, '<?php echo 1;')->assertUnprocessable();
        $this->send('/api/website/leads/'.self::ID.'/files/09-png', (string) base64_decode(self::PNG))->assertNotFound();
        $this->assertFalse(Lead::sole()->files[0]->hasArrived());
    }

    private function send(string $target, string $body, ?string $signature = null): TestResponse
    {
        return $this->call('POST', $target, server: $this->transformHeadersToServerVars([
            RequestSignature::HEADER => $signature ?? RequestSignature::sign('POST', $target, $body, 'shared'),
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ]), content: $body);
    }

    /**
     * @return array<string, mixed>
     */
    private function lead(): array
    {
        return [
            'id' => self::ID,
            'phone' => '305 555 0142',
            'email' => 'Ana@Example.com',
            'language' => 'es',
            'form' => 'quote',
            'submitted_at' => '2026-12-28T10:00:00+00:00',
            'items' => [
                ['slug' => 'business-cards', 'name' => 'Business cards', 'said' => '500 tarjetas', 'answers' => [['key' => 'quantity', 'label' => 'How many do you need?', 'value' => '500']]],
                ['slug' => 'other', 'name' => 'Something else', 'answers' => []],
            ],
            'files' => [['key' => '01.png', 'name' => 'logo.png', 'label' => 'Logo']],
        ];
    }
}
