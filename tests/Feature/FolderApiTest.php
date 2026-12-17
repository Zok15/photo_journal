<?php

namespace Tests\Feature;

use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FolderApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        config()->set('filesystems.default', 'local');
        Storage::fake('local');
    }

    private function upload(): array
    {
        return ['title' => 'Trip', 'photos' => [UploadedFile::fake()->image('trip.jpg')]];
    }

    public function test_folders_filter_lists_and_keep_photos_when_deleted(): void
    {
        Sanctum::actingAs($user = User::factory()->create());
        $a = $this->postJson('/api/v1/folders', ['name' => 'A'])->assertCreated()->json('id');
        $b = $this->postJson('/api/v1/folders', ['name' => 'B'])->assertCreated()->json('id');
        $this->patchJson("/api/v1/folders/$b", ['name' => 'A'])->assertUnprocessable();
        $this->putJson('/api/v1/folders/order', ['folder_ids' => [$b, $a]])->assertNoContent();
        $id = $this->postJson('/api/v1/series', $this->upload() + ['folder_ids' => [$a]])->assertCreated()->json('id');
        $other = $user->series()->create(['title' => 'Trip 2']);
        $other->tags()->attach(Tag::create(['name' => 'bird']));
        $this->getJson("/api/v1/series?folder=$a&search=Trip")->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $id);
        $this->getJson("/api/v1/tags?folder=$a")->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/series?folder=$b")->assertJsonPath('calendar_dates', []);
        $this->getJson('/api/v1/series?folder=none&status_only=1')->assertJsonPath('data.0.id', $other->id);
        $this->putJson("/api/v1/series/$id/folders", ['folder_ids' => [$a, $b]])->assertNoContent();
        $this->putJson("/api/v1/series/$other->id/folders", ['folder_ids' => [$b]])->assertNoContent();
        $this->getJson("/api/v1/series/$id/folders")->assertJsonCount(2, 'folder_ids');
        $this->getJson('/api/v1/folders')->assertJsonPath('data.0.id', $b)->assertJsonPath('data.0.series_count', 2)->assertJsonPath('unfiled_count', 0);
        $this->putJson("/api/v1/series/$id/folders", ['folder_ids' => [$a]])->assertNoContent();
        $this->deleteJson("/api/v1/folders/$a")->assertNoContent();
        $this->assertDatabaseHas('photos', ['series_id' => $id]);
        $this->getJson('/api/v1/series?folder=none')->assertJsonPath('data.0.id', $id);
    }

    public function test_only_owners_can_manage_memberships(): void
    {
        Sanctum::actingAs($user = User::factory()->create());
        $other = User::factory()->create();
        $a = $other->folders()->create(['name' => 'A'])->id;
        $b = $user->folders()->create(['name' => 'B'])->id;
        $id = $user->series()->create(['title' => 'Mine'])->id;
        $foreign = $other->series()->create(['title' => 'Their'])->id;
        $this->deleteJson("/api/v1/folders/$a")->assertNotFound();
        $this->putJson("/api/v1/series/$id/folders", ['folder_ids' => [$a]])->assertUnprocessable();
        $this->getJson("/api/v1/series/$foreign/folders")->assertNotFound();
        $this->putJson("/api/v1/series/$foreign/folders", ['folder_ids' => [$b]])->assertNotFound();
        $this->assertDatabaseCount('folder_series', 0);
    }

    public function test_folder_slug_is_automatic_and_can_be_used_with_an_account_token(): void
    {
        $user = User::factory()->create();
        $this->withToken($user->createToken('account')->plainTextToken);
        $folder = $this->postJson('/api/v1/folders', ['name' => 'Мой Телефон'])->assertCreated()->json();
        $slug = 'moi-telefon-'.$folder['id'];
        $this->assertSame($slug, $folder['slug']);
        $this->getJson('/api/v1/import/folders')->assertJsonPath('0.slug', $slug);
        $this->getJson('/api/v1/import-keys')->assertExactJson([]);
        $foreign = User::factory()->create()->folders()->create(['name' => 'Other']);
        $this->postJson('/api/v1/import/series', $this->upload() + ['folder_key' => $foreign->slug])->assertNotFound();
        $this->postJson('/api/v1/import/series', $this->upload() + ['folder_key' => $slug, 'folder_id' => $folder['id']])->assertUnprocessable();
        $id = $this->postJson('/api/v1/import/series', $this->upload() + ['folder_key' => $slug, 'external_id' => 'first'])
            ->assertCreated()->assertJsonPath('folder_id', $folder['id'])->json('id');
        $this->assertDatabaseHas('folder_series', ['folder_id' => $folder['id'], 'series_id' => $id]);
        $this->patchJson('/api/v1/folders/'.$folder['id'], ['name' => 'Test'])->assertJsonPath('slug', 'test-'.$folder['id']);
        $this->postJson('/api/v1/import/series', $this->upload() + ['folder_key' => $slug])->assertNotFound();
        $this->withToken($slug)->getJson('/api/v1/import/folders')->assertUnauthorized();
    }

    public function test_imports_ignore_publication_requests_with_or_without_folder_while_journal_can_publish(): void
    {
        $user = User::factory()->create();
        $folder = $user->folders()->create(['name' => 'Test']);
        $this->withToken($user->createToken('account')->plainTextToken);

        foreach ([[], ['folder_key' => $folder->slug]] as $target) {
            $id = $this->postJson('/api/v1/import/series', $this->upload() + $target + ['is_public' => '1'])
                ->assertCreated()->assertJsonPath('publication_status', 'draft')->json('id');
            $this->assertDatabaseHas('series', [
                'id' => $id, 'is_public' => false, 'publication_requested_at' => null,
            ]);
        }

        $this->postJson('/api/v1/series', $this->upload() + ['is_public' => '1'])
            ->assertCreated()->assertJsonPath('publication_status', 'pending_moderation');
    }

    public function test_parameter_tokens_are_private_reusable_scoped_and_revocable(): void
    {
        $user = User::factory()->create();
        $folder = $user->folders()->create(['name' => 'North']);
        $other = $user->folders()->create(['name' => 'South']);
        $foreign = User::factory()->create()->folders()->create(['name' => 'Private']);
        $account = $user->createToken('account')->plainTextToken;
        $url = '/api/v1/import-keys/parameters';
        $this->withToken($account);
        $this->postJson($url, [])->assertUnprocessable();
        $this->postJson($url, ['folder_id' => $foreign->id])->assertUnprocessable();
        $target = ['folder_id' => $folder->id];
        $token = $this->postJson($url, $target)->assertCreated()->assertHeader('Cache-Control', 'no-store, private')->json('token');
        $this->postJson($url, $target)->assertOk()->assertJsonPath('token', $token);
        $otherToken = $this->postJson($url, ['folder_id' => $other->id])->assertCreated()->json('token');
        $unfiled = $this->postJson($url, ['folder_id' => null])->assertCreated()->json('token');
        $this->assertCount(3, array_unique([$token, $otherToken, $unfiled]));
        $key = $user->importKeys()->where('folder_id', $folder->id)->firstOrFail();
        $this->assertNotSame(explode('.', $token)[1], $key->getRawOriginal('secret'));
        $this->getJson('/api/v1/import-keys')->assertJsonCount(3)->assertJsonMissingPath('0.secret')
            ->assertJsonPath('0.unfiled_only', true)->assertDontSee(explode('.', $token)[1]);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/profile')->assertUnauthorized();
        $this->postJson($url, $target)->assertUnauthorized();
        $this->postJson('/api/v1/import/series', $this->upload() + ['folder_key' => $other->slug])->assertForbidden();
        $id = $this->postJson('/api/v1/import/series', $this->upload() + ['folder_key' => $folder->slug])
            ->assertCreated()->assertJsonPath('folder_id', $folder->id)->assertJsonPath('publication_status', 'draft')->json('id');
        $this->withToken($otherToken)->getJson("/api/v1/import/series/$id")->assertNotFound();
        $this->withToken($unfiled)->getJson('/api/v1/import/folders')->assertExactJson([]);
        $this->postJson('/api/v1/import/series', $this->upload() + $target)->assertForbidden();
        $this->postJson('/api/v1/import/series', $this->upload() + ['folder_key' => $folder->slug])->assertForbidden();
        $loose = $this->postJson('/api/v1/import/series', $this->upload())->assertCreated()->assertJsonPath('folder_id', null)->json('id');
        $folder->series()->attach($loose);
        $this->getJson("/api/v1/import/series/$loose")->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->withToken($account)->deleteJson('/api/v1/import-keys/'.$key->id)->assertNoContent();
        $this->assertNotSame($token, $this->postJson($url, $target)->assertCreated()->json('token'));
        $this->withToken($token)->getJson('/api/v1/import/folders')->assertUnauthorized();
    }

    public function test_scoped_import_is_idempotent_and_cannot_access_other_series_or_account(): void
    {
        $user = User::factory()->create();
        $folder = $user->folders()->create(['name' => 'Trips']);
        $other = $user->folders()->create(['name' => 'Other']);
        $existing = $user->series()->create(['title' => 'Existing']);
        $account = $user->createToken('account')->plainTextToken;
        $this->withToken($account);
        $token = $this->postJson('/api/v1/import-keys', ['name' => 'Mobile', 'folder_id' => $folder->id])->assertCreated()->json('token');
        $this->getJson('/api/v1/import-keys')->assertDontSee($token)->assertJsonMissingPath('0.digest');
        $this->getJson('/api/v1/import/folders')->assertOk()->assertJsonCount(2);
        $this->app['auth']->forgetGuards();
        $this->withToken($token);
        $this->getJson('/api/v1/profile')->assertUnauthorized();
        $this->getJson('/api/v1/import/folders')->assertOk()->assertJsonCount(1);
        $this->postJson('/api/v1/import/series', $this->upload() + ['folder_id' => $other->id])->assertForbidden();
        $this->getJson("/api/v1/import/series/$existing->id")->assertNotFound();
        $id = $this->postJson('/api/v1/import/series', $this->upload() + ['external_id' => '001'])
            ->assertCreated()->assertJsonPath('folder_id', $folder->id)->assertJsonPath('photos_created', 1)->assertJsonPath('publication_status', 'draft')->json('id');
        $this->postJson('/api/v1/import/series', $this->upload() + ['external_id' => '001'])
            ->assertOk()->assertJsonPath('id', $id)->assertJsonPath('replayed', true);
        $this->postJson("/api/v1/import/series/$id/photos", $this->upload())->assertCreated()->assertJsonPath('photos_count', 2);
        $this->getJson("/api/v1/import/series/$id")->assertOk()->assertJsonPath('photos_count', 2);
        $folder->series()->detach($id);
        $this->getJson("/api/v1/import/series/$id")->assertNotFound();
        $this->postJson('/api/v1/import/series', $this->upload() + ['external_id' => '001'])->assertNotFound();
        $folder->delete();
        $this->getJson('/api/v1/import/folders')->assertUnauthorized();
        $this->assertDatabaseCount('photos', 2);
    }

    public function test_import_key_uses_transliterated_name_and_requires_the_complete_token(): void
    {
        Sanctum::actingAs($user = User::factory()->create());
        $key = $this->postJson('/api/v1/import-keys', ['name' => 'Мой Телефон'])->assertCreated()->json();
        $slug = 'moi-telefon-'.$key['id'];
        $this->assertSame($slug, $key['slug']);
        $this->assertStringStartsWith($slug.'.', $key['token']);
        $this->getJson('/api/v1/import-keys')->assertJsonPath('0.slug', $slug);
        $secret = explode('.', $key['token'])[1];
        foreach ([$slug, $secret, 'other-1.'.$secret] as $invalid) {
            $this->withToken($invalid)->getJson('/api/v1/import/folders')->assertUnauthorized();
        }
        $this->withToken($key['token'])->getJson('/api/v1/import/folders')->assertOk();
        $user->importKeys()->create(['name' => 'Legacy', 'digest' => hash('sha256', 'pj_old')]);
        $this->withToken('pj_old')->getJson('/api/v1/import/folders')->assertOk();
    }

    public function test_unrestricted_key_can_target_only_owned_folders_and_be_revoked(): void
    {
        $user = User::factory()->create();
        $folder = $user->folders()->create(['name' => 'Trips']);
        $foreign = User::factory()->create()->folders()->create(['name' => 'Trips']);
        $account = $user->createToken('account')->plainTextToken;
        $this->withToken($account);
        $this->postJson('/api/v1/import-keys', ['name' => 'Bad', 'folder_id' => $foreign->id])->assertUnprocessable();
        $key = $this->postJson('/api/v1/import-keys', ['name' => 'Laptop'])->assertCreated()->json();
        $this->withToken($key['token']);
        $this->postJson('/api/v1/import/series', $this->upload() + ['folder_ids' => [$folder->id]])->assertUnprocessable();
        $this->postJson('/api/v1/import/series', $this->upload() + ['folder_id' => $foreign->id])->assertUnprocessable();
        $this->postJson('/api/v1/import/series', $this->upload() + ['folder_id' => $folder->id, 'is_public' => 1])
            ->assertCreated()->assertJsonPath('folder_id', $folder->id)->assertJsonPath('publication_status', 'draft');
        $this->postJson('/api/v1/import/series', $this->upload())->assertCreated()->assertJsonPath('folder_id', null);
        $this->withToken($account)->deleteJson('/api/v1/import-keys/'.$key['id'])->assertNoContent();
        $this->withToken($key['token'])->getJson('/api/v1/import/folders')->assertUnauthorized();
        $this->assertDatabaseCount('series', 2);
    }
}
