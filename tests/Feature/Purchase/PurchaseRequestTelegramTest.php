<?php

namespace Tests\Feature\Purchase;

use App\Models\DocumentTemplate;
use App\Models\Material;
use App\Models\Product;
use App\Services\DocumentService;
use App\Services\DocumentTemplateService;
use App\Services\Telegram\HttpTelegramTransport;
use App\Services\Telegram\TelegramTransport;
use App\Services\Telegram\TelegramTransportException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesWorkspace;
use Tests\Support\FakeTelegramTransport;
use Tests\TestCase;

/**
 * Отправка файла заявки в общий чат мастерской (этап 16, спека «Telegram»).
 */
class PurchaseRequestTelegramTest extends TestCase
{
    use CreatesOrders, CreatesWorkspace, RefreshDatabase;

    protected FakeTelegramTransport $transport;

    protected function setUp(): void
    {
        parent::setUp();

        // generate() кладёт PDF на локальный диск (паттерн соседей по этапу).
        Storage::fake('local');

        $this->transport = new FakeTelegramTransport;
        $this->app->instance(TelegramTransport::class, $this->transport);
    }

    /** Заявка ЗАК-000001 с файлом на диске. */
    private function purchaseDocument(): array
    {
        [$user, $tenant] = $this->createWorkspace();

        $material = Material::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Труба 40×40',
            'unit' => 'м',
            'purchase_unit' => 'т',
            'factor_to_base' => 434.782,
            'stock_qty' => 0,
        ]);

        $product = Product::factory()->create(['tenant_id' => $tenant->id]);
        $this->addMaterialLine($product, $material->id, 4);

        $order = $this->createOrder($user, $tenant, [['product_id' => $product->id, 'qty' => 2]]);

        $template = app(DocumentTemplateService::class)->defaultFor($tenant, DocumentTemplate::TYPE_PURCHASE_REQUEST);
        $document = app(DocumentService::class)->generate($order, $template, $user);

        $this->setTenantContext($user, $tenant);

        return [$user, $tenant, $order, $document];
    }

    public function test_document_reaches_the_chat_and_marks_sent(): void
    {
        [$user, $tenant, $order, $document] = $this->purchaseDocument();
        $tenant->update(['settings' => ['telegram.chat_id' => '-1001234567890']]);

        $this->actAsMember($user, $tenant)
            ->post("/documents/{$document->id}/send-telegram")
            ->assertRedirect("/orders/{$order->id}")
            ->assertSessionHas('success');

        $this->assertSame(1, count($this->transport->documents));
        $sent = $this->transport->documents[0];
        $this->assertSame('-1001234567890', $sent['chat_id']);
        $this->assertSame('ЗАК-000001.pdf', $sent['filename']);
        $this->assertSame('Заявка на закупку ЗАК-000001, заказ '.$order->number, $sent['caption']);
        $this->assertStringStartsWith('%PDF', $sent['content']);

        $this->assertNotNull($document->refresh()->sent_at);
    }

    public function test_without_the_chat_it_is_a_validation_error_and_not_sent(): void
    {
        [$user, $tenant, $order, $document] = $this->purchaseDocument();

        $this->actAsMember($user, $tenant)
            ->from("/orders/{$order->id}")
            ->post("/documents/{$document->id}/send-telegram")
            ->assertRedirect("/orders/{$order->id}")
            ->assertSessionHasErrors('telegram_chat_id');

        $this->assertSame([], $this->transport->documents);
        $this->assertNull($document->refresh()->sent_at);
    }

    public function test_transport_error_keeps_the_document_unsent(): void
    {
        [$user, $tenant, $order, $document] = $this->purchaseDocument();
        $tenant->update(['settings' => ['telegram.chat_id' => '-1001234567890']]);
        $this->transport->nextDocumentError = new TelegramTransportException('chat not found', statusCode: 400);

        $this->actAsMember($user, $tenant)
            ->from("/orders/{$order->id}")
            ->post("/documents/{$document->id}/send-telegram")
            ->assertRedirect("/orders/{$order->id}")
            ->assertSessionHasErrors('telegram_chat_id');

        $this->assertSame([], $this->transport->documents);
        $this->assertNull($document->refresh()->sent_at);
    }

    public function test_missing_file_fails_with_a_clear_error_and_not_sent(): void
    {
        [$user, $tenant, $order, $document] = $this->purchaseDocument();
        $tenant->update(['settings' => ['telegram.chat_id' => '-1001234567890']]);
        Storage::disk('local')->delete($document->file_path);

        $this->actAsMember($user, $tenant)
            ->from("/orders/{$order->id}")
            ->post("/documents/{$document->id}/send-telegram")
            ->assertRedirect("/orders/{$order->id}")
            ->assertSessionHasErrors('telegram_chat_id');

        $this->assertSame([], $this->transport->documents);
        $this->assertNull($document->refresh()->sent_at);
    }

    public function test_only_purchase_requests_can_be_sent_to_the_chat(): void
    {
        [$user, $tenant, $order, $document] = $this->purchaseDocument();

        // Счёт (тип invoice) в чат закупок не уходит.
        $invoiceTemplate = app(DocumentTemplateService::class)->defaultFor($tenant, DocumentTemplate::TYPE_INVOICE);
        $invoice = app(DocumentService::class)->generate($order, $invoiceTemplate, $user);

        $this->actAsMember($user, $tenant)
            ->post("/documents/{$invoice->id}/send-telegram")
            ->assertStatus(422);

        $this->assertSame([], $this->transport->documents);
    }

    public function test_sending_without_the_right_is_forbidden(): void
    {
        [$user, $tenant, $order, $document] = $this->purchaseDocument();
        $tenant->update(['settings' => ['telegram.chat_id' => '-1001234567890']]);
        $viewer = $this->memberWithRole($tenant, ['orders.view' => 'all', 'documents.view' => 'all']);

        $this->actAsMember($viewer, $tenant)
            ->post("/documents/{$document->id}/send-telegram")
            ->assertForbidden();
    }

    public function test_settings_keep_the_chat_id(): void
    {
        [$user, $tenant] = $this->createWorkspace();

        $this->actAsMember($user, $tenant)
            ->patch('/settings/telegram-chat', ['telegram_chat_id' => ' -1001234567890 '])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('-1001234567890', $tenant->refresh()->settings['telegram.chat_id']);

        // Пустое поле снимает настройку.
        $this->actAsMember($user, $tenant)
            ->patch('/settings/telegram-chat', ['telegram_chat_id' => ''])
            ->assertRedirect();

        $this->assertArrayNotHasKey('telegram.chat_id', $tenant->refresh()->settings);
    }

    public function test_http_transport_posts_the_file_to_send_document(): void
    {
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $transport = new HttpTelegramTransport;
        config(['services.telegram.bot_token' => 'TESTTOKEN']);

        $transport->sendDocument('-100123', 'ЗАК-000001.pdf', '%PDF-1.4 fake', 'Заявка');

        // Multipart-тело не парсится в параметры запроса — ассерт по частям тела.
        Http::assertSent(function ($request) {
            $body = (string) $request->body();

            return str_contains($request->url(), '/botTESTTOKEN/sendDocument')
                && str_contains($body, 'name="chat_id"') && str_contains($body, '-100123')
                && str_contains($body, 'filename="ЗАК-000001.pdf"');
        });
    }
}
