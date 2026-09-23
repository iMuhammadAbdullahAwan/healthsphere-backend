<?php

namespace Tests\Api;

use App\Models\ExerciseLogModel;
use Tests\Support\Api\ApiTestCase;

/**
 * Phase 8 regression tests: ExerciseController::delete() performs an
 * immediate hard delete (ExerciseLogModel::$useSoftDeletes = false) with an
 * ownership check — confirms this is correct so "item stays visible until
 * refresh" can be classified as frontend-only with evidence.
 *
 * NOTE: written and verified by code review, but not yet executed — see
 * ScheduleReminderVoiceRemovalTest.php's note on the local MariaDB outage.
 *
 * @internal
 */
final class ExerciseDeleteTest extends ApiTestCase
{
    public function testDeleteRemovesTheRowImmediately(): void
    {
        $user = $this->createUser();
        $id = (new ExerciseLogModel())->insert([
            'user_id' => $user['id'], 'exercise_name' => 'Push Ups', 'performed_at' => date('Y-m-d H:i:s'),
        ], true);

        $this->apiDelete('api/exercises/' . $id, $user['id'])->assertStatus(200);

        $this->assertNull((new ExerciseLogModel())->find($id), 'Row must be gone immediately, not soft-deleted');

        $list = $this->apiGet('api/exercises', $user['id']);
        $data = json_decode($list->response()->getBody(), true)['data'];
        $this->assertCount(0, $data['logs'], 'The very next list call must not return the deleted row');
    }

    public function testOtherUserCannotDeleteSomeoneElsesExerciseLog(): void
    {
        $owner = $this->createUser();
        $attacker = $this->createUser();
        $id = (new ExerciseLogModel())->insert([
            'user_id' => $owner['id'], 'exercise_name' => 'Push Ups', 'performed_at' => date('Y-m-d H:i:s'),
        ], true);

        $this->apiDelete('api/exercises/' . $id, $attacker['id'])->assertStatus(404);
        $this->assertNotNull((new ExerciseLogModel())->find($id));
    }
}
