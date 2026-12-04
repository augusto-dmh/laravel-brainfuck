<?php

declare(strict_types=1);

use Laravel\Brainfuck\Database\Schema\Blueprint;
use Laravel\Brainfuck\Database\Schema\Builder;

return new class {
    public function up(Builder $schema): void
    {
        $schema->create('posts', function (Blueprint $table): void {
            $table->id();
            $table->integer('user_id')->nullable();
            $table->string('title');
            $table->text('body');
            $table->string('image_path')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index('user_id');
        });

        $schema->create('comments', function (Blueprint $table): void {
            $table->id();
            $table->integer('post_id');
            $table->integer('user_id')->nullable();
            $table->string('author');
            $table->text('body');
            $table->timestamps();
            $table->index('post_id');
            $table->index('user_id');
        });
    }

    public function down(Builder $schema): void
    {
        $schema->dropIfExists('comments');
        $schema->dropIfExists('posts');
    }
};
