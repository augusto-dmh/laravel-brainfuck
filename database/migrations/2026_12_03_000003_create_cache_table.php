<?php

declare(strict_types=1);

use Laravel\Brainfuck\Database\Schema\Blueprint;
use Laravel\Brainfuck\Database\Schema\Builder;

return new class {
    public function up(Builder $schema): void
    {
        $schema->create('cache', function (Blueprint $table): void {
            $table->string('key')->unique();
            $table->text('value');
            $table->integer('expiration');
        });
    }

    public function down(Builder $schema): void
    {
        $schema->dropIfExists('cache');
    }
};
