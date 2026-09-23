<?php

namespace Tests\Api;

use App\Models\ScheduleLogModel;
use Tests\Support\Api\ApiTestCase;

/**
 * Phase 4 regression tests: editing a schedule's date/time/repeat
 * configuration must reconcile already-materialized pending schedule_logs,
 * without touching completed/canceled/historical logs or other users' data.
 *
 * @internal
 */
final class ScheduleEditReconciliationTest extends ApiTestCase
{
    private function createWaterSchedule(int $userId, string $startTime = '08:00'): array
    {
        $result = $this->apiPost('api/schedules', [
            'schedule_type'    => 'water',
            'title'            => 'Drink water',
            'start_date'       => date('Y-m-d'),
            'start_time'       => $startTime,
            'repeat_type'      => 'daily',
            'end_condition'    => 'never',
            // Explicit 0/1: ScheduleController::create() defaults this field
            // to the PHP boolean `true` when omitted, which the model's own
            // `in_list[0,1]` validation rule then rejects. Pre-existing,
            // unrelated bug (not part of this phase's scope) — worked around
            // here rather than fixed.
            'reminder_enabled' => 1,
        ], $userId);

        $result->assertStatus(201);

        return json_decode($result->response()->getBody(), true)['data'];
    }

    public function testUpdatingTodaysScheduleTimeUpdatesPendingLogForToday(): void
    {
        $user     = $this->createUser();
        $schedule = $this->createWaterSchedule($user['id'], '08:00');

        $logModel = new ScheduleLogModel();
        $logModel->insert([
            'schedule_id'   => $schedule['id'],
            'user_id'       => $user['id'],
            'scheduled_for' => date('Y-m-d') . ' 08:00:00',
            'status'        => 'pending',
        ]);

        $update = $this->apiPut('api/schedules/' . $schedule['id'], ['start_time' => '18:30'], $user['id']);
        $update->assertStatus(200);

        $todayLogs = $logModel->where('schedule_id', $schedule['id'])
            ->where('DATE(scheduled_for)', date('Y-m-d'))
            ->findAll();

        $this->assertCount(1, $todayLogs, 'No duplicate pending log should be created');
        $this->assertSame(date('Y-m-d') . ' 18:30:00', $todayLogs[0]['scheduled_for']);
        $this->assertSame('pending', $todayLogs[0]['status']);
    }

    public function testCompletedLogRemainsUnchanged(): void
    {
        $user     = $this->createUser();
        $schedule = $this->createWaterSchedule($user['id'], '08:00');

        $logModel = new ScheduleLogModel();
        $completedId = $logModel->insert([
            'schedule_id'   => $schedule['id'],
            'user_id'       => $user['id'],
            'scheduled_for' => date('Y-m-d') . ' 08:00:00',
            'status'        => 'completed',
            'completed_at'  => date('Y-m-d H:i:s'),
        ], true);

        $this->apiPut('api/schedules/' . $schedule['id'], ['start_time' => '18:30'], $user['id'])
            ->assertStatus(200);

        $completed = $logModel->find($completedId);
        $this->assertSame('completed', $completed['status']);
        $this->assertSame(date('Y-m-d') . ' 08:00:00', $completed['scheduled_for']);
    }

    public function testNonPendingLogRemainsUnchanged(): void
    {
        // Uses 'missed' rather than 'canceled': the schedule_logs.status
        // column's ENUM (2026-01-17-120100_CreateScheduleLogsTable.php)
        // only defines pending/completed/skipped/missed, but
        // ScheduleLogModel's own validation rule additionally allows
        // 'canceled' (ScheduleController::cancel() writes it), which the
        // database silently can't store. That mismatch is a pre-existing
        // bug independent of this phase — reported separately rather than
        // fixed here (out of scope for the schedule-edit-time fix) — so
        // this regression test uses a status the schema actually supports.
        $user     = $this->createUser();
        $schedule = $this->createWaterSchedule($user['id'], '08:00');

        $logModel = new ScheduleLogModel();
        $missedId = $logModel->insert([
            'schedule_id'   => $schedule['id'],
            'user_id'       => $user['id'],
            'scheduled_for' => date('Y-m-d') . ' 08:00:00',
            'status'        => 'missed',
        ], true);

        $this->apiPut('api/schedules/' . $schedule['id'], ['start_time' => '18:30'], $user['id'])
            ->assertStatus(200);

        $missed = $logModel->find($missedId);
        $this->assertSame('missed', $missed['status']);
        $this->assertSame(date('Y-m-d') . ' 08:00:00', $missed['scheduled_for']);
    }

    public function testUpdatingOneUsersScheduleDoesNotTouchAnotherUsersLogs(): void
    {
        $userA = $this->createUser();
        $userB = $this->createUser();

        $scheduleA = $this->createWaterSchedule($userA['id'], '08:00');
        $scheduleB = $this->createWaterSchedule($userB['id'], '08:00');

        $logModel = new ScheduleLogModel();
        $logModel->insert([
            'schedule_id'   => $scheduleA['id'],
            'user_id'       => $userA['id'],
            'scheduled_for' => date('Y-m-d') . ' 08:00:00',
            'status'        => 'pending',
        ]);
        $logB = $logModel->insert([
            'schedule_id'   => $scheduleB['id'],
            'user_id'       => $userB['id'],
            'scheduled_for' => date('Y-m-d') . ' 08:00:00',
            'status'        => 'pending',
        ], true);

        $this->apiPut('api/schedules/' . $scheduleA['id'], ['start_time' => '20:00'], $userA['id'])
            ->assertStatus(200);

        $untouchedB = $logModel->find($logB);
        $this->assertSame(date('Y-m-d') . ' 08:00:00', $untouchedB['scheduled_for']);
    }

    public function testNoDuplicatePendingLogIsCreatedWhenReconciling(): void
    {
        $user     = $this->createUser();
        $schedule = $this->createWaterSchedule($user['id'], '08:00');

        $logModel = new ScheduleLogModel();
        $logModel->insert([
            'schedule_id'   => $schedule['id'],
            'user_id'       => $user['id'],
            'scheduled_for' => date('Y-m-d') . ' 08:00:00',
            'status'        => 'pending',
        ]);
        $logModel->insert([
            'schedule_id'   => $schedule['id'],
            'user_id'       => $user['id'],
            'scheduled_for' => date('Y-m-d', strtotime('+1 day')) . ' 08:00:00',
            'status'        => 'pending',
        ]);

        $this->apiPut('api/schedules/' . $schedule['id'], ['start_time' => '09:15'], $user['id'])
            ->assertStatus(200);

        $all = $logModel->where('schedule_id', $schedule['id'])->findAll();
        $this->assertCount(2, $all);
        foreach ($all as $log) {
            $this->assertStringEndsWith('09:15:00', $log['scheduled_for']);
        }
    }

    public function testUnrelatedFieldUpdateDoesNotDisturbExistingLogs(): void
    {
        $user     = $this->createUser();
        $schedule = $this->createWaterSchedule($user['id'], '08:00');

        $logModel = new ScheduleLogModel();
        $logId = $logModel->insert([
            'schedule_id'   => $schedule['id'],
            'user_id'       => $user['id'],
            'scheduled_for' => date('Y-m-d') . ' 08:00:00',
            'status'        => 'pending',
        ], true);

        $this->apiPut('api/schedules/' . $schedule['id'], ['title' => 'Drink more water'], $user['id'])
            ->assertStatus(200);

        // Same row, untouched (not deleted+recreated) since no timing field changed.
        $log = $logModel->find($logId);
        $this->assertNotNull($log);
        $this->assertSame(date('Y-m-d') . ' 08:00:00', $log['scheduled_for']);
    }
}
