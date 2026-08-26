<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('renders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('episode_id')->constrained()->cascadeOnDelete();
            $table->string('layout_slug');
            $table->string('source_hash', 64);
            $table->string('output_path')->nullable();
            $table->string('status')->default('pending');
            $table->text('error')->nullable();
            $table->timestamps();

            $table->unique(['episode_id', 'source_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('renders');
    }
};
