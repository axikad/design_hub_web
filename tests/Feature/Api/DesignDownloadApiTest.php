<?php

namespace Tests\Feature\Api;

use App\Models\Design;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use ZipArchive;

class DesignDownloadApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_multiple_stitch_files_are_downloaded_as_one_zip_archive(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);

        Storage::disk('local')->put('stitch/first.dst', 'first-file');
        Storage::disk('local')->put('stitch/second.emb', 'second-file');

        $design = $this->design($owner, [
            ['name' => 'sample.dst', 'path' => 'stitch/first.dst'],
            ['name' => 'sample.dst', 'path' => 'stitch/second.emb'],
        ]);

        $signedDownload = $this->postJson('/api/v1/designs/'.$design->public_id.'/download')
            ->assertOk()
            ->assertJsonPath('data.fileCount', 2)
            ->assertJsonPath('data.fileName', 'multi-file-design-files.zip');

        $response = $this->get($signedDownload->json('data.url'))
            ->assertOk()
            ->assertDownload('multi-file-design-files.zip');

        $archive = new ZipArchive;
        $this->assertTrue($archive->open($response->baseResponse->getFile()->getPathname()));
        $this->assertSame('first-file', $archive->getFromName('sample.dst'));
        $this->assertSame('second-file', $archive->getFromName('sample (2).dst'));
        $archive->close();
    }

    public function test_single_stitch_file_remains_a_direct_download(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);
        Storage::disk('local')->put('stitch/only.emb', 'only-file');

        $design = $this->design($owner, [
            ['name' => 'only.emb', 'path' => 'stitch/only.emb'],
        ]);

        $signedDownload = $this->postJson('/api/v1/designs/'.$design->public_id.'/download')
            ->assertOk()
            ->assertJsonPath('data.fileCount', 1)
            ->assertJsonPath('data.fileName', 'only.emb');

        $this->get($signedDownload->json('data.url'))
            ->assertOk()
            ->assertDownload('only.emb');
    }

    public function test_explicit_file_index_still_downloads_only_that_file(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);
        Storage::disk('local')->put('stitch/first.dst', 'first-file');
        Storage::disk('local')->put('stitch/second.emb', 'second-file');

        $design = $this->design($owner, [
            ['name' => 'first.dst', 'path' => 'stitch/first.dst'],
            ['name' => 'second.emb', 'path' => 'stitch/second.emb'],
        ]);

        $signedDownload = $this->postJson('/api/v1/designs/'.$design->public_id.'/download?file=1')
            ->assertOk()
            ->assertJsonPath('data.fileName', 'second.emb');

        $this->get($signedDownload->json('data.url'))
            ->assertOk()
            ->assertDownload('second.emb');
    }

    public function test_image_format_stitch_file_can_be_downloaded_from_public_storage(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);
        Storage::disk('public')->put('previews/design-file.png', 'public-image-file');

        $design = $this->design($owner, [
            ['name' => 'design-file.png', 'path' => 'previews/design-file.png'],
        ]);

        $signedDownload = $this->postJson('/api/v1/designs/'.$design->public_id.'/download')
            ->assertOk()
            ->assertJsonPath('data.fileCount', 1)
            ->assertJsonPath('data.fileName', 'design-file.png');

        $this->get($signedDownload->json('data.url'))
            ->assertOk()
            ->assertDownload('design-file.png');
    }

    public function test_missing_stitch_files_return_a_clear_not_found_response(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);

        $design = $this->design($owner, [
            ['name' => 'missing.dst', 'path' => 'stitch/missing.dst'],
        ]);

        $this->postJson('/api/v1/designs/'.$design->public_id.'/download')
            ->assertNotFound()
            ->assertJsonPath('code', 'stitch_file_not_found')
            ->assertJsonPath('message', 'Stitch file is unavailable.');
    }

    private function design(User $owner, array $files): Design
    {
        return Design::query()->create([
            'user_id' => $owner->id,
            'title' => 'Multi File Design',
            'price_paise' => 10000,
            'size' => '',
            'color' => '',
            'files' => $files,
            'stitch_path' => $files[0]['path'] ?? null,
            'file_name' => $files[0]['name'] ?? null,
        ]);
    }
}
