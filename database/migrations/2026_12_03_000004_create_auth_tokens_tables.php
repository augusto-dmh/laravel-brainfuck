<?php

declare(strict_types=1);

use Laravel\Brainfuck\Database\Schema\Blueprint;
use Laravel\Brainfuck\Database\Schema\Builder;

return new class {
    public function up(Builder $schema): void
    {
        $schema->create('password_reset_tokens', function (Blueprint $table): void {
            $table->string('email')->unique();
            $table->string('token');
            $table->integer('created_at');
        });

        $schema->create('email_verification_tokens', function (Blueprint $table): void {
            $table->string('email')->unique();
            $table->string('token');
            $table->integer('created_at');
        });
    }

    public function down(Builder $schema): void
    {
        $schema->dropIfExists('email_verification_tokens');
        $schema->dropIfExists('password_reset_tokens');
    }
};
