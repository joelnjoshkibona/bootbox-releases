<?php

namespace Tests\Feature;

use App\Http\Middleware\SanitizeInputMiddleware;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A field that keeps HTML (its name ends in _html) is stored with nothing in it that can run, however it is wrapped: a tag
 * that is not allowed gives way to its contents, and those are cleaned like everything else.
 */
class HtmlFieldsKeepNoScriptTest extends TestCase
{
    private function stored(string $html): string
    {
        $request = Request::create('/', 'POST', ['body_html' => $html]);
        app(SanitizeInputMiddleware::class)->handle($request, fn () => null);

        return (string) $request->input('body_html');
    }

    public static function hostile(): array
    {
        return [
            'an event handler' => ['<img src="x" onerror="alert(1)">'],
            'a script' => ['<script>alert(1)</script>'],
            'a script link' => ['<a href="javascript:alert(1)">a</a>'],
            'a script link broken by a tab' => ["<a href=\"java\tscript:alert(1)\">a</a>"],
            'a script link broken by a line' => ['<a href="java&#10;script:alert(1)">a</a>'],
            'a style that runs' => ['<p style="width:expression(alert(1))">a</p>'],
            'server code' => ['<?php alert(1) ?>'],
            'a comment' => ['<!-- alert(1) -->'],
        ];
    }

    #[DataProvider('hostile')]
    public function test_nothing_that_can_run_is_stored_however_it_is_wrapped(string $html): void
    {
        foreach (['%s', '<section>%s</section>', '<section><article>%s</article></section>', '<p><font><b>%s</b></font></p>', '<svg><g>%s</g></svg>', '<form><custom-tag>%s</custom-tag></form>'] as $wrap) {
            $stored = $this->stored('<p>Karibu</p>'.sprintf($wrap, $html));
            $this->assertStringContainsString('<p>Karibu</p>', $stored);
            $this->assertStringNotContainsString('alert(1)', $stored, $wrap);
        }
    }

    public function test_what_a_user_wrote_stays_and_a_refused_tag_leaves_its_words(): void
    {
        $text = '<h2>Njia</h2><p>Pinduka <strong>kulia</strong> kwenye <a href="https://ramani.example/?a=1&amp;b=2">ramani</a>, au <a href="/media/1">picha</a>.</p><ul><li>Moja</li></ul>';
        $this->assertSame($text, $this->stored($text));
        $this->assertSame($text, $this->stored("<section><article>{$text}</article></section>"));
    }

    /** One closing tag too many, as pasted text often has: everything after it is kept, and cleaned like the rest. */
    public function test_text_after_a_stray_closing_tag_is_kept_and_cleaned(): void
    {
        foreach (['</div>', '</div></div>', '</section>', '</p>', '</body></html>', '<section></div></section>'] as $stray) {
            $stored = $this->stored("<p>Moja é</p>{$stray}<p>Mbili</p>{$stray}<p>Tatu</p>");
            foreach (['<p>Moja é</p>', '<p>Mbili</p>', '<p>Tatu</p>'] as $kept) {
                $this->assertStringContainsString($kept, $stored, $stray);
            }

            foreach (self::hostile() as $name => [$html]) {
                $stored = $this->stored("<p>Karibu</p>{$stray}{$html}<section>{$html}</section><p>Mwisho</p>");
                $this->assertStringContainsString('<p>Mwisho</p>', $stored, "{$stray} {$name}");
                $this->assertStringNotContainsString('alert(1)', $stored, "{$stray} {$name}");
            }
        }
        $this->assertSame('<p>a</p><p>b</p>', $this->stored('<p>a</p></div><p>b</p>'));
    }
}
