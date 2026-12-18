<?php

namespace Tests\Feature\Documents;

use App\Models\Document;
use App\Models\DocumentTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesWorkspace;
use Tests\TestCase;

/** Тип «заявка на закупку» и его префикс номера (этап 16, спека «Данные и нумерация»). */
class PurchaseRequestTypeTest extends TestCase
{
    use CreatesWorkspace, RefreshDatabase;

    public function test_prefix_of_the_purchase_request_is_zak(): void
    {
        $this->assertSame('ЗАК', Document::numberPrefix(DocumentTemplate::TYPE_PURCHASE_REQUEST));
    }

    public function test_type_has_a_label_for_the_screens(): void
    {
        $this->assertSame('Заявка на закупку', DocumentTemplate::TYPE_LABELS[DocumentTemplate::TYPE_PURCHASE_REQUEST]);
    }

    public function test_template_of_the_new_type_is_creatable(): void
    {
        [$user, $tenant] = $this->createWorkspace();

        $this->actAsMember($user, $tenant)
            ->post('/documents/templates', [
                'type' => DocumentTemplate::TYPE_PURCHASE_REQUEST,
                'name' => 'Заявка на закупку',
                'body' => '<p>{{purchase.rows}}</p>',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('document_templates', [
            'tenant_id' => $tenant->id,
            'type' => DocumentTemplate::TYPE_PURCHASE_REQUEST,
        ]);
    }
}
