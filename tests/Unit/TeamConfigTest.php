<?php

namespace Tests\Unit;

use Tests\TestCase;

class TeamConfigTest extends TestCase
{
    public function test_every_member_has_all_required_fields(): void
    {
        foreach (config('team') as $slug => $member) {
            foreach (['name', 'role', 'imageUrl', 'lead', 'bio', 'phone', 'mail'] as $field) {
                $this->assertArrayHasKey($field, $member, "$slug: Feld $field fehlt");
            }
            $this->assertNotSame('', $member['name'], "$slug: Name ist leer");
        }
    }

    public function test_slug_matches_the_name_like_the_frontend_builds_it(): void
    {
        // Team.vue links to slugify(name): spaces -> "-", lowercase.
        foreach (config('team') as $slug => $member) {
            $this->assertSame(strtolower(str_replace(' ', '-', $member['name'])), $slug);
        }
    }

    public function test_every_portrait_file_exists_and_is_web_sized(): void
    {
        foreach (config('team') as $slug => $member) {
            $path = public_path(ltrim($member['imageUrl'], '/'));

            $this->assertFileExists($path, "$slug: Bild fehlt");
            $this->assertLessThan(1024 * 1024, filesize($path), "$slug: Bild ist größer als 1 MB");
            [$width, $height] = getimagesize($path);
            $this->assertSame($width, $height, "$slug: Portrait ist nicht quadratisch");
        }
    }

    public function test_contact_data_is_empty_or_valid(): void
    {
        foreach (config('team') as $slug => $member) {
            if ($member['mail'] !== '') {
                $this->assertNotFalse(filter_var($member['mail'], FILTER_VALIDATE_EMAIL), "$slug: ungültige E-Mail");
            }
            if ($member['phone'] !== '') {
                $this->assertMatchesRegularExpression('/^\+\d{8,15}$/', $member['phone'], "$slug: ungültige Telefonnummer");
            }
        }
    }

    public function test_names_are_unique(): void
    {
        $names = array_column(config('team'), 'name');

        $this->assertSame($names, array_values(array_unique($names)));
    }
}
