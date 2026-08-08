<?php

namespace App\Libraries;

use App\Models\NotificationModel;
use App\Models\NotificationUserModel;
use App\Libraries\PushNotificationService;

class NotificationService
{
    protected $notificationModel;
    protected $notificationUserModel;
    protected $pushNotificationService;

    public function __construct()
    {
        $this->notificationModel = new NotificationModel();
        $this->notificationUserModel = new NotificationUserModel();
        $this->pushNotificationService = new PushNotificationService();
    }

    /**
     * Create and send a notification
     *
     * @param array $notificationData Notification data (user_ids, created_by, message, type, link, related_id)
     * @return int|bool Notification ID on success, false on failure
     */
    public function createNotification(array $notificationData)
    {

        $requiredFields = ['user_ids', 'created_by', 'message', 'type'];
        foreach ($requiredFields as $field) {
            if (!isset($notificationData[$field])) {
                log_message('error', "Missing required field: {$field}");
                return false;
            }
        }

        $userIds = is_array($notificationData['user_ids']) ? $notificationData['user_ids'] : [$notificationData['user_ids']];
        log_message('info', "Creating notification for " . count($userIds) . " users");

        // Create the notification record
        $notificationId = $this->notificationModel->insert([
            'created_by' => $notificationData['created_by'],
            'message' => $notificationData['message'],
            'type' => $notificationData['type'],
            'link' => $notificationData['link'] ?? null,
            'related_id' => $notificationData['related_id'] ?? null,
        ]);

        if (!$notificationId) {
            log_message('error', 'Failed to create notification record');
            return false;
        }

        // Create notification_users records and send push notifications
        $successCount = 0;
        foreach ($userIds as $userId) {
            // Insert into pivot table
            $pivotInserted = $this->notificationUserModel->insert([
                'notification_id' => $notificationId,
                'user_id' => $userId,
            ]);

            if ($pivotInserted) {
                $successCount++;

                $this->pushNotificationService->sendToUsers(
                    $userIds,
                    $notificationData['push_title'] ?? 'HealthSphere',
                    $notificationData['message'],
                    [
                        'notification_type' => (string) $notificationData['type'],
                        'related_id' => (string) ($notificationData['related_id'] ?? ''),
                        'notification_id' => (string) $notificationId,
                    ]
                );
            } else {
                log_message('error', "Failed to create pivot record for user {$userId}");
            }
        }
        return $notificationId;
    }
}
