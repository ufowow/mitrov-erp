<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Фидбек п. 11: короткое описание шаблона показывается в списке вместо
        // обрезка HTML-тела.
        Schema::table('document_templates', function (Blueprint $table): void {
            $table->string('description', 500)->nullable()->after('body');
        });
    }

    public function down(): void
    {
        Schema::table('document_templates', function (Blueprint $table): void {
            $table->dropColumn('description');
        });
    }
};
