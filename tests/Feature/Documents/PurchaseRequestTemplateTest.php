<?php

namespace Tests\Feature\Documents;

use App\Models\DocumentTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesWorkspace;
use Tests\TestCase;

/** Дефолтный шаблон заявки на закупку: новые тенанты + досылка legacy (этап 16). */
class PurchaseRequestTemplateTest extends TestCase
{
    use CreatesWorkspace, RefreshDatabase;

    /**
     * Миграции — анонимные классы без неймспейса: подключение файла
     * возвращает инстанс, up() зовём напрямую.
     */
    private function backfillUp(): void
    {
        $backfill = require database_path('migrations/2026_12_17_000001_backfill_purchase_request_template_for_legacy_tenants.php');
        $backfill->up();
    }

    public function test_new_workspace_gets_the_purchase_request_default(): void
    {
        [$user, $tenant] = $this->createWorkspace();

        $template = $tenant->documentTemplates()
            ->where('type', DocumentTemplate::TYPE_PURCHASE_REQUEST)
            ->firstOrFail();

        $this->assertSame('Заявка на закупку', $template->name);
        $this->assertTrue($template->is_default);
        $this->assertStringContainsString('{{purchase.rows}}', $template->body);
        $this->assertStringContainsString('{{purchase.qr}}', $template->body);
    }

    public function test_backfill_creates_the_template_for_a_tenant_without_it(): void
    {
        [$user, $tenant] = $this->createWorkspace();

        // Сымитировать legacy-тенанта: шаблон типа ещё не завезён.
        $tenant->documentTemplates()
            ->where('type', DocumentTemplate::TYPE_PURCHASE_REQUEST)
            ->delete();

        $this->backfillUp();

        $template = $tenant->documentTemplates()
            ->where('type', DocumentTemplate::TYPE_PURCHASE_REQUEST)
            ->withTrashed()
            ->firstOrFail();

        $this->assertSame('Заявка на закупку', $template->name);
    }

    public function test_backfill_does_not_duplicate_the_template(): void
    {
        [$user, $tenant] = $this->createWorkspace();

        $this->backfillUp();
        $this->backfillUp();

        $this->assertSame(1, $tenant->documentTemplates()
            ->where('type', DocumentTemplate::TYPE_PURCHASE_REQUEST)
            ->count());
    }
}
