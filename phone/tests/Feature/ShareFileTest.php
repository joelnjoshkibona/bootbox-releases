<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Native\Mobile\Facades\Share;
use Tests\TestCase;

/** the file viewer hands a record's PDF to the app, which gives it to Android's share list. */
class ShareFileTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('app/shared');
        foreach (glob($this->dir.'/*') ?: [] as $f) {
            unlink($f);
        }
    }

    private function pdf(string $name = 'Quote-QT-0001.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%%EOF\n");
    }

    public function test_a_pdf_is_saved_and_shared(): void
    {
        Share::shouldReceive('file')->once()->withArgs(fn ($title, $text, $path) => $title === 'QT-0001' && $path === $this->dir.'/Quote-QT-0001.pdf');

        $this->post('/app/share-file', ['file' => $this->pdf(), 'title' => 'QT-0001'])->assertOk()->assertJson(['shared' => true]);

        $this->assertFileExists($this->dir.'/Quote-QT-0001.pdf');
    }

    public function test_with_no_title_it_shares_under_the_file_name(): void
    {
        Share::shouldReceive('file')->once()->withArgs(fn ($title) => $title === 'Quote-QT-0001.pdf');

        $this->post('/app/share-file', ['file' => $this->pdf()])->assertOk();
    }

    public function test_the_name_is_cleaned_to_a_plain_pdf_name(): void
    {
        Share::shouldReceive('file')->once();

        $this->post('/app/share-file', ['file' => $this->pdf('../../etc/pass wd.pdf')])->assertOk();

        $this->assertSame(['passwd.pdf'], array_map('basename', glob($this->dir.'/*')));
    }

    public function test_only_a_pdf_or_an_image_is_taken(): void
    {
        Share::shouldReceive('file')->never();

        // a script that calls itself x.pdf, and says application/pdf: the content is read, not the name
        $path = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($path, '<?php echo 1;');
        $this->postJson('/app/share-file', ['file' => new UploadedFile($path, 'x.pdf', 'application/pdf', null, true)])->assertStatus(422);
        $this->postJson('/app/share-file', ['file' => UploadedFile::fake()->create('x.png', 1, 'image/png')])->assertStatus(422); // a "png" that is not one
        $this->postJson('/app/share-file', [])->assertStatus(422);
        $this->assertSame([], glob($this->dir.'/*') ?: []);
    }

    public function test_what_was_shared_a_day_ago_is_deleted(): void
    {
        Share::shouldReceive('file')->once();
        is_dir($this->dir) || mkdir($this->dir, 0700, true);
        file_put_contents($this->dir.'/old.pdf', 'x');
        touch($this->dir.'/old.pdf', time() - 90000);

        $this->post('/app/share-file', ['file' => $this->pdf()])->assertOk();

        $this->assertFileDoesNotExist($this->dir.'/old.pdf');
    }

    public function test_a_photo_is_shared_too_named_as_its_type(): void
    {
        // the file viewer shares a record's photo
        Share::shouldReceive('file')->once();
        $this->post('/app/share-file', ['file' => UploadedFile::fake()->image('site photo.jpg'), 'title' => 'Site'])->assertOk();
        $this->assertSame(['sitephoto.jpg'], array_map('basename', glob($this->dir.'/*')));
    }
}
