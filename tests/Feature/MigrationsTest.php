<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The production database was created by older migrations with different file names. Laravel therefore
 * considers some migrations "pending" although their tables already exist. Those migrations must only
 * add what is missing and never fail or touch existing data.
 */
class MigrationsTest extends TestCase
{
    use RefreshDatabase;

    private const LEGACY = [
        '0001_01_01_000000_create_users_table',
        '0001_01_01_000002_create_jobs_table',
        '0001_01_01_000003_add_two_factor_columns_to_users_table',
        '0001_01_01_000004_create_personal_access_tokens_table',
    ];

    private function forgetLegacyRecords(): void
    {
        DB::table('migrations')->whereIn('migration', self::LEGACY)->delete();
    }

    public function test_running_pending_legacy_migrations_on_an_existing_schema_succeeds_and_keeps_data(): void
    {
        DB::table('users')->insert([
            'name' => 'Bestand', 'email' => 'bestand@example.com', 'password' => 'x',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->forgetLegacyRecords();

        $this->artisan('migrate')->assertSuccessful();

        $this->assertSame(1, DB::table('users')->where('email', 'bestand@example.com')->count());
        $this->assertSame(
            count(self::LEGACY),
            DB::table('migrations')->whereIn('migration', self::LEGACY)->count()
        );
    }

    public function test_missing_tables_are_added_while_existing_ones_stay_untouched(): void
    {
        DB::table('users')->insert([
            'name' => 'Bestand', 'email' => 'bestand@example.com', 'password' => 'x',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // Production state: no jobs/job_batches/password_reset_tokens yet.
        Schema::drop('jobs');
        Schema::drop('job_batches');
        Schema::drop('password_reset_tokens');
        $this->forgetLegacyRecords();

        $this->artisan('migrate')->assertSuccessful();

        foreach (['jobs', 'job_batches', 'password_reset_tokens', 'failed_jobs', 'sessions', 'personal_access_tokens'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabelle $table fehlt");
        }
        $this->assertSame(1, DB::table('users')->count());
    }

    public function test_two_factor_columns_are_not_added_twice(): void
    {
        $this->assertTrue(Schema::hasColumns('users', ['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']));
        $this->forgetLegacyRecords();

        $this->artisan('migrate')->assertSuccessful();

        $this->assertSame(1, collect(Schema::getColumnListing('users'))->filter(fn ($c) => $c === 'two_factor_secret')->count());
    }

    public function test_new_statistics_tables_are_created_by_a_normal_migration(): void
    {
        Schema::drop('sermon_plays');
        Schema::drop('page_views');
        DB::table('migrations')->where('migration', 'like', '%create_page_views_table')->delete();

        Artisan::call('migrate');

        $this->assertTrue(Schema::hasTable('page_views'));
        $this->assertTrue(Schema::hasTable('sermon_plays'));
    }

    public function test_running_migrate_twice_does_nothing(): void
    {
        $this->artisan('migrate')->expectsOutputToContain('Nothing to migrate')->assertSuccessful();
    }
}
