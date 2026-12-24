<?php

namespace Tests\Conventions;

use App\Modules\Kernel\Users\Users\Services\UsersListService;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Services\BaseService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\Finder\SplFileInfo;
use Tests\TestCase;

/**
 * P83 and P90: services are container instances that take validated data, and modules keep to their tiers. Each rule
 * is a scan of the code, so breaking one fails here.
 */
class ServicesAreInstancesTest extends TestCase
{
    /** @return array<string, SplFileInfo> class => file, for every *Service.php in app/ */
    private function services(): array
    {
        $out = [];
        foreach (File::allFiles(app_path()) as $file) {
            if (str_ends_with($file->getFilename(), 'Service.php') && ! str_contains($file->getPathname(), '/Tests/')) {
                $out[$this->classOf($file)] = $file;
            }
        }

        return $out;
    }

    private function classOf(SplFileInfo $file): string
    {
        return 'App\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
    }

    public function test_no_service_has_a_static_method(): void
    {
        $static = [];
        foreach ($this->services() as $class => $file) {
            if (preg_match_all('/(?:public|protected|private)\s+static\s+function\s+(\w+)/', $file->getContents(), $m)) {
                foreach (array_diff($m[1], ['instance']) as $method) {
                    $static[] = "{$class}::{$method}";
                }
            }
        }
        $this->assertSame([], $static, 'services are container instances (P83); call them with app(X::class)->method()');
    }

    public function test_every_service_resolves_from_the_container(): void
    {
        $services = $this->services();
        $this->assertGreaterThan(200, count($services));
        foreach (array_keys($services) as $class) {
            if ((new \ReflectionClass($class))->isInstantiable()) {
                $this->assertInstanceOf($class, app($class));
            }
        }
    }

    public function test_services_are_never_built_with_new(): void
    {
        $found = [];
        foreach (File::allFiles(app_path()) as $file) {
            if (str_ends_with($file->getFilename(), '.php') && preg_match('/new\s+[A-Z]\w*Service\b/', $file->getContents())) {
                $found[] = $file->getRelativePathname();
            }
        }
        $this->assertSame([], $found, 'resolve services from the container (app(X::class)) so a product can rebind them');
    }

    public function test_a_product_rebinds_a_core_service_without_editing_it(): void
    {
        $this->app->bind(UsersListService::class, fn () => new class extends UsersListService
        {
            public function execute(array $data, bool $export = false, string $format = 'csv', ?Builder $query = null): mixed
            {
                return ['status' => true, 'code' => 200, 'message' => 'the product’s list', 'data' => []];
            }
        });
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));

        $this->getJson('/api/users/list')->assertOk()->assertJsonPath('message', 'the product’s list');
    }

    public function test_base_service_hands_process_only_the_validated_keys(): void
    {
        $service = new class extends BaseService
        {
            public array $seen = [];

            protected function rules(array $data, array $params): array
            {
                return ['name' => ['required', 'string']];
            }

            protected function process(array $valid, array $params): array
            {
                $this->seen = $valid;

                return $this->ok($valid);
            }
        };

        $result = $service->execute(['name' => 'Arusha', 'is_admin' => true], ['parent_id' => 7]);
        $this->assertSame(['name' => 'Arusha', 'parent_id' => 7], $service->seen, 'unknown keys never reach process(); server params do');
        $this->assertTrue($result['status']);

        $this->expectException(ValidationException::class);
        $service->execute([]);
    }

    public function test_only_controllers_and_middleware_read_the_whole_request(): void
    {
        $found = [];
        foreach (File::allFiles(app_path()) as $file) {
            $name = $file->getFilename();
            if (! str_ends_with($name, '.php') || str_ends_with($name, 'Controller.php') || str_ends_with($name, 'Middleware.php') || str_contains($file->getPathname(), '/Http/Middleware/') || str_contains($file->getPathname(), '/Tests/')) {
                continue;
            }
            foreach (preg_split('/\R/', $file->getContents()) as $i => $line) {
                if (str_contains($line, '$request->all()') && ! str_contains($line, 'validator(')) {
                    $found[] = $file->getRelativePathname().':'.($i + 1);
                }
            }
        }
        $this->assertSame([], $found, 'a service or model takes an array the controller passes in, and validates it (P83)');
    }

    public function test_kernel_core_and_platform_never_import_a_custom_module(): void
    {
        $found = [];
        foreach (['Platform', 'Modules/Kernel', 'Modules/Core'] as $dir) {
            foreach (File::allFiles(app_path($dir)) as $file) {
                if (str_contains($file->getContents(), 'App\\Modules\\Custom\\')) {
                    $found[] = $dir.'/'.$file->getRelativePathname();
                }
            }
        }
        $this->assertSame([], $found, 'the core reaches a product only through declarations, events and container bindings');
    }

    public function test_a_kernel_module_never_imports_a_core_modules_controller_or_routes(): void
    {
        $found = [];
        foreach (File::allFiles(app_path('Modules/Kernel')) as $file) {
            if (preg_match('/use App\\\\Modules\\\\Core\\\\[\w\\\\]+Controller;/', $file->getContents())) {
                $found[] = $file->getRelativePathname();
            }
        }
        $this->assertSame([], $found);
    }
}
