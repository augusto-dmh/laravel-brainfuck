<?php

declare(strict_types=1);

use Laravel\Brainfuck\Database\Schema\Blueprint;
use Laravel\Brainfuck\Database\Schema\Builder;

return new class {
    public function up(Builder $schema): void
    {
        $schema->create('posts', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->text('body');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        $schema->create('comments', function (Blueprint $table): void {
            $table->id();
            $table->integer('post_id');
            $table->string('author');
            $table->text('body');
            $table->timestamps();
            $table->index('post_id');
        });
    }

    public function down(Builder $schema): void
    {
        $schema->dropIfExists('comments');
        $schema->dropIfExists('posts');
    }
};
