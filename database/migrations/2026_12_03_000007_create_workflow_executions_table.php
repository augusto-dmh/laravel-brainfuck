<?php

declare(strict_types=1);

use Laravel\Brainfuck\Database\Schema\Blueprint;
use Laravel\Brainfuck\Database\Schema\Builder;

return new class {
    public function up(Builder $schema): void
    {
        $schema->create('workflow_executions', function (Blueprint $table): void {
            $table->string('id', 36);
            $table->primary('id');
            $table->string('workflow')->index();
            $table->string('status', 20)->index();
            $table->text('input');
            $table->text('outputs');
            $table->integer('step')->default(0);
            $table->integer('available_at');
            $table->text('error')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'updated_at']);
        });
    }

    public function down(Builder $schema): void
    {
        $schema->dropIfExists('workflow_executions');
    }
};
