<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TeamPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_team_member_has_a_detail_page(): void
    {
        foreach (config('team') as $slug => $member) {
            $this->get(route('public.about.team', $slug))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Public/TeamSingle')
                    ->where('person.name', $member['name'])
                    ->where('person.slug', $slug)
                );
        }
    }

    public function test_slug_lookup_is_case_insensitive(): void
    {
        $this->get('/about/Christian-Korbitsch')->assertOk();
    }

    public function test_unknown_team_member_returns_404(): void
    {
        $this->get('/about/niemand-bekanntes')->assertNotFound();
    }

    public function test_image_url_gets_a_content_hash_for_cache_busting(): void
    {
        $this->get(route('public.about.team', 'erika-korbitsch'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('person.imageUrl', fn ($url) => preg_match('#^/images/portraits/Erika-Korbitsch\.jpg\?v=[a-f0-9]{8}$#', $url) === 1)
            );
    }

    public function test_member_without_contact_data_still_renders(): void
    {
        $this->get(route('public.about.team', 'natania-tochukwu'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('person.phone', '')
                ->where('person.mail', '')
            );
    }
}
