<?php

namespace Tests\Feature\Media;

use App\Models\Media;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MediaPreviewKindTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: ?string, 2: string}>
     */
    public static function files(): array
    {
        return [
            'jpeg' => ['proof.jpg', 'image/jpeg', 'image'],
            'svg' => ['logo.svg', 'image/svg+xml', 'image'],
            'heic has no inline view' => ['IMG_0001.HEIC', 'image/heic', 'other'],
            'pdf' => ['quote.pdf', 'application/pdf', 'pdf'],
            'mp4' => ['install.mp4', 'video/mp4', 'video'],
            'illustrator' => ['logo.ai', 'application/postscript', 'other'],
            'image without a mime type' => ['photo.PNG', null, 'image'],
            'pdf without a mime type' => ['quote.pdf', null, 'pdf'],
            'unknown without a mime type' => ['notes', null, 'other'],
        ];
    }

    #[DataProvider('files')]
    public function test_preview_kind_follows_the_mime_type_then_the_extension(string $name, ?string $mime, string $kind): void
    {
        $media = new Media(['kind' => Media::KIND_FILE, 'name' => $name, 'mime_type' => $mime]);

        $this->assertSame($kind, $media->previewKind());
    }

    public function test_a_link_is_a_link_whatever_its_name(): void
    {
        $media = new Media(['kind' => Media::KIND_LINK, 'name' => 'mockup.png', 'external_url' => 'https://canva.com/x']);

        $this->assertSame('link', $media->previewKind());
    }
}
