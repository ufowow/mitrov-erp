<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The purchase unit of a material (stage 15, discovery §2.1): materials
     * are bought in one unit (т, лист) and stocked/consumed in another (м, м²).
     * Both fields are nullable; the factor only makes sense together with the
     * unit — the validation lives in MaterialController (§attributes).
     */
    public function up(): void
    {
        Schema::table('materials', function (Blueprint $table) {
            $table->string('purchase_unit')->nullable()->after('unit');
            $table->decimal('factor_to_base', 14, 6)->nullable()->after('purchase_unit');
        });
    }

    public function down(): void
    {
        Schema::table('materials', function (Blueprint $table) {
            $table->dropColumn(['purchase_unit', 'factor_to_base']);
        });
    }
};
