<?php

namespace App\Services;

use App\Models\User;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification as FcmNotification;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Exception\Messaging\Unregistered;

class PushNotificationSender
{
    public function __construct(private Messaging $messaging) {}

    /**
     * @param  \App\Models\User  $user
     * @param  string  $title
     * @param  string  $body
     * @param  string  $type  one of: subscription, share, investment, poll,
     *                        loan, welfare, meeting, tour, notice, security,
     *                        member — matches _routeForType() in the app.
     * @param  array  $extraData  optional extra keys, e.g. ['route' => '/service/loans']
     */
    public function sendToUser(User $user, string $title, string $body, string $type, array $extraData = []): void
    {
        $tokens = $user->deviceTokens()->pluck('token', 'id');

        foreach ($tokens as $tokenId => $token) {
            $message = CloudMessage::withTarget('token', $token)
                ->withNotification(FcmNotification::create($title, $body))
                ->withData(array_merge(['type' => $type], $extraData));

            try {
                $this->messaging->send($message);
            } catch (NotFound|Unregistered) {
                // Token is dead (app uninstalled, token rotated elsewhere) — prune it.
                DeviceToken::destroy($tokenId);
            }
        }
    }
}