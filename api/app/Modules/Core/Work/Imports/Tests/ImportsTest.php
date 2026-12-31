<?php

namespace App\Modules\Core\Work\Imports\Tests;

use App\Modules\Core\Work\Imports\ImportMappingsModel;
use App\Modules\Core\Work\Imports\Services\ImportFile;
use App\Modules\Core\Work\Imports\Tests\Fixture\ImportThingsModel;
use App\Modules\Core\Work\Reports\ReportsModel;
use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Access\Auth\Services\Auth\PhoneAsStored;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Support\Helpers;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * A module's import, end to end, on a module that declares an import block (the fixture "ImportThings"): the file
 * read and mapped (and the mapping remembered), unknown and ambiguous values asked once, the check, then the run:
 * new, updated, skipped and wrong rows, a blank cell that never clears a value, the rows that did not go in given
 * back as a file with why, "import nothing", a scoped list's fixed location, the row limit, Excel, and permissions.
 */
class ImportsTest extends TestCase
{
    use WorksInOrganizations;

    private const MODULE = 'ImportThings';

    private LocationsModel $org;

    private LocationsModel $arusha;

    private array $as;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->createTestTable('import_things', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('name')->unique();
            $t->string('kind')->nullable();
            $t->foreignId('owner_id')->nullable();
            $t->foreignId('location_id');
            $t->string('notes')->nullable();
            $t->foreignId('created_by_id')->nullable();
            $t->timestamps();
        });
        $this->registerFixture();
        Helpers::savePermission(['name' => 'ImportThings.import', 'title' => 'Import things', 'description' => 'Import things', 'module' => self::MODULE, 'created_by_id' => 1]);
        MainRoles::syncPermissions(); // owner and admin hold every permission, the new one too
        app(EffectivePermissionService::class)->bump();

        $this->org = $this->makeOrganization('Kilima Retail');
        $this->arusha = CurrentOrganization::instance()->outside(fn () => LocationsModel::factory()->create(['name' => 'Arusha Branch', 'code' => 'ARU', 'parent_id' => $this->org->id]));
        $owner = $this->makeUserIn($this->org, 'owner', userAttributes: ['name' => 'Amina Juma', 'email' => 'amina@kilima.test']);
        $this->makeUserIn($this->org, 'editor', userAttributes: ['name' => 'Omari Said', 'email' => 'omari@kilima.test']);
        $this->as = $this->asUserIn($owner, $this->org);
    }

    protected function tearDown(): void
    {
        ModuleRegistry::flush();
        parent::tearDown();
    }

    /** The fixture module, as the loader would find it: its import block names its fields, references and match. */
    private function registerFixture(array $import = []): void
    {
        ModuleRegistry::flush();
        $all = ModuleRegistry::all();
        $all[self::MODULE] = [
            'key' => self::MODULE, 'tier' => 'Custom', 'group' => 'Work', 'enabled' => true, 'description' => 'Import test things',
            'namespace' => 'App\\Modules\\Core\\Work\\Imports\\Tests\\Fixture', 'path' => 'Fixture', 'dir' => __DIR__.'/Fixture', 'type' => 'module',
            'manifest' => [
                'key' => self::MODULE,
                'references' => ['owner_id' => ['module' => 'Users', 'label' => 'name'], 'location_id' => ['module' => 'Locations', 'label' => 'name']],
                'form_context' => ['location_id' => 'Locations'],
                'import' => $import + [
                    'fields' => [
                        ['key' => 'name', 'label' => 'things.name', 'required' => true],
                        ['key' => 'kind', 'label' => 'things.kind', 'choices' => ['small', 'large']],
                        ['key' => 'owner_id', 'label' => 'things.owner', 'by' => ['email', 'name']],
                        ['key' => 'location_id', 'label' => 'things.location', 'required' => true, 'by' => ['name', 'code']],
                        ['key' => 'notes', 'label' => 'things.notes'],
                    ],
                    'match' => ['name'],
                ],
            ],
        ];
        (new \ReflectionProperty(ModuleRegistry::class, 'all'))->setValue(null, $all);
    }

    private function csv(string $text, string $name = 'things.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $text);
    }

    private function read(UploadedFile $file): array
    {
        return $this->post('/api/imports/ImportThings/read', ['file' => $file], $this->as)->assertOk()->json('data');
    }

    public function test_a_file_is_read_mapped_checked_and_imported_as_a_run_with_its_rows_given_back(): void
    {
        ImportThingsModel::query()->create(['name' => 'Kettle', 'kind' => 'small', 'location_id' => $this->arusha->id, 'notes' => 'kept']);
        $file = "\xEF\xBB\xBFName;Kind;Owner;Location;Notes\nKettle;large;;ARU;\nLamp;small;amina@kilima.test;Arusha Branch;by the door\nDesk;huge;;Arusha Branch;\nChair;;Omari Said;Arusa;\n";

        $read = $this->read($this->csv($file));
        $this->assertSame(['Name', 'Kind', 'Owner', 'Location', 'Notes'], $read['headers']);
        $this->assertSame(4, $read['rows']);
        $this->assertSame(['Name' => 'name', 'Kind' => 'kind', 'Owner' => null, 'Location' => null, 'Notes' => 'notes'], $read['mapping']); // by key; labels unknown here
        $mapping = ['Name' => 'name', 'Kind' => 'kind', 'Owner' => 'owner_id', 'Location' => 'location_id', 'Notes' => 'notes'];
        $plan = ['token' => $read['token'], 'mapping' => $mapping];

        $values = $this->postJson('/api/imports/ImportThings/values', $plan, $this->as)->assertOk()->json('data.values');
        $this->assertEqualsCanonicalizing([['kind', 'huge', 1, 'unknown'], ['location_id', 'Arusa', 1, 'unknown']],
            array_map(fn ($v) => [$v['field'], $v['value'], $v['rows'], $v['state']], $values));
        $this->assertSame(['small', 'large'], array_column(collect($values)->firstWhere('field', 'kind')['options'], 'label'));

        // the user says "Arusa" means Arusha Branch; "huge" is left: that row is wrong
        $plan += ['values' => ['location_id' => ['Arusa' => $this->arusha->id]], 'exists' => 'update', 'wrong' => 'skip'];
        $check = $this->postJson('/api/imports/ImportThings/check', $plan, $this->as)->assertOk()->json('data');
        $this->assertSame([4, 2, 1, 1], [$check['rows'], $check['new'], $check['existing'], $check['wrong']]);
        $this->assertSame(4, $check['wrong_rows'][0]['row']); // Desk: the header is row 1
        $this->assertStringContainsString('"huge" does not exist. Choices: small, large', $check['wrong_rows'][0]['why']);
        $this->assertSame(1, ImportThingsModel::query()->count()); // the check wrote nothing

        $run = $this->postJson('/api/imports/ImportThings/start', $plan, $this->as)->assertStatus(202)->json('data');
        $run = $this->getJson("/api/reports/runs/{$run['uuid']}", $this->as)->assertOk()->json('data');
        $this->assertSame('completed', $run['status'], (string) $run['error_message']);
        $this->assertSame([2, 1, 0, 1], [$run['result']['done'], $run['result']['updated'], $run['result']['skipped_existing'], $run['result']['wrong']]);
        $kettle = ImportThingsModel::query()->where('name', 'Kettle')->first();
        $this->assertSame(['large', 'kept'], [$kettle->kind, $kettle->notes]); // updated; its blank Notes cell cleared nothing
        $this->assertSame($this->arusha->id, (int) ImportThingsModel::query()->where('name', 'Chair')->value('location_id'));
        $this->assertNotNull(ImportThingsModel::query()->where('name', 'Lamp')->value('owner_id'));

        $rows = $this->get("/api/reports/runs/{$run['uuid']}/download", $this->as)->assertOk();
        $this->assertStringContainsString('not imported.csv', (string) $rows->headers->get('content-disposition'));
        $text = $rows->streamedContent();
        $this->assertStringContainsString('"Name","Kind","Owner","Location","Notes","Why"', $text);
        $this->assertStringContainsString('"Desk","huge"', $text);
        $this->assertSame([], Storage::disk('local')->allFiles('imports')); // the kept file is gone

        // the mapping is remembered: the same headers map themselves next time
        $this->assertSameIgnoringKeyOrder($mapping, ImportMappingsModel::query()->value('mapping'));
        $this->assertSame($mapping, $this->read($this->csv($file))['mapping']);
    }

    public function test_import_nothing_imports_nothing_when_a_row_is_wrong_and_skip_leaves_existing_records(): void
    {
        ImportThingsModel::query()->create(['name' => 'Kettle', 'kind' => 'small', 'location_id' => $this->arusha->id]);
        $read = $this->read($this->csv("name,kind,location_id\nKettle,large,ARU\nLamp,small,ARU\nDesk,huge,ARU\n"));
        $plan = ['token' => $read['token'], 'mapping' => ['name' => 'name', 'kind' => 'kind', 'location_id' => 'location_id'], 'exists' => 'skip', 'wrong' => 'nothing'];

        $run = $this->postJson('/api/imports/ImportThings/start', $plan, $this->as)->assertStatus(202)->json('data');
        $run = ReportsModel::query()->where('uuid', $run['uuid'])->firstOrFail();
        $this->assertSame('failed', $run->status);
        $this->assertStringContainsString('Nothing was imported: 1 row is wrong', (string) $run->error_message);
        $this->assertSame(['Kettle'], ImportThingsModel::query()->pluck('name')->all()); // Lamp did not go in either
        $this->assertSame('small', ImportThingsModel::query()->value('kind')); // skipped, as asked
        $this->get("/api/reports/runs/{$run->uuid}/download", $this->as)->assertOk(); // its rows, with why, still come back
    }

    public function test_a_scoped_list_fixes_its_location_and_a_branch_user_never_reaches_another_branch(): void
    {
        $moshi = CurrentOrganization::instance()->outside(fn () => LocationsModel::factory()->create(['name' => 'Moshi Branch', 'code' => 'MOS', 'parent_id' => $this->org->id]));
        $read = $this->read($this->csv("name,location_id\nLamp,Moshi Branch\nDesk,\n"));
        $plan = ['token' => $read['token'], 'mapping' => ['name' => 'name', 'location_id' => 'location_id'], 'context' => ['lock' => ['location_id' => $this->arusha->uuid]], 'wrong' => 'skip'];
        $this->postJson('/api/imports/ImportThings/start', $plan, $this->as)->assertStatus(202);
        $this->assertSame([$this->arusha->id, $this->arusha->id], ImportThingsModel::query()->orderBy('id')->pluck('location_id')->map(fn ($v) => (int) $v)->all()); // the fixed location wins

        // an admin of Arusha alone: Moshi is not theirs, so it does not resolve
        $branch = $this->makeUserIn($this->org, 'admin', location: $this->arusha);
        $as = $this->asUserIn($branch, $this->org);
        $read = $this->post('/api/imports/ImportThings/read', ['file' => $this->csv("name,location_id\nStool,MOS\n")], $as)->assertOk()->json('data');
        $this->postJson('/api/imports/ImportThings/values', ['token' => $read['token'], 'mapping' => ['name' => 'name', 'location_id' => 'location_id']], $as)
            ->assertOk()->assertJsonPath('data.values.0.value', 'MOS')->assertJsonPath('data.values.0.state', 'unknown');
    }

    public function test_a_file_over_the_row_limit_is_refused_with_its_count_and_excel_is_read(): void
    {
        SettingsModel::query()->where('key', 'import_rows_limit')->update(['value' => '2']);
        SettingsModel::bustCache();
        $this->post('/api/imports/ImportThings/read', ['file' => $this->csv("name\na\nb\nc\n")], $this->as)
            ->assertStatus(422)->assertJsonPath('message', 'The file has 3 rows; an import takes at most 2. Split it into smaller files.');

        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray([['Name', 'Location'], ['Lamp', 'ARU']]);
        $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        (new Xlsx($book))->save($path);
        $read = $this->read(new UploadedFile($path, 'things.xlsx', null, null, true));
        $this->assertSame([['Name', 'Location'], 1], [$read['headers'], $read['rows']]);
    }

    public function test_only_a_module_with_an_import_block_imports_and_only_for_who_holds_its_permission(): void
    {
        $this->get('/api/imports/Roles/template', $this->as)->assertNotFound();
        $viewer = $this->asUserIn($this->makeUserIn($this->org, 'viewer'), $this->org);
        $this->get('/api/imports/ImportThings/template', $viewer)->assertForbidden();

        $template = $this->get('/api/imports/ImportThings/template', $this->as)->assertOk();
        $this->assertStringContainsString('.xlsx', (string) $template->headers->get('content-disposition'));

        // a token is its uploader's own
        $token = $this->read($this->csv("name\nLamp\n"))['token'];
        $other = $this->asUserIn($this->makeUserIn($this->org, 'admin'), $this->org);
        $this->postJson('/api/imports/ImportThings/check', ['token' => $token, 'mapping' => ['name' => 'name']], $other)->assertStatus(422);
    }

    /** The fixture's create and edit can wait (their routes and permissions, as a module has them), and an admin who asks. */
    private function whereSavesWait(string ...$keys): array
    {
        foreach (['create' => 'post', 'edit' => 'put'] as $key => $method) {
            Route::middleware(["permission:ImportThings.{$key}"])->{$method}("api/import-things/{$key}", fn () => null);
            Helpers::savePermission(['name' => "ImportThings.{$key}", 'title' => ucfirst($key), 'description' => ucfirst($key), 'module' => self::MODULE, 'created_by_id' => 1]);
        }
        MainRoles::syncPermissions();
        app(EffectivePermissionService::class)->bump();
        foreach ($keys as $key) {
            $this->postJson("/api/request-types/actions/ImportThings.{$key}/active", ['active' => true], $this->as)->assertOk();
        }

        return $this->fresh($this->makeUserIn($this->org, 'admin', userAttributes: ['name' => 'Rehema Mrema']));
    }

    private function fresh($user): array
    {
        $this->app['auth']->forgetGuards();

        return $this->asUserIn($user, $this->org);
    }

    private function decide(string $request, string $decision): array
    {
        $this->app['auth']->forgetGuards();
        $this->postJson("/api/requests/{$request}/act", ['decision' => $decision, 'comment' => 'Because'], $this->as)->assertOk();

        return $this->getJson("/api/requests/{$request}/view", $this->as)->assertOk()->json('data');
    }

    public function test_a_file_whose_records_wait_for_approval_is_one_request_and_goes_in_once_approved(): void
    {
        $rehema = $this->whereSavesWait('create');
        $start = function (array $more = [], string $rows = "Lamp,ARU\nDesk,ARU\n") use ($rehema) {
            $this->app['auth']->forgetGuards();
            $token = $this->post('/api/imports/ImportThings/read', ['file' => $this->csv("name,location_id\n{$rows}")], $rehema)->assertOk()->json('data.token');

            return $this->postJson('/api/imports/ImportThings/start', ['token' => $token, 'mapping' => ['name' => 'name', 'location_id' => 'location_id'], 'exists' => 'update'] + $more, $rehema);
        };
        $ask = ['_approval' => ['note' => 'New stock']];

        $held = $start()->assertStatus(409)->json('data');
        $this->assertSame([true, 'ImportThings.create', 'things.csv: 2 rows', 2, 'Lamp', false], [$held['approval'], $held['action'], $held['label'], $held['rows']['count'], $held['rows']['first'][0]['label'], $held['rows']['asked_next']]);
        $start([], "Lamp,Nowhere\n")->assertStatus(202); // nothing of it would go in: the run says so, there is nothing to approve
        $this->assertSame(0, ImportThingsModel::query()->count());

        // rejected: nothing goes in, and its file is gone; a file a request waits with outlives the day
        $no = $start($ask)->assertStatus(202)->json('data.approval_request.uuid');
        $this->travel(3)->days();
        ImportFile::prune();
        $this->assertNotSame([], Storage::disk('local')->allFiles('imports'));
        $this->decide($no, 'reject');
        $this->assertSame([0, 0], [ImportThingsModel::query()->count(), count(array_filter(Storage::disk('local')->directories('imports'), fn ($d) => Storage::disk('local')->exists("{$d}/held")))]);

        // approved: it goes in as the one who asked; a row that has become a change is not what was approved, once changing waits too
        $yes = $start($ask + ['wrong' => 'skip'])->assertStatus(202)->json('data.approval_request.uuid');
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/request-types/actions/ImportThings.edit/active', ['active' => true], $this->as)->assertOk();
        ImportThingsModel::query()->create(['name' => 'Desk', 'notes' => 'made meanwhile', 'location_id' => $this->org->id]);
        $view = $this->decide($yes, 'approve');
        $this->assertNull($view['not_run_reason']);
        $this->assertSame(['completed', 1, 1], [$view['rows']['outcome']['status'], $view['rows']['outcome']['done'], $view['rows']['outcome']['not_done']]);
        $run = ReportsModel::query()->latest('id')->first();
        $this->assertSame(['completed', 1, 1], [$run->status, $run->result['done'], $run->result['wrong']]);
        $this->assertSame(['made meanwhile', $run->requested_by_id], [ImportThingsModel::query()->where('name', 'Desk')->value('notes'), ImportThingsModel::query()->where('name', 'Lamp')->value('created_by_id')]);
        $this->assertStringContainsString('approval', $run->result['skipped'][0]['reason']);
    }

    public function test_a_file_that_creates_and_changes_while_both_wait_needs_both_approvals(): void
    {
        ImportThingsModel::query()->create(['name' => 'Kettle', 'kind' => 'small', 'location_id' => $this->arusha->id]);
        $rehema = $this->whereSavesWait('create', 'edit');
        $token = $this->post('/api/imports/ImportThings/read', ['file' => $this->csv("name,kind,location_id\nKettle,large,ARU\nLamp,small,ARU\n")], $rehema)->assertOk()->json('data.token');
        $first = $this->postJson('/api/imports/ImportThings/start', ['token' => $token, 'mapping' => ['name' => 'name', 'kind' => 'kind', 'location_id' => 'location_id'], 'exists' => 'update', '_approval' => ['note' => '']], $rehema)->assertStatus(202)->json('data.approval_request.uuid');

        $view = $this->decide($first, 'approve');
        $this->assertSame(1, ImportThingsModel::query()->count()); // creating is approved, changing is not yet
        $this->assertNull($view['rows']['run']);
        $this->decide($view['rows']['next']['uuid'], 'approve');
        $this->assertSame(['large', 2], [ImportThingsModel::query()->where('name', 'Kettle')->value('kind'), ImportThingsModel::query()->count()]);
    }

    public function test_a_row_never_writes_over_someone_with_the_same_name_and_another_phone(): void
    {
        $this->registerFixture(['fields' => [
            ['key' => 'notes', 'label' => 'things.notes', 'normalize' => PhoneAsStored::class], // holds a phone here
            ['key' => 'name', 'label' => 'things.name', 'required' => true],
            ['key' => 'kind', 'label' => 'things.kind', 'choices' => ['small', 'large']],
            ['key' => 'location_id', 'label' => 'things.location', 'required' => true, 'by' => ['name', 'code']],
        ], 'match' => ['notes', 'name']]);
        foreach (['Juma Ally' => '+255754000222', 'Zawadi' => null, 'Omari' => '+255754000333'] as $name => $phone) {
            ImportThingsModel::query()->create(['name' => $name, 'notes' => $phone, 'kind' => 'small', 'location_id' => $this->arusha->id]);
        }
        $read = $this->read($this->csv("name,notes,kind,location_id\nJuma Ally,0754000111,large,ARU\nZawadi,0754000444,large,ARU\nOmari Said,0754 000 333,large,ARU\n"));
        $plan = ['token' => $read['token'], 'mapping' => ['name' => 'name', 'notes' => 'notes', 'kind' => 'kind', 'location_id' => 'location_id'], 'exists' => 'update', 'wrong' => 'skip'];

        $run = $this->postJson('/api/imports/ImportThings/start', $plan, $this->as)->assertStatus(202)->json('data');

        $result = $this->getJson("/api/reports/runs/{$run['uuid']}", $this->as)->assertOk()->json('data.result');
        $this->assertSame([2, 1], [$result['updated'], $result['wrong']]); // another Juma Ally: here a name is unique, so the row says so
        $this->assertSame(['Juma Ally' => 'small', 'Zawadi' => 'large', 'Omari Said' => 'large'], ImportThingsModel::query()->orderBy('id')->pluck('kind', 'name')->all());
        $this->assertSame('+255754000222', ImportThingsModel::query()->where('name', 'Juma Ally')->value('notes'));
    }
}
