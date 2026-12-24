<?php

namespace App\Modules\Custom\Work\Scenarios\Seeders;

use App\Modules\Custom\Work\Scenarios\Messages\IdCardPrintedMessage;
use App\Modules\Custom\Work\Scenarios\Messages\SignInCodeMessage;
use App\Modules\Kernel\Content\Menus\MenusModel;
use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Messages\NotificationMappings\NotificationMappingsModel;
use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;

/**
 * The example product's rows in the platform's tables, by key so a second run changes nothing: its permission, a
 * location type every organization shares, a settings group, a notification users follow, the sign-in code on the
 * chat channel too, and the Media menu entry renamed.
 */
class ScenariosSeeder extends Seeder
{
    public function run(): void
    {
        Helpers::savePermission(['name' => 'Scenarios.printIdCard', 'title' => 'Print ID cards', 'description' => 'Print a user’s ID card', 'module' => 'Scenarios']);

        LocationTypesModel::query()->withoutGlobalScopes()->firstOrCreate(['code' => 'KIOSK', 'organization_id' => null], ['name' => 'KIOSK', 'color' => 'teal', 'created_by_id' => UsersModel::SYSTEM]);

        SettingsModel::query()->withoutGlobalScopes()->firstOrCreate(['key' => 'scenarios_card_footer', 'organization_id' => null], [
            'group' => 'scenarios', 'label' => 'ID card footer', 'value' => null, 'type' => 'string', 'default_value' => 'Return this card at the gate.',
            'validation_rules' => 'nullable|string|max:80', 'is_public' => false, 'is_readonly' => false, 'sort_order' => 1,
            'description' => 'The line printed at the foot of every ID card.', 'created_by_id' => UsersModel::SYSTEM,
        ]);

        $printed = NotificationActionsModel::query()->firstOrCreate(['action_key' => 'scenarios.id_card_printed'], [
            'label' => 'ID card printed', 'module' => 'Scenarios', 'description' => 'An ID card was printed for a user.', 'is_active' => true, 'is_subscribable' => true, 'created_by_id' => UsersModel::SYSTEM,
        ]);
        NotificationMappingsModel::query()->firstOrCreate(['notification_action_id' => $printed->id, 'channel' => 'inapp'], ['mailable_class' => IdCardPrintedMessage::class, 'is_active' => true, 'created_by_id' => UsersModel::SYSTEM]);

        $otp = NotificationActionsModel::query()->where('action_key', 'auth.otp_sent')->first();
        if ($otp) {
            NotificationMappingsModel::query()->firstOrCreate(['notification_action_id' => $otp->id, 'channel' => 'chat'], ['mailable_class' => SignInCodeMessage::class, 'is_active' => true, 'created_by_id' => UsersModel::SYSTEM]);
        }

        // renamed as a user would in Menu Management: a row no longer the system's is left alone by later seeds
        MenusModel::query()->where('module_route', 'like', 'module:Media:%')->update(['title' => 'Files', 'updated_by_id' => UsersModel::DEVELOPER]);
    }
}
