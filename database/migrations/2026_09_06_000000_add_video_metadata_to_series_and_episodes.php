<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('series', function (Blueprint $table) {
            $table->string('video_title_template')->nullable();
            $table->text('video_description_template')->nullable();
        });

        Schema::table('episodes', function (Blueprint $table) {
            $table->string('video_title')->nullable();
            $table->text('video_description')->nullable();
            $table->string('youtube_video_id', 11)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('series', function (Blueprint $table) {
            $table->dropColumn(['video_title_template', 'video_description_template']);
        });

        Schema::table('episodes', function (Blueprint $table) {
            $table->dropColumn(['video_title', 'video_description', 'youtube_video_id']);
        });
    }
};
