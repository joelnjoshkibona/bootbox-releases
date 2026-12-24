<?php

namespace App\Platform\Services\Tests;

use App\Platform\Services\BaseService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * The API side of documents with lines: the header and its lines are one save in one transaction (updated by
 * uuid, created without one, left-out lines deleted), and a line's field error is keyed by the line's client id.
 */
class DocumentLinesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('probe_documents', function (Blueprint $table) {
            $table->id();
            $table->string('number');
            $table->decimal('total', 14, 2)->default(0);
        });
        Schema::create('probe_document_lines', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('document_id');
            $table->string('item');
            $table->decimal('qty', 12, 3);
            $table->decimal('price', 14, 2)->default(0);
            $table->softDeletes();
        });
    }

    private function save(array $lines, ?int $documentId = null): array
    {
        return app(ProbeDocumentSaveService::class)->execute(['number' => 'OF-2026-0001', 'lines' => $lines], ['document_id' => $documentId]);
    }

    public function test_the_header_and_its_lines_save_together_and_the_server_recomputes_the_total(): void
    {
        $res = $this->save([['id' => 'c1', 'item' => 'paper', 'qty' => 4, 'price' => 12500], ['id' => 'c2', 'item' => 'toner', 'qty' => 1, 'price' => 145000]]);

        $this->assertSame(201, $res['code']);
        $doc = ProbeDocument::query()->firstOrFail();
        $this->assertSame(['paper', 'toner'], ProbeDocumentLine::query()->where('document_id', $doc->id)->orderBy('id')->pluck('item')->all());
        $this->assertEquals(195000, $doc->total);
    }

    public function test_a_resave_updates_by_uuid_creates_new_lines_and_deletes_the_ones_left_out(): void
    {
        $this->save([['id' => 'c1', 'item' => 'paper', 'qty' => 4, 'price' => 100], ['id' => 'c2', 'item' => 'toner', 'qty' => 1, 'price' => 1000]]);
        $doc = ProbeDocument::query()->firstOrFail();
        [$paper, $toner] = ProbeDocumentLine::query()->orderBy('id')->get()->all();

        $this->save([['id' => 'c1', 'uuid' => $paper->uuid, 'item' => 'paper', 'qty' => 6, 'price' => 100], ['id' => 'c3', 'item' => 'pens', 'qty' => 2, 'price' => 50]], $doc->id);

        $this->assertEquals(6, $paper->fresh()->qty);
        $this->assertSoftDeleted('probe_document_lines', ['id' => $toner->id]);
        $this->assertSame(['paper', 'pens'], ProbeDocumentLine::query()->orderBy('id')->pluck('item')->all());
        $this->assertEquals(700, $doc->fresh()->total);
    }

    public function test_a_line_of_another_document_refuses_the_whole_save(): void
    {
        $this->save([['id' => 'c1', 'item' => 'paper', 'qty' => 1, 'price' => 100]]);
        $first = ProbeDocument::query()->firstOrFail();
        $this->save([['id' => 'c1', 'item' => 'toner', 'qty' => 1, 'price' => 100]]);
        $foreign = ProbeDocumentLine::query()->where('item', 'toner')->firstOrFail();

        $res = $this->save([['id' => 'c9', 'uuid' => $foreign->uuid, 'item' => 'toner', 'qty' => 9, 'price' => 100], ['id' => 'c2', 'item' => 'pens', 'qty' => 1, 'price' => 5]], $first->id);

        $this->assertSame(422, $res['code']);
        $this->assertArrayHasKey('c9', $res['data']['lines'], 'the refusal names the line by its client id');
        $this->assertEquals(1, $foreign->fresh()->qty, 'nothing of the refused save is kept');
        $this->assertSame(0, ProbeDocumentLine::query()->where('item', 'pens')->count());
    }

    public function test_a_line_error_is_keyed_by_the_lines_client_id(): void
    {
        try {
            $this->save([['id' => 'c1', 'item' => 'paper', 'qty' => 4, 'price' => 1], ['id' => 'new-7', 'item' => 'toner', 'qty' => 0, 'price' => 1]]);
            $this->fail('a quantity of 0 is refused');
        } catch (ValidationException $e) {
            $this->assertSame(['lines.new-7.qty'], array_keys($e->errors()));
        }
        $this->assertSame(0, ProbeDocument::query()->count());
    }
}

class ProbeDocument extends Model
{
    protected $table = 'probe_documents';

    public $timestamps = false;

    protected $guarded = [];
}

class ProbeDocumentLine extends Model
{
    use SoftDeletes;

    protected $table = 'probe_document_lines';

    public $timestamps = false;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::creating(fn (self $line) => $line->uuid ??= (string) Str::uuid());
    }
}

final class ProbeDocumentSaveService extends BaseService
{
    protected function rules(array $data, array $params): array
    {
        return ['number' => ['required', 'string']] + $this->lineRules([
            'item' => ['required', 'string'],
            'qty' => ['required', 'numeric', 'gt:0'],
            'price' => ['required', 'numeric', 'min:0'],
        ]);
    }

    protected function process(array $valid, array $params): array
    {
        $doc = $params['document_id'] ? ProbeDocument::query()->findOrFail($params['document_id']) : ProbeDocument::query()->create(['number' => $valid['number']]);
        $lines = $this->saveLines($doc, ProbeDocumentLine::class, 'document_id', $valid['lines'], ['item', 'qty', 'price']);
        // the server recomputes the total from what it saved (its numbers win)
        $doc->update(['total' => $lines->sum(fn (ProbeDocumentLine $l) => $l->qty * $l->price)]);

        return $this->ok($doc, 'Saved', $params['document_id'] ? 200 : 201);
    }
}
