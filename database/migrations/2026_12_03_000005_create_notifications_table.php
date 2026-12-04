<?php

declare(strict_types=1);

use Laravel\Brainfuck\Database\Schema\Blueprint;
use Laravel\Brainfuck\Database\Schema\Builder;

return new class {
    public function up(Builder $schema): void
    {
        $schema->create('notifications', function (Blueprint $table): void {
            $table->string('id', 36);
            $table->primary('id');
            $table->string('type');
            $table->string('notifiable_type');
            $table->string('notifiable_id');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['notifiable_type', 'notifiable_id']);
        });
    }

    public function down(Builder $schema): void
    {
        $schema->dropIfExists('notifications');
    }
};
