<?php

namespace Tests\Feature;

use App\Models\News;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class NewsManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAs(User::factory()->create());
    }

    private function validInput(array $override = []): array
    {
        return array_merge([
            'title' => 'Gemeindefest',
            'description' => 'Wir feiern gemeinsam.',
            'title_image' => UploadedFile::fake()->image('titel.jpg', 800, 600),
            'support_image' => UploadedFile::fake()->image('zweit.jpg', 800, 600),
        ], $override);
    }

    public function test_index_lists_all_news_newest_first(): void
    {
        $this->travelTo(now()->subDay());
        News::factory()->create(['title' => 'Älter']);
        $this->travelBack();
        News::factory()->create(['title' => 'Neuer']);

        $this->get(route('dashboard.news.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('News/Index')
                ->has('news', 2)
                ->where('news.0.title', 'Neuer')
            );
    }

    public function test_news_can_be_created_with_both_images(): void
    {
        $this->post(route('dashboard.news.store'), $this->validInput())
            ->assertRedirect(route('dashboard.news.index'))
            ->assertSessionHas('success');

        $news = News::firstOrFail();
        $this->assertSame('Gemeindefest', $news->title);
        $this->assertCount(1, $news->getMedia('title_image'));
        $this->assertCount(1, $news->getMedia('support_image'));
    }

    #[DataProvider('invalidInput')]
    public function test_invalid_news_is_rejected(array $override, string $field): void
    {
        $this->post(route('dashboard.news.store'), $this->validInput($override))
            ->assertSessionHasErrors($field);

        $this->assertDatabaseCount('news', 0);
    }

    public static function invalidInput(): array
    {
        return [
            'titel fehlt' => [['title' => ''], 'title'],
            'titel zu lang' => [['title' => str_repeat('a', 76)], 'title'],
            'beschreibung fehlt' => [['description' => ''], 'description'],
            'beschreibung zu lang' => [['description' => str_repeat('a', 256)], 'description'],
            'titelbild fehlt' => [['title_image' => null], 'title_image'],
            'titelbild ist kein bild' => [['title_image' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], 'title_image'],
            'zweitbild fehlt' => [['support_image' => null], 'support_image'],
        ];
    }

    public function test_edit_page_loads_the_news_with_media(): void
    {
        $news = News::factory()->create(['title' => 'Bearbeiten']);

        $this->get(route('dashboard.news.edit', $news))
            ->assertInertia(fn (Assert $page) => $page
                ->component('News/EditCreate')
                ->where('news.title', 'Bearbeiten')
                ->has('news.media')
            );
    }

    public function test_news_can_be_updated_without_new_images(): void
    {
        $news = News::factory()->create();
        $news->addMedia(UploadedFile::fake()->image('alt.jpg'))->toMediaCollection('title_image');

        $this->put(route('dashboard.news.update', $news), ['title' => 'Neu', 'description' => 'Neuer Text'])
            ->assertRedirect(route('dashboard.news.index'));

        $news->refresh();
        $this->assertSame('Neu', $news->title);
        $this->assertSame('Neuer Text', $news->description);
        $this->assertSame('alt.jpg', $news->getFirstMedia('title_image')->file_name);
    }

    public function test_updating_an_image_replaces_the_old_one(): void
    {
        $news = News::factory()->create();
        $news->addMedia(UploadedFile::fake()->image('alt.jpg'))->toMediaCollection('title_image');

        $this->put(route('dashboard.news.update', $news), [
            'title' => $news->title,
            'description' => $news->description,
            'title_image' => UploadedFile::fake()->image('neu.jpg'),
        ]);

        $this->assertCount(1, $news->fresh()->getMedia('title_image'));
        $this->assertSame('neu.jpg', $news->fresh()->getFirstMedia('title_image')->file_name);
    }

    public function test_images_keep_their_role_after_replacing_the_title_image(): void
    {
        $news = News::factory()->create();
        $news->addMedia(UploadedFile::fake()->image('titel-alt.jpg'))->toMediaCollection('title_image');
        $news->addMedia(UploadedFile::fake()->image('zweit.jpg'))->toMediaCollection('support_image');

        $this->put(route('dashboard.news.update', $news), [
            'title' => $news->title,
            'description' => $news->description,
            'title_image' => UploadedFile::fake()->image('titel-neu.jpg'),
        ]);

        $this->get(route('dashboard.news.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('news.0.title_image_url', fn ($url) => str_contains($url, 'titel-neu'))
                ->where('news.0.support_image_url', fn ($url) => str_contains($url, 'zweit'))
            );

        $this->get(route('public.home'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('news.0.title_image_url', fn ($url) => str_contains($url, 'titel-neu'))
                ->where('news.0.support_image_url', fn ($url) => str_contains($url, 'zweit'))
            );
    }

    public function test_missing_images_are_null(): void
    {
        $news = News::factory()->create();

        $this->assertNull($news->title_image_url);
        $this->assertNull($news->support_image_url);
    }

    public function test_update_validates_input(): void
    {
        $news = News::factory()->create(['title' => 'Unverändert']);

        $this->put(route('dashboard.news.update', $news), ['title' => '', 'description' => ''])
            ->assertSessionHasErrors(['title', 'description']);

        $this->assertSame('Unverändert', $news->fresh()->title);
    }

    public function test_deleting_news_removes_its_images(): void
    {
        $news = News::factory()->create();
        $news->addMedia(UploadedFile::fake()->image('a.jpg'))->toMediaCollection('title_image');
        $news->addMedia(UploadedFile::fake()->image('b.jpg'))->toMediaCollection('support_image');

        $this->delete(route('dashboard.news.destroy', $news))
            ->assertRedirect(route('dashboard.news.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('news', ['id' => $news->id]);
        $this->assertDatabaseCount('media', 0);
    }
}
