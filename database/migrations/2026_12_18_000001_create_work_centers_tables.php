<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The work centers of the workshop (stage 10, design §1): the sections the
     * order stages are routed through, plus the membership of the workspace
     * members in them — the 'own' scope of the stages (D6).
     */
    public function up(): void
    {
        Schema::create('work_centers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('color', 7)->default('#64748b');
            $table->unsignedInteger('workers_count')->default(1);
            $table->decimal('hours_per_day', 8, 2)->default(8);
            $table->jsonb('working_days')->default('[1,2,3,4,5]'); // ISO days 1..7
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('membership_work_centers', function (Blueprint $table): void {
            $table->foreignId('membership_id')->constrained()->cascadeOnDelete();
            $table->foreignId('work_center_id')->constrained()->cascadeOnDelete();
            $table->primary(['membership_id', 'work_center_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_work_centers');
        Schema::dropIfExists('work_centers');
    }
};
