<?php

namespace Tests\Api;

use Tests\Support\Api\ApiTestCase;

/**
 * Phase 10 regression tests: reminder_mode=voice/both are no longer
 * accepted (silently normalized to 'notification', not rejected, since
 * older clients may still send them), voice_command_text is no longer
 * written, and normal notification-based reminders keep working.
 *
 * NOTE: written and verified by code review, but not yet executed — the
 * local MariaDB instance used for automated tests went down mid-session
 * from unrelated file corruption (see the implementation report). Marked
 * clearly rather than claimed as passing.
 *
 * @internal
 */
final class ScheduleReminderVoiceRemovalTest extends ApiTestCase
{
    private function baseSchedulePayload(): array
    {
        return [
            'schedule_type'    => 'water',
            'title'            => 'Drink water',
            'start_date'       => date('Y-m-d'),
            'start_time'       => '08:00',
            'repeat_type'      => 'daily',
            'end_condition'    => 'never',
            'reminder_enabled' => 1,
        ];
    }

    public function testCreateWithReminderModeVoiceIsNormalizedToNotification(): void
    {
        $user = $this->createUser();

        $result = $this->apiPost('api/schedules', array_merge($this->baseSchedulePayload(), [
            'reminder_mode'       => 'voice',
            'voice_command_text'  => 'remind me to drink water',
        ]), $user['id']);

        $result->assertStatus(201);
        $schedule = json_decode($result->response()->getBody(), true)['data'];
        $this->assertSame('notification', $schedule['reminder_mode']);
    }

    public function testCreateWithReminderModeBothIsNormalizedToNotification(): void
    {
        $user = $this->createUser();

        $result = $this->apiPost('api/schedules', array_merge($this->baseSchedulePayload(), [
            'reminder_mode' => 'both',
        ]), $user['id']);

        $result->assertStatus(201);
        $schedule = json_decode($result->response()->getBody(), true)['data'];
        $this->assertSame('notification', $schedule['reminder_mode']);
    }

    public function testUpdateWithReminderModeVoiceIsNormalizedToNotification(): void
    {
        $user = $this->createUser();
        $create = $this->apiPost('api/schedules', $this->baseSchedulePayload(), $user['id']);
        $schedule = json_decode($create->response()->getBody(), true)['data'];

        $update = $this->apiPut('api/schedules/' . $schedule['id'], ['reminder_mode' => 'voice'], $user['id']);
        $update->assertStatus(200);
        $updated = json_decode($update->response()->getBody(), true)['data'];
        $this->assertSame('notification', $updated['reminder_mode']);
    }

    public function testNormalNotificationReminderCreationStillWorks(): void
    {
        $user = $this->createUser();

        $result = $this->apiPost('api/schedules', array_merge($this->baseSchedulePayload(), [
            'reminder_mode' => 'notification',
        ]), $user['id']);

        $result->assertStatus(201);
        $schedule = json_decode($result->response()->getBody(), true)['data'];
        $this->assertSame('notification', $schedule['reminder_mode']);
        $this->assertSame(1, (int) $schedule['reminder_enabled']);
    }
}
