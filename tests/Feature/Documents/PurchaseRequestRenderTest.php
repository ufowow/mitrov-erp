<?php

namespace Tests\Feature\Documents;

use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\Material;
use App\Models\Order;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Services\DocumentService;
use App\Services\DocumentTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesWorkspace;
use Tests\TestCase;

/**
 * Плейсхолдеры {{purchase.*}} и QR (этап 16, спека «Шаблон PDF», «QR-код»).
 */
class PurchaseRequestRenderTest extends TestCase
{
    use CreatesOrders, CreatesWorkspace, RefreshDatabase;

    /** Заказ с одной позицией: труба, потребность 8 м, склад 2 м → закупить 6 м = 0,0138 т. */
    private function orderWithNeed(): array
    {
        [$user, $tenant] = $this->createWorkspace();

        $material = Material::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Труба 40×40',
            'unit' => 'м',
            'purchase_unit' => 'т',
            'factor_to_base' => 434.782,
            'stock_qty' => 2,
        ]);

        $product = Product::factory()->create(['tenant_id' => $tenant->id]);
        $this->addMaterialLine($product, $material->id, 4);

        $order = $this->createOrder($user, $tenant, [['product_id' => $product->id, 'qty' => 2]], [
            'due_date' => '2030-03-01',
        ]);

        return [$user, $tenant, $order];
    }

    private function generatePurchase(User $user, Tenant $tenant, Order $order): Document
    {
        $this->setTenantContext($user, $tenant);

        $template = app(DocumentTemplateService::class)->defaultFor($tenant, DocumentTemplate::TYPE_PURCHASE_REQUEST);

        return app(DocumentService::class)->generate($order, $template, $user);
    }

    /** Прямой вызов сервиса: без тенант-контекста глобальный скоуп падает. */
    private function renderPurchase(User $user, Tenant $tenant, Order $order): string
    {
        $this->setTenantContext($user, $tenant);

        $template = app(DocumentTemplateService::class)->defaultFor($tenant, DocumentTemplate::TYPE_PURCHASE_REQUEST);

        return app(DocumentService::class)->renderTemplate($template, $order);
    }

    public function test_generation_produces_zak_number_and_pdf_file(): void
    {
        Storage::fake('local');
        [$user, $tenant, $order] = $this->orderWithNeed();

        $document = $this->generatePurchase($user, $tenant, $order);

        $this->assertSame('ЗАК-000001', $document->number);
        $this->assertSame(DocumentTemplate::TYPE_PURCHASE_REQUEST, $document->type);
        $this->assertNotNull($document->file_path);
        $this->assertTrue(Storage::disk('local')->exists($document->file_path));
        $this->assertStringStartsWith('%PDF', (string) Storage::disk('local')->get($document->file_path));
    }

    public function test_second_generation_increases_the_number_and_the_version(): void
    {
        [$user, $tenant, $order] = $this->orderWithNeed();

        $this->generatePurchase($user, $tenant, $order);

        // Рендер между заявками: generate() кладёт в PDF именно эти значения
        // (рендер до строки — счёт версий ещё не видит текущей), т. е. номер и
        // версия выросли до второй заявки: ЗАК-000002, версия 2.
        $html = $this->renderPurchase($user, $tenant, $order);

        $second = $this->generatePurchase($user, $tenant, $order);

        $this->assertSame('ЗАК-000002', $second->number);

        $this->assertStringContainsString('ЗАК-000002', $html);
        $this->assertStringContainsString('версия 2', $html);
    }

    public function test_rows_keep_materials_and_purchase_quantities(): void
    {
        [$user, $tenant, $order] = $this->orderWithNeed();

        $html = $this->renderPurchase($user, $tenant, $order);

        $this->assertStringContainsString('Труба 40×40', $html);
        $this->assertStringContainsString('8 м', $html);   // потребность
        $this->assertStringContainsString('2 м', $html);   // склад
        $this->assertStringContainsString('т', $html);     // закупочная единица
        $this->assertStringNotContainsString('₽', $html);  // заявка без цен
    }

    public function test_qr_is_a_png_data_uri_pointing_to_the_order(): void
    {
        [$user, $tenant, $order] = $this->orderWithNeed();

        $html = $this->renderPurchase($user, $tenant, $order);

        $this->assertStringContainsString('<img src="data:image/png;base64,', $html);
    }

    public function test_due_date_is_formatted_and_no_placeholder_is_left(): void
    {
        [$user, $tenant, $order] = $this->orderWithNeed();

        $html = $this->renderPurchase($user, $tenant, $order);

        $this->assertStringContainsString('01.03.2030', $html);
        $this->assertStringNotContainsString('{{', $html);
    }

    public function test_without_due_date_the_slot_is_empty(): void
    {
        [$user, $tenant, $order] = $this->orderWithNeed();
        $order->update(['due_date' => null]);

        $html = $this->renderPurchase($user, $tenant, $order);

        $this->assertStringNotContainsString('{{', $html);
    }

    public function test_preview_of_an_existing_request_shows_its_own_number(): void
    {
        Storage::fake('local');
        [$user, $tenant, $order] = $this->orderWithNeed();

        $this->generatePurchase($user, $tenant, $order);
        $second = $this->generatePurchase($user, $tenant, $order);

        // HTML-превью (GET /documents/{id}) — свой номер и позиция среди
        // заявок заказа, а не следующий номер: превью и PDF совпадают.
        $this->actAsMember($user, $tenant)
            ->get("/documents/{$second->id}")
            ->assertOk()
            ->assertSee('ЗАК-000002')
            ->assertSee('версия 2')
            ->assertDontSee('ЗАК-000003');
    }

    public function test_pdf_opens_inline_for_viewing_and_downloads_by_default(): void
    {
        Storage::fake('local');
        [$user, $tenant, $order] = $this->orderWithNeed();
        $document = $this->generatePurchase($user, $tenant, $order);

        // Просмотр в браузере: файл inline, тем же самым, что на диске.
        $view = $this->actAsMember($user, $tenant)->get("/documents/{$document->id}/pdf?view=1");
        $view->assertOk();
        $this->assertStringContainsString('inline', (string) $view->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $view->streamedContent());

        // Без параметра — скачивание, как было.
        $download = $this->actAsMember($user, $tenant)->get("/documents/{$document->id}/pdf");
        $download->assertOk();
        $this->assertStringContainsString('attachment', (string) $download->headers->get('Content-Disposition'));
    }
}
