<?php

namespace Tests\Feature;

use App\Jobs\ProcessSeries;
use App\Models\Photo;
use App\Models\Series;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SeriesApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    public function test_tag_branches_match_descendants_in_both_lists_and_calendars(): void
    {
        $day = 0;
        foreach ([
            'Flamingo' => ['flamingo', 'lake'],
            'Unspecified bird' => ['bird'],
            'Squirrel' => ['squirrel'],
            'Manual' => ['myCustomTag'],
        ] as $title => $tags) {
            $series = Series::create(['user_id' => $this->user->id, 'title' => $title, 'is_public' => true]);
            $series->tags()->attach(array_map(fn ($name) => Tag::create(['name' => $name])->id, $tags));
            $series->forceFill(['created_at' => Carbon::create(2026, 1, ++$day, 12)])->save();
        }
        $private = Series::create(['user_id' => User::factory()->create()->id, 'title' => 'Private']);
        $private->tags()->attach(Tag::create(['name' => 'sparrow'])->id);

        foreach (['/api/v1/public/series', '/api/v1/series'] as $url) {
            $this->getJson($url.'?tag=bird')->assertOk()->assertJsonPath('total', 2)
                ->assertJsonPath('calendar_dates', ['2026-01-01', '2026-01-02']);
            $this->getJson($url.'?tag=animal')->assertOk()->assertJsonPath('total', 3);
            $this->getJson($url.'?tag=bird,water')->assertOk()->assertJsonPath('total', 1)
                ->assertJsonPath('data.0.title', 'Flamingo');
            $this->getJson($url.'?tag=flamingo')->assertOk()->assertJsonPath('total', 1);
            $this->getJson($url.'?tag=myCustomTag')->assertOk()->assertJsonPath('total', 1);
        }
        foreach (['/api/v1/public/series', '/api/v1/tags'] as $url) {
            $this->getJson($url)->assertOk()->assertJsonPath('tag_parents.flamingo', 'bird')
                ->assertJsonPath('tag_parents.bird', 'animal')
                ->assertJsonPath('tag_parents.lake', 'water')
                ->assertJsonMissingPath('tag_parents.sparrow');
        }
        $this->assertDatabaseMissing('tags', ['name' => 'animal']);
        $this->assertDatabaseCount('series_tag', 6);
    }

    public function test_index_returns_paginated_series_with_photos_count(): void
    {
        $first = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'First',
            'description' => 'Old one',
        ]);

        $second = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Second',
            'description' => 'New one',
        ]);

        Photo::query()->create([
            'series_id' => $second->id,
            'path' => 'photos/second-1.jpg',
            'original_name' => 'second-1.jpg',
        ]);

        $response = $this->getJson('/api/v1/series?per_page=10');

        $response->assertOk();
        $response->assertJsonPath('total', 2);

        $rows = collect($response->json('data'))->keyBy('id');
        $this->assertSame(1, $rows[$second->id]['photos_count']);
        $this->assertSame(0, $rows[$first->id]['photos_count']);
    }

    public function test_index_limits_preview_photos_for_series(): void
    {
        config()->set('photo_processing.series_preview_photos_limit', 12);

        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Preview set',
            'description' => 'Preview limit',
        ]);

        foreach (range(1, 31) as $index) {
            $series->photos()->create([
                'path' => "photos/series/{$series->id}/{$index}.jpg",
                'original_name' => "{$index}.jpg",
                'created_at' => now()->subMinutes($index),
            ]);
        }

        $response = $this->getJson('/api/v1/series');

        $response->assertOk();
        $previewPhotos = collect($response->json('data.0.preview_photos'));
        $this->assertCount(12, $previewPhotos);
        $this->assertTrue($previewPhotos->every(fn (array $row): bool => array_key_exists('path', $row)));
    }

    public function test_index_uses_generated_preview_path_for_preview_url_when_available(): void
    {
        config()->set('filesystems.default', 'local');
        Storage::fake('local');

        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Preview variant',
        ]);

        $series->photos()->create([
            'path' => "photos/series/{$series->id}/source.jpg",
            'preview_path' => "photos/series/{$series->id}/previews/source_w640.webp",
            'original_name' => 'source.jpg',
        ]);

        $response = $this->getJson('/api/v1/series');
        $response->assertOk();

        $previewUrl = (string) ($response->json('data.0.preview_photos.0.preview_url') ?? '');
        $this->assertNotSame('', $previewUrl);
        $this->assertStringContainsString('/previews/source_w640.webp', $previewUrl);
    }

    public function test_store_creates_series_and_dispatches_processing_job(): void
    {
        Queue::fake();
        config()->set('filesystems.default', 'local');
        Storage::fake('local');

        $payload = [
            'title' => 'Winter walk',
            'description' => 'Evening city lights',
            'photos' => [
                $this->fakeImage('one.jpg'),
            ],
        ];

        $response = $this->post('/api/v1/series', $payload);

        $response->assertCreated();
        $response->assertJsonPath('status', 'queued');
        $response->assertJsonPath('tags_sync', 'queued');
        $response->assertJsonCount(1, 'photos_created');
        $response->assertJsonCount(0, 'photos_failed');
        $series = Series::query()->where('title', 'Winter walk')->firstOrFail();
        $response->assertJsonPath('id', $series->id);
        $response->assertJsonPath('slug', $series->slug);
        $this->assertDatabaseHas('series', [
            'title' => 'Winter walk',
            'description' => 'Evening city lights',
        ]);
        $this->assertDatabaseHas('photos', [
            'original_name' => 'one.jpg',
        ]);

        Queue::assertPushed(ProcessSeries::class, 1);
    }

    public function test_store_public_series_starts_pending_moderation(): void
    {
        Queue::fake();
        config()->set('filesystems.default', 'local');
        Storage::fake('local');

        $response = $this->post('/api/v1/series', [
            'title' => 'Public series',
            'is_public' => true,
            'photos' => [$this->fakeImage('public.jpg')],
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('series', [
            'title' => 'Public series',
            'is_public' => 0,
            'publication_status' => Series::PUBLICATION_PENDING_MODERATION,
            'moderation_status' => Series::MODERATION_PENDING,
        ]);
        Queue::assertPushed(ProcessSeries::class, 1);
    }

    public function test_unverified_user_cannot_store_series(): void
    {
        Queue::fake();
        config()->set('filesystems.default', 'local');
        Storage::fake('local');

        $unverified = User::factory()->unverified()->create();
        Sanctum::actingAs($unverified);

        $response = $this->post('/api/v1/series', [
            'title' => 'Unverified draft',
            'photos' => [$this->fakeImage('unverified.jpg')],
        ]);

        $response->assertForbidden();
        $this->assertDatabaseMissing('series', [
            'user_id' => $unverified->id,
            'title' => 'Unverified draft',
        ]);
    }

    public function test_unverified_user_cannot_store_public_series(): void
    {
        Queue::fake();
        config()->set('filesystems.default', 'local');
        Storage::fake('local');

        $unverified = User::factory()->unverified()->create();
        Sanctum::actingAs($unverified);

        $response = $this->post('/api/v1/series', [
            'title' => 'Unverified public',
            'is_public' => true,
            'photos' => [$this->fakeImage('unverified-public.jpg')],
        ]);

        $response->assertForbidden();
        $this->assertDatabaseMissing('series', [
            'user_id' => $unverified->id,
            'title' => 'Unverified public',
        ]);
        Queue::assertNothingPushed();
    }

    public function test_store_requires_at_least_one_photo(): void
    {
        $response = $this->postJson('/api/v1/series', [
            'title' => 'Empty series',
            'description' => 'No photos',
        ]);

        $response->assertStatus(422);
        $this->assertDatabaseMissing('series', [
            'title' => 'Empty series',
        ]);
    }

    public function test_store_returns_failed_entries_but_keeps_series_if_some_photos_saved(): void
    {
        Queue::fake();

        $seriesPayload = [
            'title' => 'Partial',
            'description' => 'Partial upload',
        ];

        $files = [
            $this->fakeImage('ok.jpg'),
            $this->fakeImage('fail.jpg'),
        ];

        $writes = 0;
        $disk = \Mockery::mock();
        $disk->shouldReceive('put')
            ->andReturnUsing(function ($path, $binary) use (&$writes) {
                $writes++;
                if ($writes === 2) {
                    throw new \RuntimeException('Disk write failed');
                }

                return true;
            });
        $disk->shouldReceive('delete')->andReturnTrue();

        Storage::shouldReceive('disk')->andReturn($disk);

        $response = $this->post('/api/v1/series', [
            ...$seriesPayload,
            'photos' => $files,
        ]);

        $response->assertCreated();
        $response->assertJsonCount(1, 'photos_created');
        $response->assertJsonCount(1, 'photos_failed');
        $response->assertJsonPath('photos_failed.0.original_name', 'fail.jpg');

        $this->assertDatabaseHas('series', [
            'title' => 'Partial',
        ]);

        $this->assertDatabaseHas('photos', [
            'original_name' => 'ok.jpg',
        ]);
    }

    public function test_show_returns_series_with_series_tags_and_count(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Mountains',
            'description' => 'Trip album',
        ]);

        Photo::query()->create([
            'series_id' => $series->id,
            'path' => 'photos/mountains-1.jpg',
            'original_name' => 'mountains-1.jpg',
            'mime' => 'image/jpeg',
        ]);

        $tag = Tag::query()->create([
            'name' => 'landscape',
        ]);

        $series->tags()->attach($tag->id);

        $response = $this->getJson("/api/v1/series/{$series->slug}?include_photos=1");

        $response->assertOk();
        $response->assertJsonPath('data.id', $series->id);
        $response->assertJsonPath('data.slug', $series->slug);
        $response->assertJsonPath('data.photos_count', 1);
        $response->assertJsonPath('data.tags.0.name', 'landscape');
    }

    public function test_show_supports_legacy_id_path_for_backward_compatibility(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Legacy',
            'description' => 'Legacy path',
        ]);

        $response = $this->getJson("/api/v1/series/{$series->id}");

        $response->assertOk();
        $response->assertJsonPath('data.id', $series->id);
        $response->assertJsonPath('data.slug', $series->slug);
    }

    public function test_show_with_include_photos_disables_http_caching(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'No cache previews',
            'description' => 'signed urls',
        ]);

        Photo::query()->create([
            'series_id' => $series->id,
            'path' => 'photos/mountains-2.jpg',
            'original_name' => 'mountains-2.jpg',
            'mime' => 'image/jpeg',
        ]);

        $response = $this->getJson("/api/v1/series/{$series->id}?include_photos=1");

        $response->assertOk();
        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheControl);
    }

    public function test_index_status_only_returns_only_status_fields_and_optional_blocking_tags(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Status only',
            'description' => 'Should not include heavy fields',
            'is_public' => false,
            'publication_status' => Series::PUBLICATION_PENDING_MODERATION,
            'moderation_status' => Series::MODERATION_PENDING,
            'moderation_labels' => ['nudity', 'closeup'],
        ]);

        $withoutTags = $this->getJson('/api/v1/series?status_only=1');
        $withoutTags->assertOk();
        $withoutTags->assertJsonPath('data.0.id', $series->id);
        $withoutTags->assertJsonPath('data.0.publication_status', Series::PUBLICATION_PENDING_MODERATION);
        $withoutTags->assertJsonPath('data.0.moderation_status', Series::MODERATION_PENDING);
        $withoutTags->assertJsonMissingPath('data.0.preview_photos');
        $withoutTags->assertJsonMissingPath('data.0.tags');
        $withoutTags->assertJsonMissingPath('data.0.photos_count');
        $withoutTags->assertJsonMissingPath('data.0.moderation_labels');

        $withTags = $this->getJson('/api/v1/series?status_only=1&include_blocking_tags=1');
        $withTags->assertOk();
        $withTags->assertJsonPath('data.0.id', $series->id);
        $withTags->assertJsonPath('data.0.moderation_labels.0', 'nudity');
        $withTags->assertJsonPath('data.0.moderation_labels.1', 'closeup');
    }

    public function test_index_uses_revalidation_cache_headers(): void
    {
        Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Cached list',
            'description' => 'etag',
        ]);

        $first = $this->getJson('/api/v1/series');
        $first->assertOk();

        $etag = (string) $first->headers->get('ETag');
        $this->assertNotSame('', $etag);

        $cacheControl = (string) $first->headers->get('Cache-Control');
        $this->assertStringContainsString('no-cache', $cacheControl);
        $this->assertStringContainsString('must-revalidate', $cacheControl);

        $second = $this
            ->withHeader('If-None-Match', $etag)
            ->get('/api/v1/series', ['Accept' => 'application/json']);

        $second->assertStatus(304);
        $this->assertSame('', (string) $second->getContent());
    }

    public function test_show_returns_304_when_if_none_match_matches(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Cached show',
            'description' => 'etag',
        ]);

        $first = $this->getJson("/api/v1/series/{$series->id}");
        $first->assertOk();
        $etag = (string) $first->headers->get('ETag');
        $this->assertNotSame('', $etag);

        $second = $this
            ->withHeader('If-None-Match', $etag)
            ->get("/api/v1/series/{$series->id}", ['Accept' => 'application/json']);

        $second->assertStatus(304);
        $this->assertSame('', (string) $second->getContent());
    }

    public function test_show_status_only_returns_status_fields_and_optional_blocking_tags(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Show status only',
            'description' => 'Status payload',
            'is_public' => false,
            'publication_status' => Series::PUBLICATION_REJECTED,
            'moderation_status' => Series::MODERATION_REJECTED,
            'moderation_labels' => ['femaleBreast'],
        ]);

        $withoutTags = $this->getJson("/api/v1/series/{$series->slug}?status_only=1");
        $withoutTags->assertOk();
        $withoutTags->assertJsonPath('data.id', $series->id);
        $withoutTags->assertJsonPath('data.publication_status', Series::PUBLICATION_REJECTED);
        $withoutTags->assertJsonPath('data.moderation_status', Series::MODERATION_REJECTED);
        $withoutTags->assertJsonMissingPath('data.tags');
        $withoutTags->assertJsonMissingPath('data.photos');
        $withoutTags->assertJsonMissingPath('data.photos_count');
        $withoutTags->assertJsonMissingPath('data.moderation_labels');

        $withTags = $this->getJson("/api/v1/series/{$series->slug}?status_only=1&include_blocking_tags=1");
        $withTags->assertOk();
        $withTags->assertJsonPath('data.id', $series->id);
        $withTags->assertJsonPath('data.moderation_labels.0', 'femaleBreast');
    }

    public function test_index_reflects_series_update_immediately(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Before etag',
            'description' => 'value',
        ]);

        $first = $this->getJson('/api/v1/series');
        $first->assertOk();
        $titleBefore = collect($first->json('data'))->firstWhere('id', $series->id)['title'] ?? null;
        $this->assertSame('Before etag', $titleBefore);

        $this->patchJson("/api/v1/series/{$series->id}", [
            'title' => 'After etag',
        ])->assertOk();

        $second = $this->getJson('/api/v1/series');
        $second->assertOk();
        $titleAfter = collect($second->json('data'))->firstWhere('id', $series->id)['title'] ?? null;
        $this->assertSame('After etag', $titleAfter);
    }

    public function test_show_returns_304_for_if_modified_since(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Cached modified-since',
            'description' => 'etag',
        ]);

        $first = $this->getJson("/api/v1/series/{$series->id}");
        $first->assertOk();
        $lastModified = (string) $first->headers->get('Last-Modified');
        $this->assertNotSame('', $lastModified);

        $second = $this
            ->withHeader('If-Modified-Since', $lastModified)
            ->get("/api/v1/series/{$series->id}", ['Accept' => 'application/json']);

        $second->assertStatus(304);
        $this->assertSame('', (string) $second->getContent());
    }

    public function test_show_does_not_return_304_when_photos_changed_after_if_modified_since(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Photos cache',
            'description' => 'ims',
        ]);

        $first = $this->getJson("/api/v1/series/{$series->id}");
        $first->assertOk();
        $lastModified = (string) $first->headers->get('Last-Modified');
        $this->assertNotSame('', $lastModified);

        $photo = Photo::query()->create([
            'series_id' => $series->id,
            'path' => 'photos/new-photo.jpg',
            'original_name' => 'new-photo.jpg',
            'mime' => 'image/jpeg',
        ]);
        $photo->forceFill([
            'updated_at' => now()->addSeconds(3),
        ])->saveQuietly();

        $second = $this
            ->withHeader('If-Modified-Since', $lastModified)
            ->get("/api/v1/series/{$series->id}", ['Accept' => 'application/json']);

        $second->assertOk();
    }

    public function test_index_reflects_tag_attach_immediately(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Tag cache',
            'description' => 'attach',
        ]);

        $first = $this->getJson('/api/v1/series');
        $first->assertOk();
        $tagsBefore = collect($first->json('data'))
            ->firstWhere('id', $series->id)['tags'] ?? [];
        $this->assertCount(0, $tagsBefore);

        $this->postJson("/api/v1/series/{$series->id}/tags", [
            'tags' => ['newTag'],
        ])->assertOk();

        $second = $this->getJson('/api/v1/series');
        $second->assertOk();
        $tagsAfter = collect($second->json('data'))
            ->firstWhere('id', $series->id)['tags'] ?? [];
        $tagNames = collect($tagsAfter)->pluck('name')->all();
        $this->assertContains('newTag', $tagNames);
    }

    public function test_update_changes_title_and_description(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Before',
            'description' => 'Before desc',
        ]);

        $response = $this->patchJson("/api/v1/series/{$series->id}", [
            'title' => 'After',
            'description' => 'After desc',
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.id', $series->id);
        $response->assertJsonPath('data.title', 'After');
        $response->assertJsonPath('data.description', 'After desc');

        $this->assertDatabaseHas('series', [
            'id' => $series->id,
            'title' => 'After',
            'description' => 'After desc',
        ]);
    }

    public function test_update_public_visibility_queues_moderation(): void
    {
        Queue::fake();

        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Visibility',
            'description' => null,
            'is_public' => false,
        ]);

        $response = $this->patchJson("/api/v1/series/{$series->id}", [
            'is_public' => true,
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.is_public', false);
        $response->assertJsonPath('data.publication_status', Series::PUBLICATION_PENDING_MODERATION);
        $this->assertDatabaseHas('series', [
            'id' => $series->id,
            'is_public' => 0,
            'publication_status' => Series::PUBLICATION_PENDING_MODERATION,
            'moderation_status' => Series::MODERATION_PENDING,
        ]);
        Queue::assertPushed(ProcessSeries::class, 1);
    }

    public function test_index_without_filters_preserves_default_behavior(): void
    {
        $older = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Older',
            'description' => 'First',
        ]);
        $older->forceFill([
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ])->saveQuietly();

        $newer = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Newer',
            'description' => 'Second',
        ]);
        $newer->forceFill([
            'created_at' => now(),
            'updated_at' => now(),
        ])->saveQuietly();

        $response = $this->getJson('/api/v1/series');
        $response->assertOk();
        $ids = collect($response->json('data'))->pluck('id')->all();

        $this->assertSame([$newer->id, $older->id], $ids);
    }

    public function test_index_filters_by_search(): void
    {
        Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Bird Album',
            'description' => 'Seaside',
        ]);
        Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Flower Album',
            'description' => 'Garden',
        ]);

        $response = $this->getJson('/api/v1/series?search=seaside');
        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
        $response->assertJsonPath('data.0.title', 'Bird Album');
    }

    public function test_index_filters_by_tag_with_normalization(): void
    {
        $redBird = Tag::query()->create(['name' => 'redBird']);
        $blueBird = Tag::query()->create(['name' => 'blueBird']);

        $seriesWithRed = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Red',
            'description' => 'Tagged',
        ]);
        $seriesWithBlue = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Blue',
            'description' => 'Tagged',
        ]);

        $seriesWithRed->tags()->attach($redBird->id);
        $seriesWithBlue->tags()->attach($blueBird->id);

        foreach (['Red Bird', 'red-bird', 'red bird'] as $tagQuery) {
            $response = $this->getJson('/api/v1/series?tag='.urlencode($tagQuery));
            $response->assertOk();
            $this->assertCount(1, $response->json('data'));
            $response->assertJsonPath('data.0.id', $seriesWithRed->id);
        }
    }

    public function test_index_filters_by_date_range(): void
    {
        $inside = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Inside',
            'description' => null,
        ]);
        $inside->forceFill([
            'created_at' => now()->subDays(2),
            'updated_at' => now()->subDays(2),
        ])->saveQuietly();
        Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Outside',
            'description' => null,
        ])->forceFill([
            'created_at' => now()->subDays(10),
            'updated_at' => now()->subDays(10),
        ])->saveQuietly();

        $from = now()->subDays(3)->toDateString();
        $to = now()->subDay()->toDateString();

        $response = $this->getJson("/api/v1/series?date_from={$from}&date_to={$to}");
        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
        $response->assertJsonPath('data.0.id', $inside->id);
    }

    public function test_index_filters_by_taken_date_range_when_requested(): void
    {
        $first = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Taken inside',
            'description' => null,
        ]);
        $second = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Taken outside',
            'description' => null,
        ]);

        $firstPhoto = $first->photos()->create([
            'path' => 'photos/series/'.$first->id.'/inside.jpg',
            'original_name' => 'inside.jpg',
        ]);
        $firstPhoto->metadata()->create([
            'taken_at' => '2026-02-14 11:00:00',
        ]);

        $secondPhoto = $second->photos()->create([
            'path' => 'photos/series/'.$second->id.'/outside.jpg',
            'original_name' => 'outside.jpg',
        ]);
        $secondPhoto->metadata()->create([
            'taken_at' => '2026-01-20 11:00:00',
        ]);

        $response = $this->getJson('/api/v1/series?date_field=taken&date_from=2026-02-10&date_to=2026-02-20');
        $response->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertSame([$first->id], $ids);
    }

    public function test_index_returns_full_calendar_dates_even_when_date_filter_is_applied(): void
    {
        $first = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Calendar first',
            'description' => null,
        ]);
        $first->forceFill([
            'created_at' => Carbon::parse('2026-02-10 10:00:00'),
            'updated_at' => Carbon::parse('2026-02-10 10:00:00'),
        ])->saveQuietly();

        $second = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Calendar second',
            'description' => null,
        ]);
        $second->forceFill([
            'created_at' => Carbon::parse('2026-02-16 12:00:00'),
            'updated_at' => Carbon::parse('2026-02-16 12:00:00'),
        ])->saveQuietly();

        $response = $this->getJson('/api/v1/series?date_from=2026-02-16&date_to=2026-02-16&per_page=1');
        $response->assertOk();
        $response->assertJsonPath('total', 1);

        $calendarDates = collect($response->json('calendar_dates'));
        $this->assertTrue($calendarDates->contains('2026-02-10'));
        $this->assertTrue($calendarDates->contains('2026-02-16'));
    }

    public function test_index_returns_taken_calendar_dates_when_taken_date_field_is_selected(): void
    {
        $first = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Taken calendar first',
            'description' => null,
        ]);
        $second = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Taken calendar second',
            'description' => null,
        ]);

        $firstPhoto = $first->photos()->create([
            'path' => 'photos/series/'.$first->id.'/first.jpg',
            'original_name' => 'first.jpg',
        ]);
        $firstPhoto->metadata()->create([
            'taken_at' => '2026-01-05 10:00:00',
        ]);

        $secondPhoto = $second->photos()->create([
            'path' => 'photos/series/'.$second->id.'/second.jpg',
            'original_name' => 'second.jpg',
        ]);
        $secondPhoto->metadata()->create([
            'taken_at' => '2026-02-16 12:30:00',
        ]);

        $response = $this->getJson('/api/v1/series?date_field=taken&date_from=2026-02-16&date_to=2026-02-16&per_page=1');
        $response->assertOk();
        $response->assertJsonPath('total', 1);

        $calendarDates = collect($response->json('calendar_dates'));
        $this->assertTrue($calendarDates->contains('2026-01-05'));
        $this->assertTrue($calendarDates->contains('2026-02-16'));
    }

    public function test_index_sorts_oldest_when_requested(): void
    {
        $older = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Older sort',
            'description' => null,
        ]);
        $older->forceFill([
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ])->saveQuietly();
        $newer = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Newer sort',
            'description' => null,
        ]);
        $newer->forceFill([
            'created_at' => now(),
            'updated_at' => now(),
        ])->saveQuietly();

        $response = $this->getJson('/api/v1/series?sort=old');
        $response->assertOk();
        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertSame([$older->id, $newer->id], $ids);
    }

    public function test_index_sorts_by_shooting_datetime_when_requested(): void
    {
        $firstTaken = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Taken first',
            'description' => null,
        ]);
        $secondTaken = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Taken second',
            'description' => null,
        ]);

        $photoFirst = $firstTaken->photos()->create([
            'path' => 'photos/series/'.$firstTaken->id.'/first.jpg',
            'original_name' => 'first.jpg',
        ]);
        $photoFirst->metadata()->create([
            'taken_at' => '2026-02-01 08:00:00',
        ]);

        $photoSecond = $secondTaken->photos()->create([
            'path' => 'photos/series/'.$secondTaken->id.'/second.jpg',
            'original_name' => 'second.jpg',
        ]);
        $photoSecond->metadata()->create([
            'taken_at' => '2026-02-10 09:30:00',
        ]);

        $response = $this->getJson('/api/v1/series?sort=taken_old');
        $response->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertSame([$firstTaken->id, $secondTaken->id], array_slice($ids, 0, 2));
    }

    public function test_index_supports_page_and_per_page_parameters(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            $series = Series::query()->create([
                'user_id' => $this->user->id,
                'title' => "Series {$i}",
                'description' => null,
            ]);
            $series->forceFill([
                'created_at' => now()->subMinutes($i),
                'updated_at' => now()->subMinutes($i),
            ])->saveQuietly();
        }

        $response = $this->getJson('/api/v1/series?per_page=2&page=2');
        $response->assertOk();
        $response->assertJsonPath('per_page', 2);
        $response->assertJsonPath('current_page', 2);
        $this->assertCount(1, $response->json('data'));
    }

    public function test_attach_tags_adds_series_tags_without_duplicates_and_normalizes_names(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Tagged series',
            'description' => 'Taggable',
        ]);

        $response = $this->postJson("/api/v1/series/{$series->id}/tags", [
            'tags' => ['Bird', ' bird ', 'night sky', 'Ворона серая'],
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.id', $series->id);

        $names = collect($response->json('data.tags'))
            ->pluck('name')
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['bird', 'nightSky', 'voronaSeraia'], $names);

        $this->assertDatabaseHas('series_tag', [
            'series_id' => $series->id,
            'tag_id' => Tag::query()->where('name', 'nightSky')->firstOrFail()->id,
        ]);
    }

    public function test_attach_tags_rejects_payload_without_valid_tag_names(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Tagged series',
            'description' => 'Taggable',
        ]);

        $response = $this->postJson("/api/v1/series/{$series->id}/tags", [
            'tags' => ['!!!', '@@@'],
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('message', 'At least one valid tag is required.');
        $this->assertDatabaseCount('tags', 0);
    }

    public function test_show_does_not_return_304_after_series_tags_attach(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Cache check',
            'description' => 'Tag timestamp',
        ]);

        $first = $this->getJson("/api/v1/series/{$series->id}");
        $first->assertOk();

        $ifModifiedSince = (string) $first->headers->get('Last-Modified');
        $this->assertNotSame('', $ifModifiedSince);

        $this->postJson("/api/v1/series/{$series->id}/tags", [
            'tags' => ['newTag'],
        ])->assertOk();

        $second = $this
            ->withHeader('If-Modified-Since', $ifModifiedSince)
            ->getJson("/api/v1/series/{$series->id}");

        $second->assertOk();
        $names = collect($second->json('data.tags'))->pluck('name')->all();
        $this->assertContains('newTag', $names);
    }

    public function test_detach_tag_removes_tag_from_series(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Tagged series',
            'description' => 'Taggable',
        ]);

        $first = Tag::query()->create(['name' => 'bird']);
        $second = Tag::query()->create(['name' => 'nature']);
        $series->tags()->attach([$first->id, $second->id]);

        $response = $this->deleteJson("/api/v1/series/{$series->id}/tags/{$first->id}");

        $response->assertOk();
        $names = collect($response->json('data.tags'))->pluck('name')->sort()->values()->all();
        $this->assertSame(['nature'], $names);

        $this->assertDatabaseMissing('series_tag', [
            'series_id' => $series->id,
            'tag_id' => $first->id,
        ]);
    }

    public function test_detach_tag_deletes_orphaned_tag_from_database(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Tagged series',
            'description' => 'Taggable',
        ]);

        $tag = Tag::query()->create(['name' => 'rareBird']);
        $series->tags()->attach($tag->id);

        $response = $this->deleteJson("/api/v1/series/{$series->id}/tags/{$tag->id}");

        $response->assertOk();
        $this->assertDatabaseMissing('tags', [
            'id' => $tag->id,
        ]);
    }

    public function test_detach_tag_keeps_tag_if_used_by_another_series(): void
    {
        $seriesA = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'A',
            'description' => 'A',
        ]);
        $seriesB = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'B',
            'description' => 'B',
        ]);

        $tag = Tag::query()->create(['name' => 'sharedTag']);
        $seriesA->tags()->attach($tag->id);
        $seriesB->tags()->attach($tag->id);

        $response = $this->deleteJson("/api/v1/series/{$seriesA->id}/tags/{$tag->id}");

        $response->assertOk();
        $this->assertDatabaseHas('tags', [
            'id' => $tag->id,
        ]);
        $this->assertDatabaseHas('series_tag', [
            'series_id' => $seriesB->id,
            'tag_id' => $tag->id,
        ]);
    }

    public function test_tag_suggest_returns_prefix_matches(): void
    {
        Tag::query()->create(['name' => 'greatCormorant']);
        Tag::query()->create(['name' => 'greatHeron']);
        Tag::query()->create(['name' => 'cormorant']);

        $response = $this->getJson('/api/v1/tags/suggest?q=great&limit=10');

        $response->assertOk();
        $names = collect($response->json('data'))->pluck('name')->all();
        $this->assertSame(['greatCormorant', 'greatHeron'], $names);
    }

    public function test_destroy_deletes_series_and_returns_no_content(): void
    {
        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'To delete',
            'description' => 'Will be removed',
        ]);

        $response = $this->deleteJson("/api/v1/series/{$series->id}");

        $response->assertNoContent();
        $this->assertDatabaseMissing('series', [
            'id' => $series->id,
        ]);
    }

    public function test_destroy_deletes_photo_files_from_storage(): void
    {
        config()->set('filesystems.default', 'local');
        Storage::fake('local');

        $series = Series::query()->create([
            'user_id' => $this->user->id,
            'title' => 'To delete with files',
            'description' => 'Cleanup test',
        ]);

        $photo = $series->photos()->create([
            'path' => 'photos/series/'.$series->id.'/cleanup.jpg',
            'original_name' => 'cleanup.jpg',
        ]);

        Storage::disk('local')->put($photo->path, 'content');
        Storage::disk('local')->assertExists($photo->path);

        $response = $this->deleteJson("/api/v1/series/{$series->id}");

        $response->assertNoContent();
        Storage::disk('local')->assertMissing($photo->path);
    }

    public function test_user_cannot_view_foreign_series(): void
    {
        $foreignUser = User::factory()->create();
        $foreignSeries = Series::query()->create([
            'user_id' => $foreignUser->id,
            'title' => 'Foreign',
            'description' => 'Foreign',
        ]);

        $response = $this->getJson("/api/v1/series/{$foreignSeries->id}");

        $response->assertForbidden();
    }

    public function test_user_can_view_foreign_public_series(): void
    {
        $foreignUser = User::factory()->create();
        $foreignSeries = Series::query()->create([
            'user_id' => $foreignUser->id,
            'title' => 'Foreign public',
            'description' => 'Foreign',
            'is_public' => true,
        ]);

        $response = $this->getJson("/api/v1/series/{$foreignSeries->id}");

        $response->assertOk();
        $response->assertJsonPath('data.id', $foreignSeries->id);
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
