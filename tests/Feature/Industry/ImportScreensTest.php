<?php

namespace Tests\Feature\Industry;

use App\Models\Material;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\CreatesWorkspace;
use Tests\TestCase;

/**
 * The screen of the nomenclature import (spec §9, criterion 11.2): the form
 * is visible to the editors of materials who see the purchase prices, the
 * result of the upload shows the created count and the list of the row
 * errors on the screen.
 */
class ImportScreensTest extends TestCase
{
    use CreatesWorkspace, RefreshDatabase;

    protected const HEADER = "Наименование,Ед.,Цена,Остаток,Мин. остаток\n";

    public function test_import_form_is_visible_to_material_editors_who_see_prices(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $this->actAsMember($owner, $tenant)
            ->get('/stock')
            ->assertOk()
            ->assertSee('Импорт номенклатуры')
            ->assertSee('первая строка — заголовок')
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('name="file"', false);

        // The keeper edits the stock, but the purchase prices are hidden from
        // him (spec §6.3) — the import of materials with prices is hidden too.
        $keeper = $this->addMember($tenant, $this->roleByName($tenant, 'Кладовщик'));
        $this->actAsMember($keeper, $tenant)
            ->get('/stock')
            ->assertOk()
            ->assertDontSee('Импорт номенклатуры');

        // The editor of materials with the right to see the prices — the form is there.
        $editor = $this->memberWithRole($tenant, [
            'stock.view' => 'all',
            'stock.edit' => 'all',
            'finance.view_cost' => 'all',
        ]);
        $this->actAsMember($editor, $tenant)->get('/stock')->assertOk()->assertSee('Импорт номенклатуры');
    }

    public function test_import_template_downloads_with_headers_and_is_readable_back(): void
    {
        // Фидбек п. 7: скачиваемый шаблон импорта — заполнил и загрузил обратно.
        [$owner, $tenant] = $this->createWorkspace();

        $this->actAsMember($owner, $tenant)
            ->get('/stock')
            ->assertOk()
            ->assertSee(route('materials.import.template'), false);

        // Скачивание: XLSX с заголовками колонок импорта.
        $response = $this->actAsMember($owner, $tenant)->get('/materials/import/template');

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        // Шаблон читается тем же ридером, что и импорт: первая строка — заголовок.
        $file = UploadedFile::fake()->createWithContent(
            'шаблон-импорта-материалов.xlsx',
            $response->streamedContent(),
        );
        $rows = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getPathname())
            ->getActiveSheet()
            ->toArray(null, true, true, false);

        $this->assertSame('Наименование', $rows[0][0]);
        $this->assertSame('Цена закупки, ₽', $rows[0][2]);
        $this->assertSame('Минимальный остаток', $rows[0][4]);
        $this->assertSame('Закупочная единица', $rows[0][5]);
        $this->assertSame('Сколько расходных единиц в одной закупочной', $rows[0][6]);
        $this->assertCount(1, $rows);
    }

    public function test_import_template_requires_stock_edit(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $executor = $this->addMember($tenant, $this->roleByName($tenant, 'Исполнитель'));

        $this->actAsMember($executor, $tenant)
            ->get('/materials/import/template')
            ->assertForbidden();
    }

    public function test_import_reads_the_purchase_unit_columns(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $content = "Наименование,Ед.,Цена,Остаток,Мин. остаток,Закупочная единица,Сколько расходных единиц в одной закупочной\n"
            ."Труба,м,250,10,5,т,434.782\n"
            ."Фанера,м²,900,0,0,лист,\n"
            ."Кривая,м,250,0,0,,500\n"
            ."Нулевая,м,250,0,0,т,0\n";

        $file = UploadedFile::fake()->createWithContent('импорт.csv', $content);

        $this->actAsMember($owner, $tenant)->post('/materials/import', ['file' => $file]);

        // Труба — полная конвертация; Фанера — закупочная без фактора.
        $pipe = Material::query()->where('name', 'Труба')->firstOrFail();
        $this->assertSame('т', $pipe->purchase_unit);
        $this->assertEqualsWithDelta(434.782, (float) $pipe->factor_to_base, 0.000001);

        $ply = Material::query()->where('name', 'Фанера')->firstOrFail();
        $this->assertSame('лист', $ply->purchase_unit);
        $this->assertNull($ply->factor_to_base);

        // Фактор без закупочной и фактор ≤ 0 — строки с ошибками.
        $result = session('import');
        $this->assertSame(2, $result['created']);
        $this->assertCount(2, $result['errors']);
    }

    public function test_csv_upload_shows_the_created_count_and_the_row_errors(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $csv = self::HEADER
            ."Труба 20×20,м,150,5,1\n"   // ok, row 2
            .",м,150,5,1\n"              // no name, row 3
            ."Краска,кг,много,5,1\n";    // price is not a number, row 4

        $this->actAsMember($owner, $tenant)
            ->followingRedirects()
            ->post('/materials/import', ['file' => UploadedFile::fake()->createWithContent('materials.csv', $csv)])
            ->assertOk()
            ->assertSee('Создано материалов: 1')
            ->assertSee('Строки с ошибками не записаны')
            ->assertSee('строка 3')
            ->assertSee('Не указано наименование материала.')
            ->assertSee('строка 4')
            ->assertSee('Цена должна быть числом.');

        // The broken rows created no records.
        $this->assertSame(
            ['Труба 20×20'],
            Material::query()->where('tenant_id', $tenant->id)->pluck('name')->all(),
        );
    }

    public function test_clean_import_shows_the_created_count_without_the_error_block(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $this->actAsMember($owner, $tenant)
            ->followingRedirects()
            ->post('/materials/import', [
                'file' => UploadedFile::fake()->createWithContent('materials.csv', self::HEADER."Лист 3 мм,м²,350,,\n"),
            ])
            ->assertOk()
            ->assertSee('Создано материалов: 1')
            ->assertDontSee('Строки с ошибками не записаны');
    }
}
