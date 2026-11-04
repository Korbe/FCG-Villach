<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class PostManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAs(User::factory()->create());
    }

    public function test_index_separates_published_and_unpublished_sermons(): void
    {
        Post::factory()->create(['title' => 'Veröffentlicht', 'published_at' => now()->subDay()]);
        Post::factory()->create(['title' => 'Geplant', 'published_at' => now()->addDays(2)]);
        Post::factory()->create(['title' => 'Entwurf', 'published_at' => null]);

        $this->get(route('dashboard.posts.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Posts/Index')
                ->has('posts.data', 1)
                ->where('posts.data.0.title', 'Veröffentlicht')
                ->has('unpublished', 2)
            );
    }

    public function test_a_sermon_can_be_created_with_audio_and_photo(): void
    {
        $this->post(route('dashboard.posts.store'), [
            'title' => 'Sonntagspredigt',
            'author' => 'Christian Korbitsch',
            'published_at' => '2026-10-04 10:00:00',
            'audio' => UploadedFile::fake()->create('predigt.mp3', 500, 'audio/mpeg'),
            'photo' => UploadedFile::fake()->image('christian.jpg', 400, 400),
        ])->assertRedirect(route('dashboard.posts.index'))
            ->assertSessionHas('flash.banner', 'Predigt erstellt.');

        $post = Post::firstOrFail();
        $this->assertSame('Sonntagspredigt', $post->title);
        $this->assertCount(1, $post->getMedia('audio'));
        $this->assertCount(1, $post->getMedia('photo'));
        Storage::disk('public')->assertExists($post->getFirstMedia('audio')->getPathRelativeToRoot());
    }

    public function test_a_sermon_can_be_created_without_files_or_date(): void
    {
        $this->post(route('dashboard.posts.store'), ['title' => 'Entwurf', 'author' => 'Erika Korbitsch'])
            ->assertRedirect(route('dashboard.posts.index'));

        $this->assertDatabaseHas('posts', ['title' => 'Entwurf', 'published_at' => null]);
    }

    #[DataProvider('invalidInput')]
    public function test_invalid_sermon_data_is_rejected(array $input, string $field): void
    {
        $valid = ['title' => 'Titel', 'author' => 'Autor'];

        $this->post(route('dashboard.posts.store'), array_merge($valid, $input))
            ->assertSessionHasErrors($field);

        $this->assertDatabaseCount('posts', 0);
    }

    public static function invalidInput(): array
    {
        return [
            'titel fehlt' => [['title' => ''], 'title'],
            'titel zu lang' => [['title' => str_repeat('a', 51)], 'title'],
            'autor fehlt' => [['author' => ''], 'author'],
            'ungültiges datum' => [['published_at' => 'morgen früh'], 'published_at'],
        ];
    }

    public function test_uploads_with_wrong_type_or_size_are_rejected(): void
    {
        $this->post(route('dashboard.posts.store'), [
            'title' => 'Titel', 'author' => 'Autor',
            'photo' => UploadedFile::fake()->create('foto.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('photo');

        $this->post(route('dashboard.posts.store'), [
            'title' => 'Titel', 'author' => 'Autor',
            'photo' => UploadedFile::fake()->image('riesig.jpg')->size(3000),
        ])->assertSessionHasErrors('photo');

        $this->post(route('dashboard.posts.store'), [
            'title' => 'Titel', 'author' => 'Autor',
            'audio' => UploadedFile::fake()->create('dokument.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('audio');

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_edit_page_shows_the_sermon(): void
    {
        $post = Post::factory()->create(['title' => 'Bearbeiten', 'published_at' => '2026-10-04 10:00:00']);

        $this->get(route('dashboard.posts.edit', $post))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Posts/Edit')
                ->where('post.id', $post->id)
                ->where('post.title', 'Bearbeiten')
                ->where('post.published_at', '2026-10-04T10:00')
            );
    }

    public function test_a_sermon_can_be_updated(): void
    {
        $post = Post::factory()->create();

        $this->put(route('dashboard.posts.update', $post), [
            'title' => 'Neuer Titel', 'author' => 'Neuer Autor', 'published_at' => null,
        ])->assertRedirect(route('dashboard.posts.index'))
            ->assertSessionHas('flash.banner', 'Predigt aktualisiert.');

        $this->assertDatabaseHas('posts', ['id' => $post->id, 'title' => 'Neuer Titel', 'author' => 'Neuer Autor', 'published_at' => null]);
    }

    public function test_update_validates_input(): void
    {
        $post = Post::factory()->create(['title' => 'Unverändert']);

        $this->put(route('dashboard.posts.update', $post), ['title' => '', 'author' => ''])
            ->assertSessionHasErrors(['title', 'author']);

        $this->assertDatabaseHas('posts', ['id' => $post->id, 'title' => 'Unverändert']);
    }

    public function test_audio_can_be_replaced_and_removed(): void
    {
        $post = Post::factory()->create();

        $this->post(route('dashboard.posts.audio', $post), ['audio' => UploadedFile::fake()->create('eins.mp3', 100, 'audio/mpeg')])
            ->assertSessionHas('flash.banner', 'Aufnahme aktualisiert');
        $this->assertSame('eins.mp3', $post->fresh()->getFirstMedia('audio')->file_name);

        $this->post(route('dashboard.posts.audio', $post), ['audio' => UploadedFile::fake()->create('zwei.mp3', 100, 'audio/mpeg')]);
        $this->assertCount(1, $post->fresh()->getMedia('audio'));
        $this->assertSame('zwei.mp3', $post->fresh()->getFirstMedia('audio')->file_name);

        $this->post(route('dashboard.posts.audio', $post))
            ->assertSessionHas('flash.banner', 'Aufnahme gelöscht.');
        $this->assertCount(0, $post->fresh()->getMedia('audio'));
    }

    public function test_photo_can_be_replaced_and_removed(): void
    {
        $post = Post::factory()->create();

        $this->post(route('dashboard.posts.photo', $post), ['photo' => UploadedFile::fake()->image('eins.jpg')])
            ->assertSessionHas('flash.banner', 'Profilfoto aktualisiert');
        $this->assertCount(1, $post->fresh()->getMedia('photo'));

        $this->post(route('dashboard.posts.photo', $post))
            ->assertSessionHas('flash.banner', 'Profilfoto gelöscht.');
        $this->assertCount(0, $post->fresh()->getMedia('photo'));
    }

    public function test_deleting_a_sermon_removes_its_files(): void
    {
        $post = Post::factory()->create();
        $post->addMedia(UploadedFile::fake()->create('predigt.mp3', 100, 'audio/mpeg'))->toMediaCollection('audio');
        $post->addMedia(UploadedFile::fake()->image('foto.jpg'))->toMediaCollection('photo');
        $path = $post->getFirstMedia('audio')->getPathRelativeToRoot();

        $this->delete(route('dashboard.posts.destroy', $post))
            ->assertRedirect(route('dashboard.posts.index'))
            ->assertSessionHas('flash.banner', 'Predigt gelöscht');

        $this->assertDatabaseMissing('posts', ['id' => $post->id]);
        $this->assertDatabaseCount('media', 0);
        Storage::disk('public')->assertMissing($path);
    }
}
