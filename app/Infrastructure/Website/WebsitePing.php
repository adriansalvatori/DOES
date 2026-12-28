<?php

namespace App\Infrastructure\Website;

use App\Services\DemoEnvironmentService;
use Illuminate\Support\Facades\Http;

/**
 * Tells the website its products changed, after the response and once per request. The website then reads the
 * catalogue again. If this doesn't arrive, the website's hourly check picks the change up.
 */
class WebsitePing
{
    public const PATH = '/api/webhooks/does';

    public function catalogueChanged(): void
    {
        if (config('website.url') === '' || config('website.secret') === '' || app(DemoEnvironmentService::class)->isDemo()) {
            return;
        }

        defer(fn () => rescue(fn () => $this->send(), report: false), 'website-catalogue-changed');
    }

    private function send(): void
    {
        $body = (string) json_encode(['event' => 'catalogue.changed']);
        $url = config('website.url').self::PATH;
        $target = (string) parse_url($url, PHP_URL_PATH);

        Http::withHeaders([RequestSignature::HEADER => RequestSignature::sign('POST', $target, $body, (string) config('website.secret'))])
            ->timeout(10)
            ->withBody($body, 'application/json')
            ->post($url);
    }
}
