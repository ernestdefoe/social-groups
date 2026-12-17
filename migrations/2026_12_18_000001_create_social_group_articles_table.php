<?php

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

/**
 * An article is a group thread with this row beside it: the thread carries
 * the title, the first post the body, the replies the comments. Index names
 * are left to Laravel, so two installs sharing a database never collide.
 */
return Migration::createTable('social_group_articles', function (Blueprint $table) {
    $table->bigIncrements('id');
    $table->unsignedBigInteger('discussion_id')->unique();
    $table->unsignedBigInteger('group_id');
    $table->unsignedInteger('user_id')->index();
    $table->string('slug', 120);
    $table->text('summary')->nullable();
    $table->string('cover_path', 255)->nullable();
    $table->string('cover_focus', 11)->nullable();
    $table->string('status', 12)->default('draft');
    $table->timestamp('publish_at')->nullable();
    $table->timestamp('published_at')->nullable();
    $table->string('seo_title', 120)->nullable();
    $table->string('seo_description', 300)->nullable();
    $table->boolean('comments_enabled')->default(true);
    $table->unsignedSmallInteger('reading_minutes')->default(1);
    $table->timestamps();

    $table->unique(['group_id', 'slug']);
    $table->index(['group_id', 'status', 'published_at']);
    $table->index(['status', 'publish_at']);

    $table->foreign('discussion_id')
        ->references('id')->on('social_group_discussions')
        ->onDelete('cascade');
});
