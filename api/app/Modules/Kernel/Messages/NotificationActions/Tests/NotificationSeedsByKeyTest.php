<?php

namespace App\Modules\Kernel\Messages\NotificationActions\Tests;

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Messages\NotificationActions\Seeders\NotificationActionsSeeder;
use App\Modules\Kernel\Messages\NotificationMappings\NotificationMappingsModel;
use App\Modules\Kernel\Messages\NotificationMappings\Seeders\NotificationMappingsSeeder;
use Tests\TestCase;

/**
 * Bootbox's notification actions and their channels are seeded by key, never by id: a product that already keeps its
 * own action at the id where Bootbox adds one still gets Bootbox's action, with its channels on the right action.
 */
class NotificationSeedsByKeyTest extends TestCase
{
    public function test_a_product_action_at_the_same_id_does_not_hide_the_platform_action_or_its_channels(): void
    {
        $data = json_decode((string) file_get_contents(dirname(__DIR__).'/Seeders/NotificationActionsSeederData.json'), true)['data'];
        $mapped = array_column(json_decode((string) file_get_contents(dirname(__DIR__, 2).'/NotificationMappings/Seeders/NotificationMappingsSeederData.json'), true)['data'], 'channel', 'notification_action_id');
        $seed = collect($data)->last(fn ($a) => isset($mapped[$a['id']])); // a Bootbox action with a channel

        // the product's database: Bootbox's action not there yet, the product's own at its id
        $theirs = NotificationActionsModel::query()->where('action_key', $seed['action_key'])->firstOrFail();
        NotificationMappingsModel::query()->where('notification_action_id', $theirs->id)->delete();
        $theirs->forceDelete();
        // a product's own seeded action may sit there already: this test puts its own in its place
        NotificationMappingsModel::query()->where('notification_action_id', $seed['id'])->delete();
        NotificationActionsModel::query()->whereKey($seed['id'])->forceDelete();
        NotificationActionsModel::withoutEvents(fn () => NotificationActionsModel::create(['id' => $seed['id'], 'action_key' => 'stock.transferred', 'label' => 'Stock transferred', 'module' => 'Stock', 'is_active' => true, 'created_by_id' => 1]));

        (new NotificationActionsSeeder)->run();
        (new NotificationMappingsSeeder)->run();

        $added = NotificationActionsModel::query()->where('action_key', $seed['action_key'])->firstOrFail();
        $this->assertNotSame($seed['id'], $added->id);
        $this->assertSame('stock.transferred', NotificationActionsModel::query()->find($seed['id'])->action_key); // the product's, untouched
        $this->assertTrue(NotificationMappingsModel::query()->where('notification_action_id', $added->id)->where('channel', $mapped[$seed['id']])->exists());
        $this->assertFalse(NotificationMappingsModel::query()->where('notification_action_id', $seed['id'])->exists()); // nothing on the product's

        $counts = [NotificationActionsModel::query()->count(), NotificationMappingsModel::query()->count()];
        (new NotificationActionsSeeder)->run();
        (new NotificationMappingsSeeder)->run();
        $this->assertSame($counts, [NotificationActionsModel::query()->count(), NotificationMappingsModel::query()->count()]); // seeding again adds nothing
    }
}
