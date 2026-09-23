<?php

namespace Tests\Api;

use App\Models\ExerciseLogModel;
use Tests\Support\Api\ApiTestCase;

/**
 * Phase 7 regression tests: exercise ("AI Therapist") search now covers
 * exercise_name/notes/count, stays user-scoped, and X-Act-As-User-Id
 * delegation behaves exactly as designed (rejected for a normal user or an
 * unassigned target, honored for an authorized user_admin/super_admin).
 *
 * @internal
 */
final class ExerciseSearchAndIsolationTest extends ApiTestCase
{
    private function logExercise(int $userId, array $overrides = []): int
    {
        return (new ExerciseLogModel())->insert(array_merge([
            'user_id'          => $userId,
            'exercise_name'    => 'Push Ups',
            'count'            => '3 sets of 20',
            'duration_minutes' => 10,
            'calories_burned'  => 50,
            'performed_at'     => date('Y-m-d H:i:s'),
            'notes'            => 'Felt great',
        ], $overrides), true);
    }

    public function testSearchMatchesExerciseName(): void
    {
        $user = $this->createUser();
        $this->logExercise($user['id'], ['exercise_name' => 'Squats']);
        $this->logExercise($user['id'], ['exercise_name' => 'Push Ups']);

        $result = $this->apiGet('api/exercises?search=Squats', $user['id']);
        $data = json_decode($result->response()->getBody(), true)['data'];

        $this->assertCount(1, $data['logs']);
        $this->assertSame('Squats', $data['logs'][0]['exercise_name']);
    }

    public function testSearchMatchesNotes(): void
    {
        $user = $this->createUser();
        $this->logExercise($user['id'], ['exercise_name' => 'Squats', 'notes' => 'legs were sore afterward']);
        $this->logExercise($user['id'], ['exercise_name' => 'Push Ups', 'notes' => 'easy session']);

        $result = $this->apiGet('api/exercises?search=sore', $user['id']);
        $data = json_decode($result->response()->getBody(), true)['data'];

        $this->assertCount(1, $data['logs']);
        $this->assertSame('Squats', $data['logs'][0]['exercise_name']);
    }

    public function testSearchMatchesCount(): void
    {
        $user = $this->createUser();
        $this->logExercise($user['id'], ['exercise_name' => 'Squats', 'count' => '5 sets of 15']);
        $this->logExercise($user['id'], ['exercise_name' => 'Push Ups', 'count' => '3 sets of 20']);

        $result = $this->apiGet('api/exercises?search=' . urlencode('5 sets'), $user['id']);
        $data = json_decode($result->response()->getBody(), true)['data'];

        $this->assertCount(1, $data['logs']);
        $this->assertSame('Squats', $data['logs'][0]['exercise_name']);
    }

    public function testEmptySearchReturnsAllLogs(): void
    {
        $user = $this->createUser();
        $this->logExercise($user['id'], ['exercise_name' => 'Squats']);
        $this->logExercise($user['id'], ['exercise_name' => 'Push Ups']);

        $result = $this->apiGet('api/exercises', $user['id']);
        $data = json_decode($result->response()->getBody(), true)['data'];

        $this->assertCount(2, $data['logs']);
    }

    public function testSearchIsCaseInsensitive(): void
    {
        $user = $this->createUser();
        $this->logExercise($user['id'], ['exercise_name' => 'Squats']);

        $result = $this->apiGet('api/exercises?search=squats', $user['id']);
        $data = json_decode($result->response()->getBody(), true)['data'];

        $this->assertCount(1, $data['logs']);
    }

    public function testSearchStaysUserScoped(): void
    {
        $userA = $this->createUser();
        $userB = $this->createUser();
        $this->logExercise($userA['id'], ['exercise_name' => 'Squats']);
        $this->logExercise($userB['id'], ['exercise_name' => 'Squats']);

        $result = $this->apiGet('api/exercises?search=Squats', $userA['id']);
        $data = json_decode($result->response()->getBody(), true)['data'];

        $this->assertCount(1, $data['logs']);
    }

    public function testListStaysUserScopedWithNoSearch(): void
    {
        $userA = $this->createUser();
        $userB = $this->createUser();
        $this->logExercise($userA['id']);
        $this->logExercise($userB['id']);
        $this->logExercise($userB['id']);

        $result = $this->apiGet('api/exercises', $userA['id']);
        $data = json_decode($result->response()->getBody(), true)['data'];

        $this->assertCount(1, $data['logs']);
    }

    public function testNormalUserCannotActAsAnotherUser(): void
    {
        $normal = $this->createUser();
        $other  = $this->createUser();
        $this->logExercise($other['id']);

        $result = $this->apiGet('api/exercises', $normal['id'], $other['id']);
        $result->assertStatus(403);
    }

    public function testUserAdminCanOnlyActAsAssignedUsers(): void
    {
        $admin      = $this->createUser(['role' => 'user_admin']);
        $unassigned = $this->createUser();

        $result = $this->apiGet('api/exercises', $admin['id'], $unassigned['id']);
        $result->assertStatus(403);
    }

    public function testSuperAdminActAsBehaviorIsValid(): void
    {
        $superAdmin = $this->createUser(['role' => 'super_admin']);
        $target     = $this->createUser();
        $this->logExercise($target['id'], ['exercise_name' => 'Target Only Exercise']);

        $result = $this->apiGet('api/exercises', $superAdmin['id'], $target['id']);
        $result->assertStatus(200);
        $data = json_decode($result->response()->getBody(), true)['data'];
        $this->assertCount(1, $data['logs']);
        $this->assertSame('Target Only Exercise', $data['logs'][0]['exercise_name']);
    }

    public function testExerciseHistoryUnderActAsUserIsCorrectlyScopedToTheManagedUserOnly(): void
    {
        $admin   = $this->createUser(['role' => 'user_admin']);
        $managed = $this->createUser(['managed_by_admin_id' => $admin['id']]);
        $other   = $this->createUser(); // unrelated user, not managed by this admin

        $this->logExercise($managed['id'], ['exercise_name' => 'Managed Exercise']);
        $this->logExercise($other['id'], ['exercise_name' => 'Unrelated Exercise']);

        $result = $this->apiGet('api/exercises', $admin['id'], $managed['id']);
        $result->assertStatus(200);
        $data = json_decode($result->response()->getBody(), true)['data'];

        $this->assertCount(1, $data['logs']);
        $this->assertSame('Managed Exercise', $data['logs'][0]['exercise_name']);
    }
}
