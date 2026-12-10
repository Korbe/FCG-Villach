<?php

namespace Tests\Feature;

use App\Models\Gallery;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GalleryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function login(): void
    {
        $this->actingAs(User::factory()->create());
    }

    private function upload(?UploadedFile $file = null)
    {
        return $this->post(route('dashboard.gallery.store'), [
            'photo' => $file ?? UploadedFile::fake()->image('foto.jpg', 1200, 900),
        ]);
    }

    private function photoIds(): array
    {
        return array_column(Gallery::current()->fresh()->photos(), 'id');
    }

    public function test_guests_cannot_see_or_change_the_gallery(): void
    {
        $this->get('/gallery')->assertRedirect('/login');
        $this->upload()->assertRedirect('/login');
        $this->put('/gallery/order', ['ids' => [1]])->assertRedirect('/login');
        $this->patch('/gallery/photos/1', ['caption' => 'x'])->assertRedirect('/login');
        $this->delete('/gallery/photos/1')->assertRedirect('/login');

        $this->assertDatabaseCount('media', 0);
    }

    public function test_the_admin_page_shows_photos_and_the_limit(): void
    {
        $this->login();

        $this->get(route('dashboard.gallery.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Gallery/Index')
                ->where('max', 20)
                ->where('photos', [])
            );
    }

    public function test_there_is_exactly_one_gallery(): void
    {
        $this->login();

        $this->upload();
        $this->upload();
        $this->get(route('dashboard.gallery.index'));

        $this->assertDatabaseCount('galleries', 1);
    }

    public function test_an_upload_creates_all_conversions_immediately(): void
    {
        $this->login();

        $this->upload(UploadedFile::fake()->image('gross.jpg', 3000, 2000))->assertSessionHasNoErrors()->assertRedirect();

        $media = Gallery::current()->getFirstMedia('photos');
        $this->assertTrue($media->hasGeneratedConversion('large'));
        $this->assertTrue($media->hasGeneratedConversion('thumb'));
        $this->assertTrue($media->hasGeneratedConversion('tile'));
        // The masonry version is not cropped: 3:2 stays 3:2.
        [$tileWidth, $tileHeight] = getimagesize($media->getPath('tile'));
        $this->assertSame(800, $tileWidth);
        $this->assertEqualsWithDelta(533, $tileHeight, 1);

        [$width, $height] = getimagesize($media->getPath('large'));
        $this->assertSame(1600, $width);
        $this->assertEqualsWithDelta(1067, $height, 1);
        $this->assertSame([800, 600], array_slice(getimagesize($media->getPath('thumb')), 0, 2));
    }

    public function test_the_original_file_name_is_not_exposed(): void
    {
        $this->login();

        $this->upload(UploadedFile::fake()->image('Max Mustermann privat.jpg'));

        $this->assertStringNotContainsStringIgnoringCase('mustermann', Gallery::current()->getFirstMedia('photos')->file_name);
    }

    public function test_at_most_twenty_photos_can_be_uploaded(): void
    {
        $this->login();

        foreach (range(1, 20) as $i) {
            $this->upload(UploadedFile::fake()->image("$i.jpg", 100, 80))->assertSessionHasNoErrors();
        }

        $this->upload()->assertSessionHasErrors('photo');

        $this->assertCount(20, $this->photoIds());
    }

    public function test_after_deleting_a_photo_a_new_one_fits_again(): void
    {
        $this->login();
        foreach (range(1, 20) as $i) {
            $this->upload(UploadedFile::fake()->image("$i.jpg", 100, 80));
        }

        $this->delete(route('dashboard.gallery.destroy', $this->photoIds()[0]));
        $this->upload()->assertSessionHasNoErrors();

        $this->assertCount(20, $this->photoIds());
    }

    #[DataProvider('invalidFiles')]
    public function test_invalid_files_are_rejected(string $kind): void
    {
        $this->login();

        $file = match ($kind) {
            'pdf' => UploadedFile::fake()->create('dokument.pdf', 100, 'application/pdf'),
            'gif' => UploadedFile::fake()->image('animation.gif'),
            'svg' => UploadedFile::fake()->createWithContent('bild.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            'too large' => UploadedFile::fake()->image('riesig.jpg')->size(10241),
            'too wide' => UploadedFile::fake()->image('breit.jpg', 8001, 10),
            'fake image' => UploadedFile::fake()->createWithContent('foto.jpg', '<?php echo 1;'),
        };

        $this->upload($file)->assertSessionHasErrors('photo');

        $this->assertDatabaseCount('media', 0);
    }

    public static function invalidFiles(): array
    {
        return [['pdf'], ['gif'], ['svg'], ['too large'], ['too wide'], ['fake image']];
    }

    public function test_png_and_webp_are_accepted(): void
    {
        $this->login();

        $this->upload(UploadedFile::fake()->image('a.png'))->assertSessionHasNoErrors();
        $this->upload(UploadedFile::fake()->image('b.webp'))->assertSessionHasNoErrors();

        $this->assertCount(2, $this->photoIds());
    }

    public function test_a_caption_can_be_set_and_cleared(): void
    {
        $this->login();
        $this->upload();
        [$id] = $this->photoIds();

        $this->patch(route('dashboard.gallery.update', $id), ['caption' => '  Sommerfest  '])->assertSessionHasNoErrors();
        $this->assertSame('Sommerfest', Gallery::current()->fresh()->photos()[0]['caption']);

        $this->patch(route('dashboard.gallery.update', $id), ['caption' => ''])->assertSessionHasNoErrors();
        $this->assertSame('', Gallery::current()->fresh()->photos()[0]['caption']);
    }

    public function test_a_caption_is_limited_to_one_hundred_characters(): void
    {
        $this->login();
        $this->upload();

        $this->patch(route('dashboard.gallery.update', $this->photoIds()[0]), ['caption' => str_repeat('a', 101)])
            ->assertSessionHasErrors('caption');
    }

    public function test_photos_can_be_reordered(): void
    {
        $this->login();
        foreach (range(1, 3) as $i) {
            $this->upload();
        }
        [$a, $b, $c] = $this->photoIds();

        $this->put(route('dashboard.gallery.order'), ['ids' => [$c, $a, $b]])->assertSessionHasNoErrors();

        $this->assertSame([$c, $a, $b], $this->photoIds());
        $this->get(route('public.home'))
            ->assertInertia(fn (Assert $page) => $page->where('gallery.0.id', $c)->where('gallery.2.id', $b));
    }

    public function test_an_incomplete_or_foreign_order_is_rejected(): void
    {
        $this->login();
        $this->upload();
        $this->upload();
        [$a, $b] = $this->photoIds();

        foreach ([[$a], [$a, 9999], [$a, $a], [$a, $b, 9999]] as $ids) {
            $this->put(route('dashboard.gallery.order'), ['ids' => $ids])->assertSessionHasErrors();
        }

        $this->assertSame([$a, $b], $this->photoIds());
    }

    public function test_deleting_a_photo_removes_its_files(): void
    {
        $this->login();
        $this->upload();
        $media = Gallery::current()->getFirstMedia('photos');
        $paths = [$media->getPathRelativeToRoot(), $media->getPathRelativeToRoot('thumb'), $media->getPathRelativeToRoot('large')];

        $this->delete(route('dashboard.gallery.destroy', $media->id))
            ->assertSessionHas('flash.banner', 'Foto gelöscht.');

        $this->assertDatabaseCount('media', 0);
        foreach ($paths as $path) {
            Storage::disk('public')->assertMissing($path);
        }
    }

    public function test_media_of_other_models_cannot_be_touched_through_the_gallery(): void
    {
        $this->login();
        $post = Post::factory()->create();
        $audio = $post->addMediaFromString('x')->usingFileName('predigt.mp3')->toMediaCollection('audio');

        $this->delete(route('dashboard.gallery.destroy', $audio->id))->assertNotFound();
        $this->patch(route('dashboard.gallery.update', $audio->id), ['caption' => 'gekapert'])->assertNotFound();
        $this->put(route('dashboard.gallery.order'), ['ids' => [$audio->id]])->assertSessionHasErrors('ids');

        $this->assertCount(1, $post->fresh()->getMedia('audio'));
        $this->assertNull($audio->fresh()->getCustomProperty('caption'));
    }

    public function test_the_start_page_gets_no_photos_and_creates_no_gallery_when_visited(): void
    {
        $this->get(route('public.home'))
            ->assertInertia(fn (Assert $page) => $page->where('gallery', []));

        $this->assertDatabaseCount('galleries', 0);
    }

    public function test_portrait_photos_stay_portrait_in_the_masonry_version(): void
    {
        $this->login();
        $this->upload(UploadedFile::fake()->image('hochkant.jpg', 900, 1600));

        [$width, $height] = getimagesize(Gallery::current()->getFirstMedia('photos')->getPath('tile'));

        $this->assertSame(1200, $height);
        $this->assertEqualsWithDelta(675, $width, 1);

        $photo = Gallery::current()->fresh()->photos()[0];
        $this->assertSame([$width, $height], [$photo['width'], $photo['height']]);
    }

    public function test_photos_without_a_masonry_version_fall_back_to_the_large_one(): void
    {
        $this->login();
        $this->upload();
        $media = Gallery::current()->getFirstMedia('photos');
        $media->markAsConversionNotGenerated('tile');

        $photo = Gallery::current()->fresh()->photos()[0];

        $this->assertSame($photo['large'], $photo['tile']);
    }

    public function test_the_start_page_gets_the_conversion_urls_and_captions(): void
    {
        $this->login();
        $this->upload();
        $this->patch(route('dashboard.gallery.update', $this->photoIds()[0]), ['caption' => 'Lobpreis']);

        $this->get(route('public.home'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('gallery', 1)
                ->where('gallery.0.caption', 'Lobpreis')
                ->where('gallery.0.thumb', fn ($url) => str_contains($url, 'conversions') && str_contains($url, 'thumb'))
                ->where('gallery.0.large', fn ($url) => str_contains($url, 'conversions') && str_contains($url, 'large'))
                ->where('gallery.0.tile', fn ($url) => str_contains($url, 'conversions') && str_contains($url, 'tile'))
            );
    }
}
