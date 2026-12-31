<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Cleaning the text of a request leaves its files where they are. Copied among the text values, a file is refused by
 * Laravel 13.50 and later ("The file failed to upload."): no import and no photo could be sent.
 */
class UploadsBesideTextTest extends TestCase
{
    public function test_a_file_sent_with_text_stays_a_file_and_the_text_is_cleaned(): void
    {
        Route::post('/api/probe-upload', function (Request $request) {
            $request->validate(['file' => ['required', 'file'], 'pages.0.scan' => ['required', 'file']]);

            return ['text' => $request->input(), 'file' => $request->file('file')->getClientOriginalName()];
        });

        $this->post('/api/probe-upload', [
            'note' => 'Till <b>2</b>', 'file' => UploadedFile::fake()->createWithContent('stock.csv', "Name\nRice"),
            'pages' => [['scan' => UploadedFile::fake()->createWithContent('page.txt', 'one'), 'title' => '<i>First</i>']],
        ])->assertOk()->assertExactJson(['text' => ['note' => 'Till 2', 'pages' => [['title' => 'First']]], 'file' => 'stock.csv']);
    }
}
