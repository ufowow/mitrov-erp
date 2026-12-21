<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The stages of the order positions (stage 10, design §1): the routing of
     * a position through the work centers of the workshop. No `tenant_id` of
     * its own — the workspace is reached through the order.
     */
    public function up(): void
    {
        Schema::create('order_stages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained('order_items')->cascadeOnDelete();
            $table->foreignId('work_center_id')->nullable()->constrained('work_centers')->nullOnDelete();
            $table->string('name');
            $table->unsignedInteger('position')->default(0);
            $table->string('status')->default('waiting'); // waiting | in_progress | done | skipped (design §3)
            $table->boolean('is_external')->default(false);
            $table->unsignedInteger('planned_minutes');
            $table->unsignedInteger('progress_percent')->default(0); // MVP: not counted, the column per spec §1
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('actual_minutes')->nullable();
            $table->string('actual_source')->nullable(); // timer | manual
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['order_id', 'order_item_id', 'work_center_id']);
            $table->index(['order_id', 'status']);
            $table->index(['assignee_id']);
            $table->index(['work_center_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_stages');
    }
};
