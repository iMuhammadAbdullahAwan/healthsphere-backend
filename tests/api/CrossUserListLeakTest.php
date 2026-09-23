<?php

namespace Tests\Api;

use App\Models\ExerciseLogModel;
use App\Models\StepSessionModel;
use Tests\Support\Api\ApiTestCase;

/**
 * Regression tests for a confirmed, severe, pre-existing cross-user data
 * leak discovered while testing Phase 7 (exercise search): both
 * `GET /api/exercises` and `GET /api/steps/sessions` built their query as
 * `$query = $model->where('user_id', $id)`, then computed the pagination
 * total via `(clone $query)->countAllResults()`. Because $query is a Model
 * instance whose builder is a nested object property, PHP's default shallow
 * clone does NOT give an independent builder — the clone shares the exact
 * same builder as $query. countAllResults() resets that shared builder's
 * WHERE conditions by default once it runs, so by the time the real
 * findAll() executed immediately after, the user_id scope (and, for
 * exercises, the search filter) had already been wiped — returning EVERY
 * user's rows to ANY authenticated caller on every single call to either
 * endpoint. This is almost certainly the actual mechanism behind the
 * originally reported "another account's data appearing" symptom, not
 * merely a suspected X-Act-As-User-Id delegation issue.
 *
 * @internal
 */
final class CrossUserListLeakTest extends ApiTestCase
{
    public function testExerciseListNeverReturnsAnotherUsersRows(): void
    {
        $userA = $this->createUser();
        $userB = $this->createUser();

        (new ExerciseLogModel())->insert([
            'user_id' => $userA['id'], 'exercise_name' => 'User A Exercise',
            'performed_at' => date('Y-m-d H:i:s'),
        ]);
        (new ExerciseLogModel())->insert([
            'user_id' => $userB['id'], 'exercise_name' => 'User B Exercise',
            'performed_at' => date('Y-m-d H:i:s'),
        ]);

        $result = $this->apiGet('api/exercises', $userA['id']);
        $data = json_decode($result->response()->getBody(), true)['data'];

        $this->assertCount(1, $data['logs'], 'Must return only this user\'s exercises');
        $this->assertSame('User A Exercise', $data['logs'][0]['exercise_name']);
        $this->assertSame(1, $data['pagination']['total']);
    }

    public function testStepSessionListNeverReturnsAnotherUsersRows(): void
    {
        $userA = $this->createUser();
        $userB = $this->createUser();

        (new StepSessionModel())->insert([
            'user_id' => $userA['id'], 'steps' => 111, 'distance_km' => 0.1,
            'duration_seconds' => 60, 'calories' => 4,
            'started_at' => date('Y-m-d H:i:s'), 'tracking_date' => date('Y-m-d'), 'source' => 'manual',
        ]);
        (new StepSessionModel())->insert([
            'user_id' => $userB['id'], 'steps' => 222, 'distance_km' => 0.2,
            'duration_seconds' => 120, 'calories' => 8,
            'started_at' => date('Y-m-d H:i:s'), 'tracking_date' => date('Y-m-d'), 'source' => 'manual',
        ]);

        $result = $this->apiGet('api/steps/sessions', $userA['id']);
        $data = json_decode($result->response()->getBody(), true)['data'];

        $this->assertCount(1, $data['sessions'], 'Must return only this user\'s step sessions');
        $this->assertSame(111, (int) $data['sessions'][0]['steps']);
        $this->assertSame(1, $data['pagination']['total']);
    }

    /**
     * Phase 15 checklist item ("User A cannot see User B schedules"):
     * ScheduleController::index()/ScheduleModel::getUserSchedules() use a
     * genuinely independent `clone $builder` (a real BaseBuilder instance,
     * not a Model reference), so this one was never affected by the bug
     * above — confirmed directly rather than assumed.
     */
    public function testScheduleListNeverReturnsAnotherUsersRows(): void
    {
        $userA = $this->createUser();
        $userB = $this->createUser();

        $this->apiPost('api/schedules', [
            'schedule_type' => 'water', 'title' => 'User A Schedule',
            'start_date' => date('Y-m-d'), 'start_time' => '08:00',
            'repeat_type' => 'daily', 'end_condition' => 'never', 'reminder_enabled' => 1,
        ], $userA['id'])->assertStatus(201);
        $this->apiPost('api/schedules', [
            'schedule_type' => 'water', 'title' => 'User B Schedule',
            'start_date' => date('Y-m-d'), 'start_time' => '08:00',
            'repeat_type' => 'daily', 'end_condition' => 'never', 'reminder_enabled' => 1,
        ], $userB['id'])->assertStatus(201);

        $result = $this->apiGet('api/schedules', $userA['id']);
        $data = json_decode($result->response()->getBody(), true)['data'];

        $this->assertCount(1, $data['schedules']);
        $this->assertSame('User A Schedule', $data['schedules'][0]['title']);
    }
}
