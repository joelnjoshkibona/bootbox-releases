<?php

namespace App\Platform\Services\Tests;

use App\Platform\Services\DocumentNumberService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Document numbers (PREFIX-YEAR-0001) count numerically, keep their padding until they outgrow it, never repeat inside
 * one table, and keep one sequence per prefix and year.
 */
class DocumentNumberServiceTest extends TestCase
{
    private const TABLE = 'document_number_probe';

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create(self::TABLE, function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->string('number', 30)->unique();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists(self::TABLE);
        parent::tearDown();
    }

    private function next(string $prefix = 'DN', ?int $year = 2026): string
    {
        return app(DocumentNumberService::class)->next($prefix, self::TABLE, 'number', $year);
    }

    private function store(string $number, ?int $organizationId = 1): void
    {
        DB::table(self::TABLE)->insert(['number' => $number, 'organization_id' => $organizationId]);
    }

    public function test_the_first_number_of_a_year_is_padded(): void
    {
        $this->assertSame('DN-2026-0001', $this->next());
    }

    public function test_it_counts_past_9999_and_keeps_counting(): void
    {
        $this->store('DN-2026-9998');
        $this->store('DN-2026-9999');
        $this->assertSame('DN-2026-10000', $this->next());

        $this->store('DN-2026-10000');
        $this->assertSame('DN-2026-10001', $this->next());

        $this->store('DN-2026-10001');
        $this->store('DN-2026-0007');
        $this->assertSame('DN-2026-10002', $this->next(), 'a short number never wins over a longer one');
    }

    public function test_numbers_taken_one_after_another_in_transactions_never_collide(): void
    {
        $taken = [];
        foreach (range(1, 5) as $ignored) {
            DB::transaction(function () use (&$taken) {
                $number = $this->next();
                $this->store($number);
                $taken[] = $number;
            });
        }

        $this->assertSame(['DN-2026-0001', 'DN-2026-0002', 'DN-2026-0003', 'DN-2026-0004', 'DN-2026-0005'], $taken);
    }

    public function test_the_sequence_spans_every_organization_so_numbers_stay_unique(): void
    {
        $this->store('DN-2026-0001', 1);
        $this->store('DN-2026-0002', 2);

        $this->assertSame('DN-2026-0003', $this->next());
    }

    public function test_each_prefix_and_year_has_its_own_sequence(): void
    {
        $this->store('DN-2026-0041');
        $this->store('DN-2025-0099');
        $this->store('XN-2026-0500');

        $this->assertSame('DN-2026-0042', $this->next('DN', 2026));
        $this->assertSame('DN-2025-0100', $this->next('DN', 2025));
        $this->assertSame('XN-2026-0501', $this->next('XN', 2026));
        $this->assertSame('DN-2027-0001', $this->next('DN', 2027));
    }
}
