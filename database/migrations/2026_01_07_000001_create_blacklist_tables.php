<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blacklist_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('source', 30)->default('rentalin'); // rentalin | rentspace
            $table->string('author_name', 120);
            $table->string('author_role', 40)->nullable();
            $table->string('author_branch', 100)->nullable();
            $table->string('subject_name', 150)->nullable();
            $table->string('subject_phone', 50)->nullable();
            $table->text('body')->nullable();
            $table->string('external_id', 120)->nullable()->index();
            $table->timestamps();

            $table->index(['source', 'created_at']);
            $table->index('subject_phone');
        });

        Schema::create('blacklist_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blacklist_post_id')->constrained('blacklist_posts')->cascadeOnDelete();
            $table->string('disk', 20)->default('public'); // vercel_blob | public | external
            $table->text('url');
            $table->string('filename', 255);
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->timestamps();
        });

        Schema::create('blacklist_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blacklist_post_id')->constrained('blacklist_posts')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 30)->default('rentalin');
            $table->string('author_name', 120);
            $table->string('author_role', 40)->nullable();
            $table->string('author_branch', 100)->nullable();
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blacklist_comments');
        Schema::dropIfExists('blacklist_attachments');
        Schema::dropIfExists('blacklist_posts');
    }
};
