<?php

namespace App\Platform\Services\Tests;

use App\Platform\Models\Concerns\HasDocumentLines;
use App\Platform\Services\BaseService;
use App\Platform\Support\DocumentLines\LineMaths;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * VAT follows the business a document is sent from: one that charges none stores no VAT on any line whatever the client
 * sent, and changing the business with the lines works everything out again.
 */
class DocumentVatTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createTestTable('vat_documents', function (Blueprint $table) {
            $table->id();
            $table->boolean('charges_vat');
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('tax', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->timestamps();
        });
        $this->createTestTable('vat_document_lines', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('document_id');
            $table->integer('position');
            $table->decimal('qty', 12, 3);
            $table->decimal('price', 14, 2);
            $table->decimal('disc', 14, 2)->default(0);
            $table->decimal('vat', 5, 2)->nullable();
            $table->softDeletes();
        });
    }

    public function test_a_document_from_a_business_without_vat_has_none_and_changing_the_business_works_it_out_again(): void
    {
        $lines = array_map(fn (int $n) => ['id' => "c{$n}", 'qty' => 1, 'price' => 33.35, 'disc' => 5, 'vat' => 18], [1, 2, 3]);
        $save = fn (array $data, ?int $id = null) => app(VatDocumentSaveService::class)->execute($data, ['document_id' => $id]);

        $this->assertSame(201, $save(['charges_vat' => true, 'lines' => $lines, 'total' => 112.14])['code'], 'the total the screen showed is the server\'s');
        $doc = VatDocument::query()->firstOrFail();
        $this->assertEquals([95.04, 17.10, 112.14], [$doc->subtotal, $doc->tax, $doc->total]);

        $kept = $doc->lines()->get()->map(fn ($l) => ['id' => $l->uuid, 'uuid' => $l->uuid, 'qty' => 1, 'price' => 33.35, 'disc' => 5, 'vat' => 18])->all();
        $this->assertSame(409, $save(['charges_vat' => false, 'lines' => $kept, 'total' => 112.14], $doc->id)['code'], 'a total with VAT is not this business\'s');
        $this->assertSame(200, $save(['charges_vat' => false, 'lines' => $kept, 'total' => 95.05], $doc->id)['code']);

        $doc->refresh();
        $this->assertEquals([95.05, 0, 95.05], [$doc->subtotal, $doc->tax, $doc->total]);
        $this->assertEquals([0, 0, 0], $doc->lines()->pluck('vat')->all(), 'the lines agree with the totals');
    }

    public function test_a_discount_of_money_is_taken_off_once_and_never_exceeds_its_line(): void
    {
        $line = ['id' => 'c1', 'qty' => 2, 'price' => 27500, 'disc' => 5000, 'vat' => 18];
        $save = fn (array $data) => app(DiscountDocumentSaveService::class)->execute($data + ['charges_vat' => true], ['document_id' => null]);

        // 2 × 27,500 − 5,000 = 50,000, VAT 9,000
        $this->assertSame(201, $save(['lines' => [$line], 'total' => 59000])['code'], 'the total the screen showed is the server\'s');
        $doc = VatDocument::query()->firstOrFail();
        $this->assertEquals([50000, 9000, 59000], [$doc->subtotal, $doc->tax, $doc->total]);
        $this->assertEquals(5000, $doc->lines()->value('disc'), 'the line keeps the amount');

        try {
            $save(['lines' => [['disc' => 55001] + $line]]);
            $this->fail('A discount above the line was saved');
        } catch (ValidationException $e) {
            $this->assertSame(['lines.c1.disc'], array_keys($e->errors()));
        }
        $this->assertSame(1, VatDocument::query()->count(), 'nothing of the refused document stays');
    }

    public function test_a_document_restored_from_the_trash_has_the_lines_it_was_deleted_with(): void
    {
        $this->createTestTable('trash_documents', function (Blueprint $table) {
            $table->id();
            $table->softDeletes();
        });
        foreach (['trash_document_lines' => true, 'trash_plain_lines' => false] as $name => $soft) {
            $this->createTestTable($name, function (Blueprint $table) use ($soft) {
                $table->id();
                $table->foreignId('document_id');
                $table->string('item');
                $table->unsignedInteger('position')->default(0);
                $soft && $table->softDeletes();
            });
        }

        foreach ([TrashDocument::class, TrashPlainDocument::class] as $class) {
            $document = $class::create();
            $document->lines()->createMany([['item' => 'paper'], ['item' => 'toner'], ['item' => 'pens']]);
            $this->travelTo(now()->subDay(), fn () => $document->lines()->where('item', 'pens')->first()->delete()); // taken off the day before
            $document->delete();
            $class::onlyTrashed()->first()->restore();

            $this->assertSame(['paper', 'toner'], $document->lines()->orderBy('id')->pluck('item')->all(), $class);
            $document->forceDelete();
            $this->assertSame(0, $document->lines()->count());
        }
    }
}

class VatDocument extends Model
{
    use HasDocumentLines;

    public const LINES = ['model' => VatDocumentLine::class, 'key' => 'document_id', 'columns' => ['qty', 'price', 'disc', 'vat'], 'kind' => 'sale'];

    protected $table = 'vat_documents';

    protected $guarded = [];

    protected $casts = ['charges_vat' => 'boolean'];

    public function lineVat(): string
    {
        return $this->charges_vat ? LineMaths::BESIDE : LineMaths::NONE;
    }
}

class VatDocumentLine extends Model
{
    use SoftDeletes;

    protected $table = 'vat_document_lines';

    public $timestamps = false;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::creating(fn (self $line) => $line->uuid ??= (string) Str::uuid());
    }
}

/** Saves in the scaffolded order: a create's lines after its header, an edit's before. */
class VatDocumentSaveService extends BaseService
{
    protected string $document = VatDocument::class;

    protected function rules(array $data, array $params): array
    {
        return ['charges_vat' => ['required', 'boolean'], 'total' => ['nullable', 'numeric']] + $this->lineRules([
            'qty' => ['required', 'numeric', 'gt:0'], 'price' => ['required', 'numeric'], 'disc' => ['nullable', 'numeric'], 'vat' => ['nullable', 'numeric'],
        ]);
    }

    protected function process(array $valid, array $params): array
    {
        unset($valid['document_id']); // a route param, not a column
        [$valid, $lines] = $this->splitDocumentLines($this->document, $valid);
        $doc = $params['document_id'] ? $this->document::query()->findOrFail($params['document_id']) : $this->document::query()->create($valid);
        $this->saveDocumentLines($doc, $lines);
        $doc->update($valid);

        return $this->ok($doc, 'Saved', $params['document_id'] ? 200 : 201);
    }
}

/** The same document, its discounts amounts of money. */
class DiscountDocument extends VatDocument
{
    public const LINES = parent::LINES + ['discount' => 'amount'];
}

final class DiscountDocumentSaveService extends VatDocumentSaveService
{
    protected string $document = DiscountDocument::class;
}

class TrashDocument extends Model
{
    use HasDocumentLines, SoftDeletes;

    public const LINES = ['model' => TrashDocumentLine::class, 'key' => 'document_id'];

    protected $table = 'trash_documents';

    protected $guarded = [];

    public $timestamps = false;
}

class TrashDocumentLine extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    public $timestamps = false;
}

/** Its lines have no trash of their own. */
class TrashPlainDocument extends TrashDocument
{
    public const LINES = ['model' => TrashPlainLine::class, 'key' => 'document_id'];
}

class TrashPlainLine extends Model
{
    protected $guarded = [];

    public $timestamps = false;
}
