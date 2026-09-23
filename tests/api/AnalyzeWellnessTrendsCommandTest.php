<?php

namespace Tests\Api;

use App\Commands\AnalyzeWellnessTrends;
use App\Models\ExerciseLogModel;
use Tests\Support\Api\ApiTestCase;

/**
 * Phase 6 regression test: the wellness:analyze cron command previously
 * referenced a nonexistent `users.status` column and `exercise_logs.logged_at`
 * (the real column is `performed_at`), and inserted a notification with
 * created_by=0 which violates the notifications.created_by foreign key —
 * all of which made every real run fail. This just needs to complete
 * without throwing.
 *
 * @internal
 */
final class AnalyzeWellnessTrendsCommandTest extends ApiTestCase
{
    public function testCommandRunsWithoutErrorAndGeneratesInsights(): void
    {
        $user = $this->createUser();
        (new ExerciseLogModel())->insert([
            'user_id' => $user['id'], 'exercise_name' => 'Walk',
            'duration_minutes' => 20, 'calories_burned' => 80,
            'performed_at' => date('Y-m-d H:i:s'),
        ]);

        $command = new AnalyzeWellnessTrends(service('logger'), service('commands'));

        // Must not throw (this is the actual bug being regression-tested).
        $command->run(['user' => $user['id']]);

        $insights = $this->db->table('user_insights')->where('user_id', $user['id'])->get()->getResultArray();
        $this->assertNotEmpty($insights, 'The command should have written at least one insight');
    }
}
