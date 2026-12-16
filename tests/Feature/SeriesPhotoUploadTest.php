<?php

namespace Tests\Feature;

use App\Actions\SeriesPhoto\RebuildSeriesTagsAction;
use App\Jobs\ProcessSeries;
use App\Models\Series;
use App\Models\Tag;
use App\Models\User;
use App\Services\ExifMetadataExtractor;
use App\Services\PhotoAutoTagger;
use App\Services\VisionTaggerClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SeriesPhotoUploadTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    public function test_upload_photos_creates_records_and_stores_files(): void
    {
        Queue::fake();
        config()->set('filesystems.default', 'local');
        Storage::fake('local');

        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Coast trip',
            'description' => 'Beach day',
        ]);

        $files = [
            $this->fakeImage('first.jpg'),
            $this->fakeImage('second.png'),
        ];

        $response = $this->post("/api/v1/series/{$series->id}/photos", [
            'photos' => $files,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('tags_sync', 'queued');
        $response->assertJsonCount(2, 'photos_created');
        $response->assertJsonCount(0, 'photos_failed');

        $this->assertDatabaseHas('photos', [
            'series_id' => $series->id,
            'original_name' => 'first.jpg',
        ]);

        $this->assertDatabaseHas('photos', [
            'series_id' => $series->id,
            'original_name' => 'second.png',
        ]);

        $storedPaths = collect($response->json('photos_created'))
            ->pluck('path')
            ->all();

        foreach ($storedPaths as $path) {
            Storage::disk('local')->assertExists($path);
        }

        Queue::assertPushed(ProcessSeries::class, 1);
    }

    public function test_upload_persists_exif_metadata_when_available(): void
    {
        Queue::fake();
        config()->set('filesystems.default', 'local');
        Storage::fake('local');

        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Exif series',
            'description' => 'Metadata check',
        ]);

        $extractor = \Mockery::mock(ExifMetadataExtractor::class);
        $extractor->shouldReceive('extractFromUploadedFile')
            ->once()
            ->andReturn([
                'taken_at' => '2026-02-25 11:30:00',
                'camera_make' => 'Canon',
                'camera_model' => 'EOS R6',
                'iso' => 400,
                'exposure_time' => '1/125',
                'aperture' => 2.8,
                'focal_length_mm' => 35.0,
                'width' => 1920,
                'height' => 1080,
                'raw_exif_json' => ['EXIF' => ['DateTimeOriginal' => '2026:02:25 11:30:00']],
            ]);
        $this->app->instance(ExifMetadataExtractor::class, $extractor);

        $response = $this->post("/api/v1/series/{$series->id}/photos", [
            'photos' => [$this->fakeImage('meta.jpg')],
        ]);

        $response->assertCreated();
        $photoId = (int) $response->json('photos_created.0.id');

        $this->assertDatabaseHas('photo_metadata', [
            'photo_id' => $photoId,
            'camera_make' => 'Canon',
            'camera_model' => 'EOS R6',
            'iso' => 400,
            'exposure_time' => '1/125',
            'width' => 1920,
            'height' => 1080,
        ]);
    }

    public function test_upload_persists_core_exif_metadata_even_when_raw_payload_contains_invalid_utf8(): void
    {
        Queue::fake();
        config()->set('filesystems.default', 'local');
        Storage::fake('local');

        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Exif fallback',
            'description' => 'Metadata fallback check',
        ]);

        $extractor = \Mockery::mock(ExifMetadataExtractor::class);
        $extractor->shouldReceive('extractFromUploadedFile')
            ->once()
            ->andReturn([
                'taken_at' => '2026-02-25 12:30:00',
                'camera_make' => 'Canon',
                'camera_model' => 'EOS R6',
                'iso' => 400,
                'raw_exif_json' => ['EXIF' => ['UserComment' => "\xB1\x31"]],
            ]);
        $this->app->instance(ExifMetadataExtractor::class, $extractor);

        $response = $this->post("/api/v1/series/{$series->id}/photos", [
            'photos' => [$this->fakeImage('meta-invalid-utf8.jpg')],
        ]);

        $response->assertCreated();
        $photoId = (int) $response->json('photos_created.0.id');

        $this->assertDatabaseHas('photo_metadata', [
            'photo_id' => $photoId,
            'camera_make' => 'Canon',
            'camera_model' => 'EOS R6',
            'iso' => 400,
            'taken_at' => '2026-02-25 12:30:00',
        ]);
    }

    public function test_upload_assigns_exif_camera_and_word_based_tags_from_metadata(): void
    {
        config()->set('filesystems.default', 'local');
        Storage::fake('local');

        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Exif tags',
            'description' => 'Range tags',
        ]);

        $extractor = \Mockery::mock(ExifMetadataExtractor::class);
        $extractor->shouldReceive('extractFromUploadedFile')
            ->once()
            ->andReturn([
                'camera_make' => 'Sony',
                'camera_model' => 'A7III',
                'iso' => 1250,
                'exposure_time' => '1/320',
                'focal_length_mm' => 85.0,
                'raw_exif_json' => ['EXIF' => ['DateTimeOriginal' => '2026:02:25 11:30:00']],
            ]);
        $this->app->instance(ExifMetadataExtractor::class, $extractor);

        $response = $this->post("/api/v1/series/{$series->id}/photos", [
            'photos' => [$this->fakeImage('meta-tags.jpg')],
        ]);

        $response->assertCreated();

        $tagNames = $series->fresh()->load('tags')->tags->pluck('name')->all();

        $this->assertContains('a7iii', $tagNames);
        $this->assertContains('isoHigh', $tagNames);
        $this->assertContains('focalPortrait', $tagNames);
        $this->assertContains('shutterFast', $tagNames);
        $this->assertNotContains('iso1200', $tagNames);
        $this->assertNotContains('focal90mm', $tagNames);
        $this->assertNotContains('shutter1over320', $tagNames);
    }

    public function test_upload_filters_corporation_token_from_camera_make(): void
    {
        config()->set('filesystems.default', 'local');
        Storage::fake('local');

        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Exif make cleanup',
            'description' => 'Filter legal suffix',
        ]);

        $extractor = \Mockery::mock(ExifMetadataExtractor::class);
        $extractor->shouldReceive('extractFromUploadedFile')
            ->once()
            ->andReturn([
                'camera_make' => 'Nikon Corporation',
                'camera_model' => 'D7500',
                'iso' => 1000,
                'exposure_time' => '1/320',
                'focal_length_mm' => 90.0,
                'raw_exif_json' => ['EXIF' => ['DateTimeOriginal' => '2026:02:25 11:30:00']],
            ]);
        $this->app->instance(ExifMetadataExtractor::class, $extractor);

        $response = $this->post("/api/v1/series/{$series->id}/photos", [
            'photos' => [$this->fakeImage('nikon.jpg')],
        ]);

        $response->assertCreated();

        $tagNames = $series->fresh()->load('tags')->tags->pluck('name')->all();

        $this->assertContains('d7500', $tagNames);
        $this->assertNotContains('corporation', $tagNames);
    }

    public function test_upload_assigns_auto_tags_from_file_name(): void
    {
        config()->set('filesystems.default', 'local');
        Storage::fake('local');

        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Flowers',
            'description' => 'Spring',
        ]);

        $file = $this->fakeImage('Blue-Flower_macro_2026.jpg');

        $response = $this->post("/api/v1/series/{$series->id}/photos", [
            'photos' => [$file],
        ]);

        $response->assertCreated();

        $tagNames = $series->fresh()->load('tags')->tags->pluck('name')->all();

        $this->assertContains('blue', $tagNames);
        $this->assertContains('flower', $tagNames);
        $this->assertContains('macro', $tagNames);
        $this->assertContains(now()->format('Y'), $tagNames);
        $this->assertContains(strtolower(now()->format('F')), $tagNames);
        $this->assertNotContains('square', $tagNames);
        $this->assertNotContains('portrait', $tagNames);
        $this->assertNotContains('landscape', $tagNames);
    }

    public function test_upload_normalizes_alpha_numeric_camera_suffixes_in_tags(): void
    {
        config()->set('filesystems.default', 'local');
        Storage::fake('local');

        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Birds',
            'description' => 'Bird set',
        ]);

        $response = $this->post("/api/v1/series/{$series->id}/photos", [
            'photos' => [$this->fakeImage('Bird4.jpg')],
        ]);

        $response->assertCreated();

        $tagNames = $series->fresh()->load('tags')->tags->pluck('name')->all();
        $this->assertContains('bird', $tagNames);
        $this->assertNotContains('bird4', $tagNames);
    }

    public function test_upload_extracts_animal_category_from_filename_tokens(): void
    {
        config()->set('filesystems.default', 'local');
        Storage::fake('local');

        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Dogs',
            'description' => 'Dog set',
        ]);

        $response = $this->post("/api/v1/series/{$series->id}/photos", [
            'photos' => [$this->fakeImage('happy-dog-puppy.jpg')],
        ]);

        $response->assertCreated();

        $tagNames = $series->fresh()->load('tags')->tags->pluck('name')->all();
        $this->assertContains('animal', $tagNames);
    }

    public function test_upload_keeps_only_current_year_numeric_tag_for_auto_tags(): void
    {
        config()->set('filesystems.default', 'local');
        Storage::fake('local');

        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Years',
            'description' => 'Year tags',
        ]);

        $pastYear = (string) (now()->year - 1);
        $futureYear = (string) (now()->year + 1);
        $currentYear = (string) now()->year;

        $response = $this->post("/api/v1/series/{$series->id}/photos", [
            'photos' => [$this->fakeImage("IMG_{$pastYear}_{$futureYear}.jpg")],
        ]);

        $response->assertCreated();

        $tagNames = $series->fresh()->load('tags')->tags->pluck('name')->all();
        $numericTags = collect($tagNames)
            ->filter(fn ($name): bool => preg_match('/^\d+$/', (string) $name) === 1)
            ->values()
            ->all();

        $this->assertSame([$currentYear], $numericTags);
        $this->assertNotContains($pastYear, $tagNames);
        $this->assertNotContains($futureYear, $tagNames);
    }

    public function test_retag_endpoint_rebuilds_auto_tags_for_series_photos(): void
    {
        config()->set('filesystems.default', 'local');
        Storage::fake('local');

        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Retag',
            'description' => 'Auto retag',
        ]);

        $upload = $this->post("/api/v1/series/{$series->id}/photos", [
            'photos' => [$this->fakeImage('Red-Rose_2026.jpg')],
        ]);

        $upload->assertCreated();

        $series->tags()->detach();

        $response = $this->postJson("/api/v1/series/{$series->id}/photos/retag");

        $response->assertOk();
        $response->assertJsonPath('data.processed', 1);
        $response->assertJsonPath('data.failed', 0);

        $names = $series->fresh()->load('tags')->tags->pluck('name')->all();

        $this->assertContains('red', $names);
        $this->assertContains('rose', $names);
        $this->assertContains('2026', $names);
    }

    public function test_retag_endpoint_filters_garbage_tags_from_vision_output(): void
    {
        Queue::fake();
        config()->set('filesystems.default', 'local');
        config()->set('vision.enabled', true);
        Storage::fake('local');

        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Vision cleanup',
            'description' => 'Garbage tags',
        ]);

        $upload = $this->post("/api/v1/series/{$series->id}/photos", [
            'photos' => [$this->fakeImage('flower.jpg')],
        ]);
        $upload->assertCreated();

        $series->tags()->detach();

        $vision = \Mockery::mock(VisionTaggerClient::class);
        $vision->shouldReceive('detectTags')
            ->andReturn(['tags' => ['qv7xrvzbeasaatbaaaaaa', 'mh', 'akv68qycaolyvwvp', 'novyiTegProverka', 'flower'], 'scores' => array_fill_keys(['qv7xrvzbeasaatbaaaaaa', 'mh', 'akv68qycaolyvwvp', 'novyiTegProverka', 'flower'], 0.8), 'moderation' => $this->moderation()]);
        $this->app->instance(VisionTaggerClient::class, $vision);

        $response = $this->postJson("/api/v1/series/{$series->id}/photos/retag");
        $response->assertOk();

        $names = $series->fresh()->load('tags')->tags->pluck('name')->all();
        $this->assertContains('flower', $names);
        $this->assertNotContains('qv7xrvzbeasaatbaaaaaa', $names);
        $this->assertNotContains('mh', $names);
        $this->assertNotContains('akv68qycaolyvwvp', $names);
        $this->assertNotContains('novyiTegProverka', $names);
    }

    public function test_retag_uses_vision_with_many_local_tags(): void
    {
        Queue::fake();
        config()->set('filesystems.default', 'local');
        config()->set('vision.enabled', false);
        Storage::fake('local');

        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Retag vision force',
            'description' => 'Vision should still run',
        ]);

        $upload = $this->post("/api/v1/series/{$series->id}/photos", [
            'photos' => [$this->fakeImage('meta-rich.jpg')],
        ]);
        $upload->assertCreated();

        $series->tags()->detach();

        config()->set('vision.enabled', true);
        $vision = \Mockery::mock(VisionTaggerClient::class);
        $vision->shouldReceive('detectTags')->once()->andReturn(['tags' => ['snowdrop'], 'moderation' => $this->moderation(), 'scores' => ['snowdrop' => 0.8]]);
        $this->app->instance(VisionTaggerClient::class, $vision);

        $response = $this->postJson("/api/v1/series/{$series->id}/photos/retag");
        $response->assertOk();
        $response->assertJsonPath('data.processed', 1);
        $response->assertJsonPath('data.failed', 0);
    }

    public function test_retag_uses_preview_path_for_vision_when_available(): void
    {
        Queue::fake();
        config()->set('filesystems.default', 'local');
        config()->set('vision.enabled', true);
        Storage::fake('local');

        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Preview path vision',
            'description' => 'Use preview for vision request',
        ]);

        $upload = $this->post("/api/v1/series/{$series->id}/photos", [
            'photos' => [$this->fakeImage('preview-check.jpg')],
        ]);
        $upload->assertCreated();

        $photoId = (int) $upload->json('photos_created.0.id');
        $photo = $series->photos()->findOrFail($photoId);
        $previewPath = "photos/series/{$series->id}/previews/preview-check_w1280.webp";
        $photo->forceFill([
            'preview_path' => $previewPath,
        ])->save();
        Storage::disk('local')->put($previewPath, 'preview-bytes');

        $series->tags()->detach();

        $vision = \Mockery::mock(VisionTaggerClient::class);
        $vision->shouldReceive('detectTags')
            ->once()
            ->withArgs(function (string $bytes, string $path) use ($previewPath): bool {
                return $bytes === 'preview-bytes' && $path === $previewPath;
            })
            ->andReturn(['tags' => ['snowdrop'], 'moderation' => $this->moderation(), 'scores' => ['snowdrop' => 0.8]]);
        $this->app->instance(VisionTaggerClient::class, $vision);

        $response = $this->postJson("/api/v1/series/{$series->id}/photos/retag");
        $response->assertOk();

        $names = $series->fresh()->load('tags')->tags->pluck('name')->all();
        $this->assertContains('snowdrop', $names);
    }

    public function test_retag_uses_cached_vision_result_for_same_photo_content(): void
    {
        Queue::fake();
        config()->set('filesystems.default', 'local');
        config()->set('vision.enabled', true);
        Storage::fake('local');

        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Vision cache',
            'description' => 'Cache hit on second retag',
        ]);

        $upload = $this->post("/api/v1/series/{$series->id}/photos", [
            'photos' => [$this->fakeImage('cache-check.jpg')],
        ]);
        $upload->assertCreated();

        $series->tags()->detach();

        $vision = \Mockery::mock(VisionTaggerClient::class);
        $vision->shouldReceive('detectTags')->once()->andReturn(['tags' => ['snowdrop'], 'moderation' => $this->moderation(), 'scores' => ['snowdrop' => 0.8]]);
        $this->app->instance(VisionTaggerClient::class, $vision);

        $first = $this->postJson("/api/v1/series/{$series->id}/photos/retag");
        $first->assertOk();
        $first->assertJsonPath('data.processed', 1);
        $second = $this->postJson("/api/v1/series/{$series->id}/photos/retag");
        $second->assertOk();
        $second->assertJsonPath('data.processed', 1);
    }

    public function test_process_series_runs_vision_on_initial_background_run(): void
    {
        Queue::fake();
        config()->set('filesystems.default', 'local');
        config()->set('vision.enabled', true);
        Storage::fake('local');

        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Initial sync with vision',
            'description' => 'Vision should run in background sync',
        ]);

        $upload = $this->post("/api/v1/series/{$series->id}/photos", [
            'photos' => [$this->fakeImage('many-local-tags_flower_blue_macro_2026.jpg')],
        ]);
        $upload->assertCreated();

        $series->tags()->detach();

        $vision = \Mockery::mock(VisionTaggerClient::class);
        $vision->shouldReceive('detectTags')->once()->andReturn(['tags' => ['snowdrop'], 'moderation' => $this->moderation(), 'scores' => ['snowdrop' => 0.8]]);
        $this->app->instance(VisionTaggerClient::class, $vision);

        $job = new ProcessSeries($series->id, $series->fresh()->photos_revision);
        $job->handle();
        Queue::pushed(ProcessSeries::class)->first(fn ($job) => ! $job->upload)->handle();
        $this->assertGreaterThan(0, $series->fresh()->tags()->count());
    }

    public function test_upload_and_retag_work_with_slug_route_key(): void
    {
        config()->set('filesystems.default', 'local');
        Storage::fake('local');

        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Slug route',
            'description' => 'Slug route test',
        ]);

        $upload = $this->post("/api/v1/series/{$series->slug}/photos", [
            'photos' => [$this->fakeImage('Green-Rose_2026.jpg')],
        ]);
        $upload->assertCreated();

        $series->tags()->detach();

        $retag = $this->postJson("/api/v1/series/{$series->slug}/photos/retag");
        $retag->assertOk();
        $retag->assertJsonPath('data.processed', 1);
        $retag->assertJsonPath('data.failed', 0);

        $names = $series->fresh()->load('tags')->tags->pluck('name')->all();
        $this->assertContains('green', $names);
        $this->assertContains('rose', $names);
        $this->assertContains('2026', $names);
    }

    public function test_retag_does_not_queue_moderation_for_published_series(): void
    {
        Queue::fake();
        config()->set('filesystems.default', 'local');

        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Published series',
            'description' => 'Needs remoderation after retag',
            'is_public' => true,
            'publication_status' => Series::PUBLICATION_PUBLISHED,
            'moderation_status' => Series::MODERATION_APPROVED,
        ]);

        $response = $this->postJson("/api/v1/series/{$series->id}/photos/retag");
        $response->assertOk();

        $series->refresh();
        $this->assertSame(Series::PUBLICATION_PUBLISHED, $series->publication_status);
        $this->assertSame(Series::MODERATION_APPROVED, $series->moderation_status);
        $this->assertTrue((bool) $series->is_public);
        Queue::assertNothingPushed();
    }

    public function test_retag_endpoint_keeps_manual_numeric_tags(): void
    {
        config()->set('filesystems.default', 'local');
        Storage::fake('local');

        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Cleanup',
            'description' => 'Cleanup numeric tags',
        ]);

        $upload = $this->post("/api/v1/series/{$series->id}/photos", [
            'photos' => [$this->fakeImage('IMG_2026_2427.jpg')],
        ]);

        $upload->assertCreated();
        $meaningless = Tag::query()->firstOrCreate(['name' => '2427']);
        $series->tags()->syncWithoutDetaching([$meaningless->id]);

        $response = $this->postJson("/api/v1/series/{$series->id}/photos/retag");
        $response->assertOk();

        $names = $series->fresh()->load('tags')->tags->pluck('name')->all();
        $this->assertContains('2427', $names);
        $this->assertContains('2026', $names);
        $this->assertDatabaseHas('tags', ['name' => '2427']);
    }

    public function test_retag_endpoint_keeps_manual_orientation_tags(): void
    {
        config()->set('filesystems.default', 'local');
        Storage::fake('local');

        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Cleanup',
            'description' => 'Cleanup orientation tags',
        ]);

        $upload = $this->post("/api/v1/series/{$series->id}/photos", [
            'photos' => [$this->fakeImage('flower.jpg')],
        ]);

        $upload->assertCreated();
        $portrait = Tag::query()->firstOrCreate(['name' => 'portrait']);
        $series->tags()->syncWithoutDetaching([$portrait->id]);

        $response = $this->postJson("/api/v1/series/{$series->id}/photos/retag");
        $response->assertOk();

        $names = $series->fresh()->load('tags')->tags->pluck('name')->all();
        $this->assertContains('portrait', $names);
        $this->assertDatabaseHas('tags', ['name' => 'portrait']);
    }

    public function test_index_returns_only_photos_for_series(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Urban',
            'description' => 'Streets',
        ]);

        $other = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Nature',
            'description' => 'Forest',
        ]);

        $photoA = $series->photos()->create([
            'path' => 'photos/series/'.$series->id.'/a.jpg',
            'original_name' => 'a.jpg',
        ]);

        $series->photos()->create([
            'path' => 'photos/series/'.$series->id.'/b.jpg',
            'original_name' => 'b.jpg',
        ]);

        $other->photos()->create([
            'path' => 'photos/series/'.$other->id.'/c.jpg',
            'original_name' => 'c.jpg',
        ]);

        $response = $this->getJson("/api/v1/series/{$series->id}/photos");

        $response->assertOk();
        $response->assertJsonCount(2, 'data');

        $rows = collect($response->json('data'));

        $this->assertTrue($rows->contains(fn (array $row): bool => $row['id'] === $photoA->id));
        $this->assertTrue($rows->every(fn (array $row): bool => $row['series_id'] === $series->id));
    }

    public function test_index_supports_pagination_and_sorting(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Paginated',
            'description' => 'Sorted',
        ]);

        $oldest = $series->photos()->create([
            'path' => 'photos/series/'.$series->id.'/1.jpg',
            'original_name' => 'a.jpg',
            'size' => 100,
            'created_at' => now()->subDays(2),
        ]);

        $newest = $series->photos()->create([
            'path' => 'photos/series/'.$series->id.'/2.jpg',
            'original_name' => 'b.jpg',
            'size' => 200,
            'created_at' => now(),
        ]);

        $response = $this->getJson("/api/v1/series/{$series->id}/photos?per_page=1&sort_by=created_at&sort_dir=asc");

        $response->assertOk();
        $response->assertJsonPath('per_page', 1);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $oldest->id);

        $responseDesc = $this->getJson("/api/v1/series/{$series->id}/photos?per_page=1&sort_by=created_at&sort_dir=desc");

        $responseDesc->assertOk();
        $responseDesc->assertJsonPath('data.0.id', $newest->id);
    }

    public function test_show_returns_photo_for_series(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Portraits',
            'description' => 'Studio',
        ]);

        $photo = $series->photos()->create([
            'path' => 'photos/series/'.$series->id.'/portrait.jpg',
            'original_name' => 'portrait.jpg',
        ]);

        $response = $this->getJson("/api/v1/series/{$series->id}/photos/{$photo->id}");

        $response->assertOk();
        $response->assertJsonPath('data.id', $photo->id);
        $response->assertJsonPath('data.series_id', $series->id);
    }

    public function test_update_changes_original_name(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Macro',
            'description' => 'Details',
        ]);

        $photo = $series->photos()->create([
            'path' => 'photos/series/'.$series->id.'/macro.jpg',
            'original_name' => 'macro.jpg',
        ]);

        $response = $this->patchJson("/api/v1/series/{$series->id}/photos/{$photo->id}", [
            'original_name' => 'macro-new.jpg',
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.original_name', 'macroNew.jpg');
        $this->assertDatabaseHas('photos', [
            'id' => $photo->id,
            'original_name' => 'macroNew.jpg',
        ]);
    }

    public function test_update_keeps_existing_extension_even_if_user_changes_it(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Rename',
            'description' => 'Extension lock',
        ]);

        $photo = $series->photos()->create([
            'path' => 'photos/series/'.$series->id.'/frame.png',
            'original_name' => 'frame.png',
        ]);

        $response = $this->patchJson("/api/v1/series/{$series->id}/photos/{$photo->id}", [
            'original_name' => 'new-name.jpg',
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.original_name', 'newName.png');
    }

    public function test_update_transliterates_non_latin_name_to_ascii_camel_case(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Rename',
            'description' => 'Transliteration',
        ]);

        $photo = $series->photos()->create([
            'path' => 'photos/series/'.$series->id.'/macro.jpg',
            'original_name' => 'macro.jpg',
        ]);

        $response = $this->patchJson("/api/v1/series/{$series->id}/photos/{$photo->id}", [
            'original_name' => 'Привет мир 2026',
        ]);

        $response->assertOk();

        $normalized = (string) $response->json('data.original_name');
        $this->assertMatchesRegularExpression('/^[a-z][A-Za-z0-9]*\.jpg$/', $normalized);
        $this->assertStringNotContainsString(' ', $normalized);
    }

    public function test_reorder_updates_photo_sort_order(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Reorder',
            'description' => 'Manual order',
        ]);

        $first = $series->photos()->create([
            'path' => 'photos/series/'.$series->id.'/1.jpg',
            'original_name' => '1.jpg',
        ]);
        $second = $series->photos()->create([
            'path' => 'photos/series/'.$series->id.'/2.jpg',
            'original_name' => '2.jpg',
        ]);
        $third = $series->photos()->create([
            'path' => 'photos/series/'.$series->id.'/3.jpg',
            'original_name' => '3.jpg',
        ]);

        $response = $this->patchJson("/api/v1/series/{$series->id}/photos/reorder", [
            'photo_ids' => [$second->id, $third->id, $first->id],
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.photo_ids.0', $second->id);
        $response->assertJsonPath('data.photo_ids.1', $third->id);
        $response->assertJsonPath('data.photo_ids.2', $first->id);

        $this->assertDatabaseHas('photos', [
            'id' => $second->id,
            'sort_order' => 1,
        ]);
        $this->assertDatabaseHas('photos', [
            'id' => $third->id,
            'sort_order' => 2,
        ]);
        $this->assertDatabaseHas('photos', [
            'id' => $first->id,
            'sort_order' => 3,
        ]);
    }

    public function test_reorder_rejects_payload_without_all_series_photo_ids(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Reorder',
            'description' => 'Validation',
        ]);

        $first = $series->photos()->create([
            'path' => 'photos/series/'.$series->id.'/1.jpg',
            'original_name' => '1.jpg',
        ]);
        $series->photos()->create([
            'path' => 'photos/series/'.$series->id.'/2.jpg',
            'original_name' => '2.jpg',
        ]);

        $response = $this->patchJson("/api/v1/series/{$series->id}/photos/reorder", [
            'photo_ids' => [$first->id],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonPath('message', 'photo_ids must contain all photos of the series exactly once.');
    }

    public function test_reorder_updates_preview_order_in_series_index_response(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Reorder preview',
            'description' => 'Index preview order',
        ]);

        $first = $series->photos()->create([
            'path' => 'photos/series/'.$series->id.'/1.jpg',
            'original_name' => '1.jpg',
        ]);
        $second = $series->photos()->create([
            'path' => 'photos/series/'.$series->id.'/2.jpg',
            'original_name' => '2.jpg',
        ]);
        $third = $series->photos()->create([
            'path' => 'photos/series/'.$series->id.'/3.jpg',
            'original_name' => '3.jpg',
        ]);

        $reorder = [$third->id, $first->id, $second->id];

        $patch = $this->patchJson("/api/v1/series/{$series->id}/photos/reorder", [
            'photo_ids' => $reorder,
        ]);
        $patch->assertOk();

        $index = $this->getJson('/api/v1/series');
        $index->assertOk();

        $previewIds = collect($index->json('data'))
            ->firstWhere('id', $series->id)['preview_photos'] ?? [];
        $previewIds = collect($previewIds)
            ->pluck('id')
            ->take(3)
            ->values()
            ->all();

        $this->assertSame($reorder, $previewIds);
    }

    public function test_destroy_deletes_photo_and_file(): void
    {
        config()->set('filesystems.default', 'local');
        Storage::fake('local');

        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Delete',
            'description' => 'To remove',
        ]);

        $photo = $series->photos()->create([
            'path' => 'photos/series/'.$series->id.'/to-delete.jpg',
            'original_name' => 'to-delete.jpg',
        ]);

        Storage::disk('local')->put($photo->path, 'content');

        $response = $this->deleteJson("/api/v1/series/{$series->id}/photos/{$photo->id}");

        $response->assertNoContent();
        $this->assertDatabaseMissing('photos', [
            'id' => $photo->id,
        ]);
        Storage::disk('local')->assertMissing($photo->path);
    }

    public function test_series_index_does_not_return_304_after_photo_delete(): void
    {
        config()->set('filesystems.default', 'local');
        Storage::fake('local');

        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Delete cache',
            'description' => 'Cache revalidation',
        ]);

        $photo = $series->photos()->create([
            'path' => 'photos/series/'.$series->id.'/cache-delete.jpg',
            'original_name' => 'cache-delete.jpg',
        ]);

        Storage::disk('local')->put($photo->path, 'content');

        $first = $this->getJson('/api/v1/series');
        $first->assertOk();

        $ifModifiedSince = (string) $first->headers->get('Last-Modified');
        $this->assertNotSame('', $ifModifiedSince);

        $this->deleteJson("/api/v1/series/{$series->id}/photos/{$photo->id}")
            ->assertNoContent();

        $second = $this
            ->withHeader('If-Modified-Since', $ifModifiedSince)
            ->getJson('/api/v1/series');

        $second->assertOk();
        $photosCount = collect($second->json('data'))
            ->firstWhere('id', $series->id)['photos_count'] ?? null;
        $this->assertSame(0, $photosCount);
    }

    public function test_photo_must_belong_to_series(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Main',
            'description' => 'Main',
        ]);

        $other = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Other',
            'description' => 'Other',
        ]);

        $photo = $other->photos()->create([
            'path' => 'photos/series/'.$other->id.'/other.jpg',
            'original_name' => 'other.jpg',
        ]);

        $response = $this->getJson("/api/v1/series/{$series->id}/photos/{$photo->id}");

        $response->assertNotFound();
    }

    private function visionSeries(): Series
    {
        config(['filesystems.default' => 'local', 'vision.enabled' => true, 'vision.url' => 'http://vision/tag']);
        Storage::fake('local');

        return Series::create([
            'user_id' => $this->user->id,
            'title' => 'Vision',
            'publication_status' => Series::PUBLICATION_PENDING_MODERATION,
            'moderation_status' => Series::MODERATION_PENDING,
        ]);
    }

    public function test_late_photos_outvote_early_labels_and_keep_manual_tags_first(): void
    {
        $series = $this->visionSeries();
        $series->tags()->attach(Tag::create(['name' => 'manual']));
        $sequence = Http::sequence();
        foreach (['city', 'lake', 'mountain', 'bird', 'bird'] as $i => $tag) {
            $path = "photo-$i.jpg";
            Storage::disk('local')->put($path, "bytes-$i");
            $series->photos()->create(['path' => $path, 'original_name' => 'fotokartochkoi.jpg']);
            $tags = $i < 3 ? array_map(fn ($suffix) => $tag.$suffix, range('A', 'H')) : [$tag];
            $sequence->push(['tags' => $tags, 'scores' => array_fill_keys($tags, 0.75), 'moderation' => $this->moderation()]);
        }
        Http::fake(['*/tag' => $sequence]);
        $result = app(RebuildSeriesTagsAction::class)->execute($series);
        $this->assertSame(0, $result['failed']);
        $names = $series->tags()->pluck('name')->all();
        $this->assertCount(21, $names);
        $this->assertSame(['manual', 'bird'], array_slice($names, 0, 2));
        $this->assertContains(now()->format('Y'), $names);
        $this->assertNotContains('fotokartochkoi', $names);
    }

    public function test_weak_visual_tag_needs_support_from_a_second_photo(): void
    {
        $series = $this->visionSeries();
        $sequence = Http::sequence();
        foreach ([['macro' => 0.3, 'amphibian' => 0.22], ['macro' => 0.25, 'scorpion' => 0.8]] as $i => $scores) {
            $path = "image-$i.jpg";
            Storage::disk('local')->put($path, $path);
            $series->photos()->create(['path' => $path, 'original_name' => $path]);
            $sequence->push(['tags' => array_keys($scores), 'scores' => $scores, 'moderation' => $this->moderation()]);
        }
        Http::fake(['*/tag' => $sequence]);
        app(RebuildSeriesTagsAction::class)->execute($series);
        $names = $series->tags()->pluck('name')->all();
        $this->assertContains('macro', $names);
        $this->assertContains('scorpion', $names);
        $this->assertNotContains('amphibian', $names);
    }

    public function test_moderation_and_search_share_predictions_but_not_safety_labels(): void
    {
        $series = $this->visionSeries();
        Storage::disk('local')->put('a.jpg', 'pixels');
        $photo = $series->photos()->create(['path' => 'a.jpg', 'original_name' => 'irrelevant.jpg']);
        $photo->metadata()->create(['taken_at' => '2019-03-01']);
        Http::fake(['*/tag' => Http::response([
            'tags' => ['bird'], 'scores' => ['bird' => 0.8], 'moderation' => $this->moderation(),
        ])]);
        $tagger = app(PhotoAutoTagger::class);
        $groups = $tagger->candidates($photo, 'local');
        $this->assertSame(['bird' => 0.8], $groups['visual']);
        $this->assertSame(['2019', 'march'], $groups['metadata']);
        $this->assertSame(Series::MODERATION_APPROVED, $photo->fresh()->moderation->decision());
        Http::assertSentCount(1);
    }

    public function test_failed_predictions_are_retried_without_approving_or_erasing_tags(): void
    {
        $series = $this->visionSeries();
        $series->tags()->attach(Tag::create(['name' => 'lake']), ['source' => 'auto']);
        Storage::disk('local')->put('a.jpg', 'pixels');
        $series->photos()->create(['path' => 'a.jpg', 'original_name' => 'a.jpg']);
        Http::fake([
            '*/tag' => Http::sequence()->pushStatus(503)
                ->push(['tags' => [], 'scores' => []])
                ->push(['tags' => ['bird'], 'scores' => ['bird' => 0.9], 'moderation' => $this->moderation()]),
        ]);
        $action = app(RebuildSeriesTagsAction::class);
        $this->assertSame(1, $action->execute($series)['failed']);
        $this->assertSame(['lake'], $series->tags()->pluck('name')->all());
        $this->assertSame(1, $action->execute($series)['failed']);
        $this->assertSame(Series::MODERATION_PENDING, $series->refresh()->moderation_status);
        $this->assertSame(0, $action->execute($series)['failed']);
        $this->assertContains('bird', $series->tags()->pluck('name')->all());
    }

    private function moderation(): array
    {
        return [
            'model' => config('moderation.model'),
            'version' => config('moderation.revision'),
            'scores' => array_fill_keys(config('moderation.labels'), 0.0),
        ];
    }

    private function fakeImage(string $name): UploadedFile
    {
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAADElEQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC',
            true
        );

        return UploadedFile::fake()->createWithContent($name, $png);
    }
}
