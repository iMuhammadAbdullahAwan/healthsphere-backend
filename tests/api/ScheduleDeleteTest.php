<?php

namespace Tests\Api;

use Tests\Support\Api\ApiTestCase;

/**
 * Phase 9 regression tests: DELETE /api/schedules/{id} already existed,
 * authenticated and ownership-checked. These confirm that backend behavior
 * so a "delete button missing" report can be classified as frontend-only
 * with evidence, not assumption.
 *
 * Also covers the follow-up fix for ScheduleModel::deleteUserSchedule():
 * it used to return "success" (and the controller then returned HTTP 200)
 * even when the delete matched zero rows — e.g. another user's or a
 * nonexistent schedule ID — because CI4's Model::delete() reports whether
 * the DELETE query executed, not whether any row matched. It now checks
 * existence first and returns false when nothing was actually removed, so
 * the controller correctly returns 404.
 *
 * @internal
 */
final class ScheduleDeleteTest extends ApiTestCase
{
    private function createWaterSchedule(int $userId): array
    {
        $result = $this->apiPost('api/schedules', [
            'schedule_type'    => 'water',
            'title'            => 'Drink water',
            'start_date'       => date('Y-m-d'),
            'start_time'       => '08:00',
            'repeat_type'      => 'daily',
            'end_condition'    => 'never',
            'reminder_enabled' => 1,
        ], $userId);
        $result->assertStatus(201);

        return json_decode($result->response()->getBody(), true)['data'];
    }

    public function testOwnerCanDeleteTheirSchedule(): void
    {
        $user     = $this->createUser();
        $schedule = $this->createWaterSchedule($user['id']);

        $this->apiDelete('api/schedules/' . $schedule['id'], $user['id'])->assertStatus(200);

        $again = $this->apiGet('api/schedules/' . $schedule['id'], $user['id']);
        $again->assertStatus(404);
    }

    public function testOtherUserCannotDeleteSomeoneElsesSchedule(): void
    {
        $owner    = $this->createUser();
        $attacker = $this->createUser();
        $schedule = $this->createWaterSchedule($owner['id']);

        $this->apiDelete('api/schedules/' . $schedule['id'], $attacker['id'])->assertStatus(404);

        // Still there for the owner.
        $this->apiGet('api/schedules/' . $schedule['id'], $owner['id'])->assertStatus(200);
    }

    public function testDeletingNonexistentScheduleReturnsNotFound(): void
    {
        $user = $this->createUser();

        $this->apiDelete('api/schedules/999999', $user['id'])->assertStatus(404);
    }

    public function testUnauthenticatedDeleteIsRejected(): void
    {
        $result = $this->delete('api/schedules/1');
        $result->assertStatus(401);
    }
}
