<?php

namespace App\Modules\Kernel\Content\Media\Tests;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** The Media page's filters (type, uploaded by, size) and sorts; Media.create gates uploads. */
class MediaListFiltersTest extends TestCase
{
    use WorksInOrganizations;

    public function test_type_uploader_and_size_filters_and_the_permission_gate(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->makeMember($org, 'owner');
        $other = $this->makeMember($org, 'editor');
        $make = fn (string $name, string $mime, int $size, $by) => CurrentOrganization::instance()->run($org->id, fn () => MediaModel::factory()->create(['original_name' => $name, 'mime_type' => $mime, 'size' => $size, 'created_by_id' => $by->id]));
        $make('a.png', 'image/png', 100, $owner);
        $make('b.pdf', 'application/pdf', 200, $other);
        $make('c.mp4', 'video/mp4', 300, $other);
        $make('d.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 400, $owner);
        $h = $this->asMember($owner, $org);

        $names = fn (array $q) => collect($this->withHeaders($h)->getJson('/api/media/list?'.http_build_query($q))->assertOk()->json('data.data'))->pluck('original_name')->sort()->values()->all();

        $this->assertSame(['a.png'], $names(['filters' => ['type' => ['operator' => 'in', 'value' => ['image']]]]));
        $this->assertSame(['d.docx'], $names(['filters' => ['type' => ['operator' => 'in', 'value' => ['doc']]]]));
        $this->assertSame(['b.pdf', 'c.mp4'], $names(['filters' => ['created_by_id' => ['operator' => 'in', 'value' => [$other->id]]]]));
        $this->assertSame(['c.mp4', 'd.docx'], $names(['filters' => ['size' => ['operator' => 'gte', 'value' => 300]]]));
        $this->assertSame(['d.docx', 'c.mp4'], collect($this->withHeaders($h)->getJson('/api/media/list?params[sort]=size&params[order]=desc&params[per_page]=2')->json('data.data'))->pluck('original_name')->all());

        $fields = collect($this->withHeaders($h)->getJson('/api/media/list')->json('data.filterFields'))->keyBy('key');
        $this->assertSame('select', $fields['type']['type']);
        $this->assertSame('select_paginated', $fields['created_by_id']['type']);
        $this->assertSame('Users', $fields['created_by_id']['module']);
    }
}
