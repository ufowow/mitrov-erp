<?php

use App\Models\DocumentTemplate;
use App\Models\Tenant;
use App\Services\DocumentTemplateService;
use Illuminate\Database\Migrations\Migration;

/*
| Мастерские, созданные до этапа заявок на закупку (этап 16), остались без
| шаблона типа purchase_request: пресеты и createDefaults дают его только
| новым. Досылаем дефолт тем, у кого шаблона этого типа нет.
*/
return new class extends Migration
{
    public function up(): void
    {
        $purchase = collect(DocumentTemplateService::defaults())
            ->firstWhere('type', DocumentTemplate::TYPE_PURCHASE_REQUEST);

        if ($purchase === null) {
            return;
        }

        Tenant::query()
            ->withTrashed()
            ->get()
            ->each(function (Tenant $tenant) use ($purchase): void {
                $tenant->documentTemplates()->firstOrCreate(
                    ['type' => DocumentTemplate::TYPE_PURCHASE_REQUEST],
                    ['name' => $purchase['name'], 'body' => $purchase['body'], 'is_default' => true],
                );
            });
    }

    public function down(): void
    {
        // Данные, а не схема — откат не трогает досланные шаблоны.
    }
};
