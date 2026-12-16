<?php

namespace Tests\Feature;

use App\Jobs\ProcessSeries;
use App\Models\Series;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use UnexpectedValueException;

class SeriesModerationApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('vision.enabled', false);
    }

    public function test_store_public_series_goes_to_pending_moderation(): void
    {
        Queue::fake();
        Storage::fake('local');
        config()->set('filesystems.default', 'local');

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->post('/api/v1/series', [
            'title' => 'Needs moderation',
            'is_public' => true,
            'photos' => [$this->fakeImage('one.jpg')],
        ]);

        $response->assertCreated();
        $response->assertJsonPath('publication_status', Series::PUBLICATION_PENDING_MODERATION);
        $response->assertJsonPath('moderation_status', Series::MODERATION_PENDING);

        $this->assertDatabaseHas('series', [
            'title' => 'Needs moderation',
            'is_public' => 0,
            'publication_status' => Series::PUBLICATION_PENDING_MODERATION,
            'moderation_status' => Series::MODERATION_PENDING,
        ]);

        Queue::assertPushed(ProcessSeries::class, 1);
    }

    public function test_public_endpoints_exclude_pending_series(): void
    {
        $author = User::factory()->create();

        Series::query()->create([
            'user_id' => $author->id,
            'title' => 'Published',
            'is_public' => true,
            'publication_status' => Series::PUBLICATION_PUBLISHED,
            'moderation_status' => Series::MODERATION_APPROVED,
        ]);

        $pending = Series::query()->create([
            'user_id' => $author->id,
            'title' => 'Pending',
            'is_public' => false,
            'publication_status' => Series::PUBLICATION_PENDING_MODERATION,
            'moderation_status' => Series::MODERATION_PENDING,
        ]);

        $index = $this->getJson('/api/v1/public/series');
        $index->assertOk();

        $titles = collect($index->json('data'))->pluck('title')->all();
        $this->assertContains('Published', $titles);
        $this->assertNotContains('Pending', $titles);

        $show = $this->getJson("/api/v1/public/series/{$pending->slug}");
        $show->assertNotFound();
    }

    public function test_admin_can_publish_pending_series_without_additional_checks(): void
    {
        $admin = User::factory()->create();
        Role::query()->firstOrCreate(['name' => 'moderator']);
        $admin->assignRole('moderator');

        $author = User::factory()->create();
        $series = Series::query()->create([
            'user_id' => $author->id,
            'title' => 'Pending publish',
            'is_public' => false,
            'publication_status' => Series::PUBLICATION_PENDING_MODERATION,
            'moderation_status' => Series::MODERATION_PENDING,
        ]);

        Sanctum::actingAs($admin);

        $list = $this->getJson('/api/v1/admin/series');
        $list->assertOk();
        $list->assertJsonPath('data.0.id', $series->id);

        $publish = $this->postJson("/api/v1/admin/series/{$series->slug}/publish", [
            'reason' => 'Approved manually',
        ]);

        $publish->assertOk();
        $publish->assertJsonPath('data.publication_status', Series::PUBLICATION_PUBLISHED);
        $publish->assertJsonPath('data.moderation_status', Series::MODERATION_MANUAL_APPROVED);
        $publish->assertJsonPath('data.is_public', true);

        $this->assertDatabaseHas('series', [
            'id' => $series->id,
            'publication_status' => Series::PUBLICATION_PUBLISHED,
            'moderation_status' => Series::MODERATION_MANUAL_APPROVED,
            'is_public' => 1,
            'moderated_by' => $admin->id,
        ]);
    }

    public function test_admin_series_list_returns_all_public_user_fields_without_sensitive_values(): void
    {
        $admin = User::factory()->create();
        Role::query()->firstOrCreate(['name' => 'moderator']);
        $admin->assignRole('moderator');

        $author = User::factory()->create([
            'journal_title' => 'My Journal',
            'locale' => 'en',
            'email_verified_at' => now(),
        ]);

        $series = Series::query()->create([
            'user_id' => $author->id,
            'title' => 'Pending with author payload',
            'is_public' => false,
            'publication_status' => Series::PUBLICATION_PENDING_MODERATION,
            'moderation_status' => Series::MODERATION_PENDING,
        ]);

        Sanctum::actingAs($admin);

        $list = $this->getJson('/api/v1/admin/series');
        $list->assertOk();
        $list->assertJsonPath('data.0.id', $series->id);
        $list->assertJsonPath('data.0.user.id', $author->id);
        $list->assertJsonPath('data.0.user.email', $author->email);
        $list->assertJsonPath('data.0.user.journal_title', 'My Journal');
        $list->assertJsonPath('data.0.user.locale', 'en');
        $list->assertJsonPath('data.0.user.email_verified_at', $author->email_verified_at?->toJSON());
        $list->assertJsonMissingPath('data.0.user.password');
        $list->assertJsonMissingPath('data.0.user.remember_token');
    }

    public function test_admin_can_publish_rejected_series_without_additional_checks(): void
    {
        $admin = User::factory()->create();
        Role::query()->firstOrCreate(['name' => 'moderator']);
        $admin->assignRole('moderator');

        $author = User::factory()->create();
        $series = Series::query()->create([
            'user_id' => $author->id,
            'title' => 'Rejected publish',
            'is_public' => false,
            'publication_status' => Series::PUBLICATION_REJECTED,
            'moderation_status' => Series::MODERATION_REJECTED,
            'moderation_reason' => 'Detected risky labels',
            'moderation_labels' => ['nudity'],
        ]);

        Sanctum::actingAs($admin);

        $publish = $this->postJson("/api/v1/admin/series/{$series->slug}/publish", [
            'reason' => 'Approved manually after review',
        ]);

        $publish->assertOk();
        $publish->assertJsonPath('data.publication_status', Series::PUBLICATION_PUBLISHED);
        $publish->assertJsonPath('data.moderation_status', Series::MODERATION_MANUAL_APPROVED);
        $publish->assertJsonPath('data.is_public', true);
        $publish->assertJsonPath('data.moderation_reason', 'Approved manually after review');

        $this->assertDatabaseHas('series', [
            'id' => $series->id,
            'publication_status' => Series::PUBLICATION_PUBLISHED,
            'moderation_status' => Series::MODERATION_MANUAL_APPROVED,
            'is_public' => 1,
            'moderated_by' => $admin->id,
            'moderation_reason' => 'Approved manually after review',
        ]);
    }

    public function test_non_admin_cannot_use_admin_moderation_endpoints(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $series = Series::query()->create([
            'user_id' => $user->id,
            'title' => 'Draft',
            'is_public' => false,
            'publication_status' => Series::PUBLICATION_PENDING_MODERATION,
            'moderation_status' => Series::MODERATION_PENDING,
        ]);

        $this->getJson('/api/v1/admin/series')->assertForbidden();
        $this->postJson("/api/v1/admin/series/{$series->slug}/publish")->assertForbidden();
    }

    private function pending(int $count = 1): Series
    {
        Queue::fake();
        Storage::fake('local');
        config(['filesystems.default' => 'local', 'vision.enabled' => true, 'vision.url' => 'http://vision/tag']);
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $series = Series::create(['user_id' => $user->id, 'title' => 'Review']);
        $series->requestModeration();
        $series->save();
        for ($i = 1; $i <= $count; $i++) {
            $path = "$i.jpg";
            Storage::disk('local')->put($path, $path);
            $series->photos()->create(['path' => $path, 'original_name' => $path]);
        }

        return $series;
    }

    private function prediction(float $score): array
    {
        $scores = array_fill_keys(config('moderation.labels'), 0);
        $scores['sexual/act'] = $score;
        $scores['violence/weapons'] = 1;

        return ['tags' => ['bird'], 'scores' => ['bird' => 0.99], 'moderation' => [
            'model' => config('moderation.model'), 'version' => config('moderation.revision'), 'scores' => $scores,
        ]];
    }

    public function test_last_photo_blocks_and_deleting_it_reuses_remaining_results(): void
    {
        $series = $this->pending(25);
        Http::fake(['*/tag' => Http::sequence()->push($this->prediction(0))->push($this->prediction(1))]);
        for ($i = 2; $i <= 24; $i++) {
            Storage::disk('local')->put("$i.jpg", '1.jpg');
        }
        (new ProcessSeries($series->id, 0, false))->handle();
        $this->assertSame('pending_moderation', $series->refresh()->publication_status);
        Queue::assertPushed(ProcessSeries::class, fn ($job) => $job->cursor === 24);
        $next = Queue::pushed(ProcessSeries::class)->first();
        unserialize(serialize($next))->handle();
        $this->assertSame(['sexual/act'], $series->refresh()->moderation_labels);
        $this->assertFalse($series->isPublished());
        $this->getJson("/api/v1/series/{$series->id}?include_photos=1&photos_limit=1")
            ->assertOk()->assertJsonPath('data.blocked_photos.0.id', 25);
        $this->assertNotContains('sexual/act', $series->tags()->pluck('name'));
        $this->deleteJson("/api/v1/series/{$series->id}/photos/25")->assertSuccessful();
        $this->assertDatabaseMissing('photo_moderations', ['photo_id' => 25]);
        (new ProcessSeries($series->id, 1, false))->handle();
        $this->assertTrue($series->refresh()->isPublished());
        Http::assertSentCount(2);
    }

    public function test_owner_can_remove_all_rejected_photos_once_across_preview_pages(): void
    {
        $series = $this->pending(4);
        Http::fake(['*/tag' => Http::sequence()->push($this->prediction(1))->push($this->prediction(0))
            ->push($this->prediction(1))->push($this->prediction(0))]);
        foreach ($series->photos as $photo) {
            $photo->update(['preview_path' => "preview-$photo->id.jpg", 'sort_order' => $photo->id]);
            Storage::disk('local')->put($photo->preview_path, $photo->path);
        }
        (new ProcessSeries($series->id, 0, false))->handle();
        $series->photos[2]->moderation->update(['manual_status' => 'approved']);
        $series->photos[3]->moderation->update(['manual_status' => 'rejected']);

        $url = "/api/v1/series/{$series->id}";
        $blocked = $this->getJson("$url?include_photos=1&photos_limit=1")->assertOk()->json('data.blocked_photos');
        $this->assertSame([1, 4], array_column($blocked, 'id'));
        foreach ($blocked as $photo) {
            $this->assertStringContainsString("preview-{$photo['id']}.jpg", $photo['preview_url']);
            $this->assertArrayNotHasKey('path', $photo);
            $this->assertArrayNotHasKey('scores', $photo['review']);
            $this->assertSame($photo['id'] === 1 ? ['sexual/act'] : ['manual'], $photo['review']['reasons']);
        }

        $endpoint = "$url/photos/rejected";
        $this->deleteJson($endpoint, ['photo_ids' => [1, 3]])->assertConflict();
        $this->deleteJson($endpoint, ['photo_ids' => [1]])->assertConflict();
        $this->assertSame(4, $series->photos()->count());
        Queue::assertNotPushed(ProcessSeries::class);

        $this->deleteJson($endpoint, ['photo_ids' => [4, 1]])->assertNoContent();
        $this->assertSame([2, 3], $series->photos()->orderBy('id')->pluck('id')->all());
        Storage::disk('local')->assertMissing(['1.jpg', '4.jpg', 'preview-1.jpg', 'preview-4.jpg']);
        Storage::disk('local')->assertExists(['2.jpg', '3.jpg', 'preview-2.jpg', 'preview-3.jpg']);
        $this->assertDatabaseCount('photo_moderations', 2);
        Queue::assertPushed(ProcessSeries::class, 1);
        (new ProcessSeries($series->id, 1, false))->handle();
        $this->assertTrue($series->refresh()->isPublished());
        Http::assertSentCount(4);
    }

    public function test_only_owner_can_delete_rejected_photos_and_empty_series_becomes_draft(): void
    {
        $series = $this->pending(2);
        Http::fake(['*/tag' => Http::response($this->prediction(1))]);
        (new ProcessSeries($series->id, 0, false))->handle();
        $endpoint = "/api/v1/series/{$series->id}/photos/rejected";
        $payload = ['photo_ids' => [1, 2]];
        $moderator = User::factory()->create();
        Role::firstOrCreate(['name' => 'moderator', 'guard_name' => 'web']);
        $moderator->assignRole('moderator');
        Sanctum::actingAs($moderator);
        $this->deleteJson($endpoint, $payload)->assertForbidden();
        Sanctum::actingAs($series->user);
        $this->deleteJson($endpoint, ['photo_ids' => []])->assertUnprocessable();
        $this->deleteJson($endpoint, $payload)->assertNoContent();
        $this->assertSame('draft', $series->refresh()->publication_status);
        $this->assertSame(0, $series->photos()->count());
    }

    public function test_changes_to_thresholds_reuse_predictions_and_stale_jobs_cannot_publish(): void
    {
        $series = $this->pending();
        Http::fake(['*/tag' => Http::response($this->prediction(0.8))]);
        (new ProcessSeries($series->id, 0, false))->handle();
        $this->assertTrue($series->refresh()->isPublished());
        config(['moderation.thresholds' => ['sexual/act' => 0.8]]);
        $this->artisan('moderation:recheck', ['series' => $series->slug])->assertSuccessful();
        (new ProcessSeries($series->id, 0, false))->handle();
        $this->assertSame('rejected', $series->refresh()->publication_status);
        $this->post("/api/v1/series/{$series->id}/photos", [
            'photos' => [$this->fakeImage('extra.jpg')], 'defer_post_upload_jobs' => 1,
        ])->assertCreated();
        (new ProcessSeries($series->id, 0, false))->handle();
        $this->assertSame('pending_moderation', $series->refresh()->publication_status);
        Http::assertSentCount(1);
    }

    public function test_moderator_can_review_rejections_inside_and_outside_the_grid(): void
    {
        $series = $this->pending(2);
        $series->photos[0]->update(['sort_order' => 1]);
        Http::fake(['*/tag' => Http::response($this->prediction(1))]);
        (new ProcessSeries($series->id, 0, false))->handle();

        $moderator = User::factory()->create();
        $moderator->assignRole(Role::firstOrCreate(['name' => 'moderator', 'guard_name' => 'web']));
        Sanctum::actingAs($moderator);
        $url = "/api/v1/series/{$series->slug}?include_photos=1&photos_limit=1";
        $response = $this->getJson($url)->assertOk()->assertJsonCount(1, 'data.photos')
            ->assertJsonPath('data.photos.0.id', 1)
            ->assertJsonMissingPath('data.photos.0.review.scores')
            ->assertJsonCount(2, 'data.blocked_photos');
        foreach ($response->json('data.blocked_photos') as $photo) {
            $this->assertSame('rejected', $photo['review']['status']);
            $this->assertSame(1, $photo['review']['scores']['sexual/act']);
            $this->patchJson("/api/v1/admin/series/{$series->slug}/photos/{$photo['id']}/moderation", [
                'status' => 'approved',
            ])->assertOk();
        }
        $this->assertTrue($series->refresh()->isPublished());
        $this->getJson($url)->assertOk()->assertJsonMissingPath('data.blocked_photos')
            ->assertJsonMissingPath('data.photos.0.review.scores');
    }

    public function test_manual_photo_decisions_are_private_and_series_rejection_survives_reprocessing(): void
    {
        $series = $this->pending();
        Http::fake(['*/tag' => Http::response($this->prediction(1))]);
        $job = new ProcessSeries($series->id, 0, false);
        $job->handle();
        $url = "/api/v1/series/{$series->slug}?include_photos=1";
        $admin = "/api/v1/admin/series/{$series->slug}";
        $endpoint = "$admin/photos/1/moderation";
        $this->getJson($url)->assertOk()->assertJsonPath('data.photos.0.review.reasons', ['sexual/act'])
            ->assertJsonMissingPath('data.photos.0.review.scores')->assertJsonMissingPath('data.photos.0.moderation');
        $this->patchJson($endpoint, ['status' => 'approved'])->assertForbidden();
        $moderator = User::factory()->create();
        Role::firstOrCreate(['name' => 'moderator', 'guard_name' => 'web']);
        $moderator->assignRole('moderator');
        Sanctum::actingAs($moderator);
        $this->getJson($url)->assertOk()
            ->assertJsonMissingPath('data.photos.0.review.scores')
            ->assertJsonPath('data.blocked_photos.0.review.scores.sexual/act', 1);
        $this->patchJson("$admin/photos/999/moderation", ['status' => 'approved'])->assertNotFound();
        $this->patchJson($endpoint, ['status' => 'approved'])->assertOk();
        $this->assertTrue($series->refresh()->isPublished());
        $this->assertDatabaseHas('photo_moderations', ['status' => 'rejected', 'manual_status' => 'approved']);
        Sanctum::actingAs(User::factory()->create());
        $this->getJson($url)->assertOk()->assertJsonMissingPath('data.photos.0.review')->assertJsonMissingPath('data.blocked_photos');
        $this->getJson("/api/v1/public/series/{$series->slug}")->assertOk()->assertJsonMissingPath('data.photos.0.review');
        Sanctum::actingAs($moderator);
        $this->patchJson($endpoint, ['status' => 'rejected'])->assertOk();
        $this->assertFalse($series->refresh()->isPublished());
        $this->postJson("$admin/reject")->assertOk();
        $this->patchJson($endpoint, ['status' => 'approved'])->assertOk();
        $job->handle();
        $this->assertTrue($series->refresh()->manuallyRejected());
        $this->assertFalse($series->isPublished());
    }

    public function test_adding_a_deferred_batch_hides_a_published_series_immediately(): void
    {
        $series = $this->pending();
        Http::fake(['*/tag' => Http::response($this->prediction(0))]);
        (new ProcessSeries($series->id, 0, false))->handle();
        $this->assertTrue($series->refresh()->isPublished());
        $this->post("/api/v1/series/{$series->id}/photos", [
            'photos' => [$this->fakeImage('new.jpg')], 'defer_post_upload_jobs' => 1,
        ])->assertCreated();
        $this->getJson("/api/v1/public/series/{$series->slug}")->assertNotFound();
        $this->assertSame('pending_moderation', $series->refresh()->publication_status);
        Queue::assertPushed(ProcessSeries::class, fn ($job) => $job->revision === 1 && $job->delay === 120);

        // No final upload request arrives. The delayed job must complete the series.
        Queue::pushed(ProcessSeries::class)->first()->handle();
        Queue::pushed(ProcessSeries::class)->last()->handle();
        $this->assertTrue($series->refresh()->isPublished());
        $this->assertDatabaseCount('photo_moderations', 2);
    }

    public function test_disabled_vision_returns_pending_series_to_draft_without_publishing(): void
    {
        $series = $this->pending();
        config(['vision.enabled' => false]);
        (new ProcessSeries($series->id, 0, false))->handle();
        $this->assertSame('draft', $series->refresh()->publication_status);
        $this->assertFalse($series->is_public);
        $this->getJson("/api/v1/series/{$series->id}?include_photos=1")
            ->assertOk()->assertJsonPath('data.moderation_reason', 'moderation_unavailable');
    }

    public function test_preview_survives_failed_inference_and_stale_failure_is_ignored(): void
    {
        $series = $this->pending();
        config(['photo_processing.preview_enabled' => true]);
        Storage::disk('local')->put('1.jpg', $this->fakeImage('one.png')->get());
        (new ProcessSeries($series->id))->handle();
        $preview = $series->photos()->first()->preview_path;
        Storage::disk('local')->assertExists($preview);
        $error = new \RuntimeException('offline');
        (new ProcessSeries($series->id, 1, false))->failed($error);
        $this->assertSame('pending_moderation', $series->refresh()->publication_status);
        Queue::pushed(ProcessSeries::class)->first()->failed($error);
        $this->assertSame('draft', $series->refresh()->publication_status);
        Storage::disk('local')->assertExists($preview);
    }

    public function test_jobs_serialized_before_upgrade_can_still_run(): void
    {
        $series = $this->pending();
        Http::fake(['*/tag' => Http::response($this->prediction(0))]);
        foreach ([ProcessSeries::class, \App\Jobs\ModerateSeriesContent::class, \App\Jobs\SyncSeriesAutoTags::class] as $class) {
            $job = unserialize(sprintf('O:%d:"%s":1:{s:8:"seriesId";i:%d;}', strlen($class), $class, $series->id));
            $this->assertSame($class === ProcessSeries::class, $job->upload);
            $job->handle();
        }
        $this->assertTrue($series->refresh()->isPublished());
        Http::assertSentCount(1);
    }

    public function test_wrong_model_never_creates_a_clean_result(): void
    {
        $series = $this->pending();
        $response = $this->prediction(0);
        $response['moderation']['version'] = 'wrong';
        Http::fake(['*/tag' => Http::response($response)]);
        try {
            (new ProcessSeries($series->id, 0, false))->handle();
            $this->fail('Invalid model accepted');
        } catch (UnexpectedValueException) {
            $this->assertDatabaseCount('photo_moderations', 0);
            $this->assertSame('pending_moderation', $series->refresh()->publication_status);
        }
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
