<?php

namespace Tests\Feature;

use App\Models\News;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('protectedPages')]
    public function test_guests_are_sent_to_the_login(string $path): void
    {
        $this->get($path)->assertRedirect('/login');
    }

    public static function protectedPages(): array
    {
        return [
            'dashboard' => ['/dashboard'],
            'predigten' => ['/posts'],
            'predigt anlegen' => ['/posts/create'],
            'news' => ['/news'],
            'news anlegen' => ['/news/create'],
            'galerie' => ['/gallery'],
        ];
    }

    public function test_guests_cannot_change_data(): void
    {
        $post = Post::factory()->create();
        $news = News::factory()->create();

        $this->post('/posts', ['title' => 'x', 'author' => 'y'])->assertRedirect('/login');
        $this->put("/posts/{$post->id}", ['title' => 'x', 'author' => 'y'])->assertRedirect('/login');
        $this->delete("/posts/{$post->id}")->assertRedirect('/login');
        $this->post('/news', [])->assertRedirect('/login');
        $this->delete("/news/{$news->id}")->assertRedirect('/login');

        $this->assertDatabaseHas('posts', ['id' => $post->id]);
        $this->assertDatabaseHas('news', ['id' => $news->id]);
    }

    public function test_logged_in_user_sees_the_admin_pages(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['/dashboard', '/posts', '/posts/create', '/news', '/news/create'] as $path) {
            $this->get($path)->assertOk();
        }
    }

    public function test_registration_is_disabled(): void
    {
        $this->get('/register')->assertNotFound();

        $this->post('/register', [
            'name' => 'Fremder',
            'email' => 'fremder@example.com',
            'password' => 'password-12345',
            'password_confirmation' => 'password-12345',
        ])->assertStatus(405);

        $this->assertDatabaseMissing('users', ['email' => 'fremder@example.com']);
    }

    public function test_login_is_rate_limited(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 5) as $attempt) {
            $this->post('/login', ['email' => $user->email, 'password' => 'falsch']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertStatus(429);
        $this->assertGuest();
    }
}
