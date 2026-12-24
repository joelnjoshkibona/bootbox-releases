<?php

namespace App\Modules\Custom\Work\Scenarios\Channels;

use App\Modules\Kernel\Messages\Notifications\Channels\ChannelSender;
use App\Modules\Kernel\Messages\Notifications\Channels\DeliveryResult;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use Illuminate\Support\Facades\Http;

/** A chat app's gateway as a delivery channel, beside email, SMS and push: CHAT_GATEWAY_URL in the API's .env (Config/scenarios.php). */
class ChatChannel implements ChannelSender
{
    public function key(): string
    {
        return 'chat';
    }

    public function send(NotificationsModel $notification, array $payload): DeliveryResult
    {
        $gateway = (string) config('scenarios.chat_gateway_url');
        $to = $notification->recipient?->phone;
        if ($gateway === '' || ! $to) {
            return DeliveryResult::failed($gateway === '' ? 'No chat gateway is set.' : 'The user has no phone number.');
        }
        $response = Http::asJson()->post($gateway, ['to' => $to, 'text' => trim(($payload['subject'] ? $payload['subject']."\n" : '').$payload['body_text'])]);

        return $response->successful() ? DeliveryResult::sent((string) $response->json('id')) : DeliveryResult::failed('The chat gateway answered '.$response->status().'.');
    }
}
