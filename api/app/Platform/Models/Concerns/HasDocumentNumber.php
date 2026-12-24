<?php

namespace App\Platform\Models\Concerns;

use App\Platform\Services\DocumentNumberService;

/**
 * the document's number (QT-2026-0001), made when it is created from its series (DocumentNumberService), never
 * taken from the request. The model declares it: public const NUMBER = ['column' => 'number', 'prefix' => 'QT'];
 */
trait HasDocumentNumber
{
    public static function bootHasDocumentNumber(): void
    {
        static::creating(function ($document) {
            $column = static::NUMBER['column'];
            $document->{$column} = app(DocumentNumberService::class)->next(static::NUMBER['prefix'], $document->getTable(), $column);
        });
    }
}
