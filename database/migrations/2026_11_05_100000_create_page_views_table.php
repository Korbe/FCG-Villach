<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('page_views', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->string('path', 191);
            $table->string('route', 60)->nullable();
            $table->string('device', 10);
            $table->string('browser', 30)->nullable();
            $table->string('os', 30)->nullable();
            $table->string('referrer', 120)->nullable();
            $table->string('visitor', 16);
            $table->timestamp('created_at')->nullable();

            $table->index('day');
            $table->index(['day', 'path']);
        });

        Schema::create('sermon_plays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->string('type', 10);
            $table->string('device', 10);
            $table->timestamp('created_at')->nullable();

            $table->index('day');
            $table->index(['post_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sermon_plays');
        Schema::dropIfExists('page_views');
    }
};
