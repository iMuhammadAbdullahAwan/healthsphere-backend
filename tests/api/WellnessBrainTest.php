<?php

namespace Tests\Api;

use App\Models\DeviceReadingModel;
use App\Models\ExerciseLogModel;
use App\Models\FoodLogModel;
use App\Models\ScheduleLogModel;
use App\Models\ScheduleModel;
use App\Models\StepSessionModel;
use App\Models\WellnessModel;
use Tests\Support\Api\ApiTestCase;

/**
 * Phase 6 regression tests: no fabricated score when a domain (or the whole
 * user) has no data, only-domains-with-data contribute (renormalized),
 * zero-valued-but-real readings are distinct from missing data, and every
 * domain query stays user-scoped.
 *
 * @internal
 */
final class WellnessBrainTest extends ApiTestCase
{
    private function wellnessStatus(int $userId)
    {
        return $this->apiGet('api/wellness/status', $userId);
    }

    private function createCompletedScheduleLog(int $userId): void
    {
        $scheduleId = (new ScheduleModel())->insert([
            'user_id' => $userId, 'schedule_type' => 'water', 'title' => 'Drink water',
            'start_date' => date('Y-m-d'), 'start_time' => '08:00',
            'repeat_type' => 'daily', 'end_condition' => 'never',
        ], true);

        (new ScheduleLogModel())->insert([
            'schedule_id' => $scheduleId, 'user_id' => $userId, 'status' => 'completed',
            'scheduled_for' => date('Y-m-d H:i:s'), 'completed_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function testBrandNewUserWithNoDataGetsInsufficientDataState(): void
    {
        $user = $this->createUser();

        $result = $this->wellnessStatus($user['id']);
        $result->assertStatus(200);
        $body = json_decode($result->response()->getBody(), true)['data'];

        $this->assertFalse($body['has_sufficient_data']);
        $this->assertNull($body['overall_score']);
        $this->assertSame('insufficient_data', $body['health_status']);
        foreach ($body['domains'] as $domain) {
            $this->assertFalse($domain['has_data']);
            $this->assertNull($domain['score']);
        }
    }

    public function testOnlyActivityDataContributesFullWeightToOverallScore(): void
    {
        $user = $this->createUser(['daily_step_goal' => 1000]);
        (new StepSessionModel())->insert([
            'user_id' => $user['id'], 'steps' => 1000, 'distance_km' => 0.7,
            'duration_seconds' => 600, 'calories' => 40,
            'started_at' => date('Y-m-d H:i:s'), 'tracking_date' => date('Y-m-d'), 'source' => 'manual',
        ]);

        $body = json_decode($this->wellnessStatus($user['id'])->response()->getBody(), true)['data'];

        $this->assertTrue($body['has_sufficient_data']);
        $this->assertTrue($body['domains']['activity']['has_data']);
        $this->assertFalse($body['domains']['metabolic']['has_data']);
        $this->assertFalse($body['domains']['routine']['has_data']);
        $this->assertFalse($body['domains']['nutrition']['has_data']);
        // Only activity has data, so overall == activity's own score.
        $this->assertSame($body['domains']['activity']['score'], $body['overall_score']);
    }

    public function testOnlyNutritionDataContributesFullWeight(): void
    {
        $user = $this->createUser();
        (new FoodLogModel())->insert([
            'user_id' => $user['id'], 'food_name' => 'Salad', 'calories' => 300,
            'meal_type' => 'lunch', 'consumed_at' => date('Y-m-d H:i:s'),
        ]);

        $body = json_decode($this->wellnessStatus($user['id'])->response()->getBody(), true)['data'];

        $this->assertTrue($body['has_sufficient_data']);
        $this->assertTrue($body['domains']['nutrition']['has_data']);
        $this->assertSame($body['domains']['nutrition']['score'], $body['overall_score']);
    }

    public function testOnlyRoutineDataContributesFullWeight(): void
    {
        $user = $this->createUser();
        $this->createCompletedScheduleLog($user['id']);

        $body = json_decode($this->wellnessStatus($user['id'])->response()->getBody(), true)['data'];

        $this->assertTrue($body['domains']['routine']['has_data']);
        $this->assertSame($body['domains']['routine']['score'], $body['overall_score']);
    }

    public function testOnlyMetabolicDataContributesFullWeight(): void
    {
        $user = $this->createUser();
        (new DeviceReadingModel())->insert([
            'user_id' => $user['id'], 'device_name' => 'Glucometer', 'reading_value' => 95,
            'reading_unit' => 'mg/dL', 'status' => 'normal', 'recorded_at' => date('Y-m-d H:i:s'),
        ]);

        $body = json_decode($this->wellnessStatus($user['id'])->response()->getBody(), true)['data'];

        $this->assertTrue($body['domains']['metabolic']['has_data']);
        $this->assertSame($body['domains']['metabolic']['score'], $body['overall_score']);
    }

    public function testTwoDomainsWithDataAreRenormalizedAcrossJustThoseTwo(): void
    {
        $user = $this->createUser(['daily_step_goal' => 1000]);
        (new StepSessionModel())->insert([
            'user_id' => $user['id'], 'steps' => 1000, 'distance_km' => 0.7,
            'duration_seconds' => 600, 'calories' => 40,
            'started_at' => date('Y-m-d H:i:s'), 'tracking_date' => date('Y-m-d'), 'source' => 'manual',
        ]);
        (new FoodLogModel())->insert([
            'user_id' => $user['id'], 'food_name' => 'Salad', 'calories' => 300,
            'meal_type' => 'lunch', 'consumed_at' => date('Y-m-d H:i:s'),
        ]);

        $body = json_decode($this->wellnessStatus($user['id'])->response()->getBody(), true)['data'];

        $this->assertTrue($body['domains']['activity']['has_data']);
        $this->assertTrue($body['domains']['nutrition']['has_data']);
        $this->assertFalse($body['domains']['metabolic']['has_data']);
        $this->assertFalse($body['domains']['routine']['has_data']);

        // Weights 0.30 (activity) and 0.20 (nutrition) renormalized to 0.6/0.4.
        $expected = (int) round(
            $body['domains']['activity']['score'] * (0.30 / 0.50)
            + $body['domains']['nutrition']['score'] * (0.20 / 0.50)
        );
        $this->assertSame($expected, $body['overall_score']);
    }

    public function testAllDomainsWithDataProducesAFullyWeightedScore(): void
    {
        $user = $this->createUser(['daily_step_goal' => 1000]);
        (new DeviceReadingModel())->insert([
            'user_id' => $user['id'], 'device_name' => 'Glucometer', 'reading_value' => 95,
            'reading_unit' => 'mg/dL', 'status' => 'normal', 'recorded_at' => date('Y-m-d H:i:s'),
        ]);
        $this->createCompletedScheduleLog($user['id']);
        (new FoodLogModel())->insert([
            'user_id' => $user['id'], 'food_name' => 'Salad', 'calories' => 300,
            'meal_type' => 'lunch', 'consumed_at' => date('Y-m-d H:i:s'),
        ]);
        (new StepSessionModel())->insert([
            'user_id' => $user['id'], 'steps' => 1000, 'distance_km' => 0.7,
            'duration_seconds' => 600, 'calories' => 40,
            'started_at' => date('Y-m-d H:i:s'), 'tracking_date' => date('Y-m-d'), 'source' => 'manual',
        ]);

        $body = json_decode($this->wellnessStatus($user['id'])->response()->getBody(), true)['data'];

        $this->assertTrue($body['has_sufficient_data']);
        foreach ($body['domains'] as $domain) {
            $this->assertTrue($domain['has_data']);
        }
        $this->assertIsInt($body['overall_score']);
        $this->assertContains($body['health_status'], ['optimal', 'fair', 'guarded', 'critical']);
    }

    public function testZeroValuedActivityReadingIsNotTreatedAsNoData(): void
    {
        $user = $this->createUser();
        // A real session that legitimately recorded 0 steps (e.g. logged by
        // mistake or a very short session) — a row exists, so this is real
        // (if unremarkable) data, not "no data".
        (new StepSessionModel())->insert([
            'user_id' => $user['id'], 'steps' => 0, 'distance_km' => 0,
            'duration_seconds' => 5, 'calories' => 0,
            'started_at' => date('Y-m-d H:i:s'), 'tracking_date' => date('Y-m-d'), 'source' => 'manual',
        ]);

        $body = json_decode($this->wellnessStatus($user['id'])->response()->getBody(), true)['data'];

        $this->assertTrue($body['domains']['activity']['has_data']);
        $this->assertSame(0, $body['domains']['activity']['score']);
        $this->assertTrue($body['has_sufficient_data']);
    }

    public function testWellnessDataIsIsolatedPerUser(): void
    {
        $userA = $this->createUser();
        $userB = $this->createUser();

        (new DeviceReadingModel())->insert([
            'user_id' => $userA['id'], 'device_name' => 'Glucometer', 'reading_value' => 95,
            'reading_unit' => 'mg/dL', 'status' => 'normal', 'recorded_at' => date('Y-m-d H:i:s'),
        ]);

        $bodyB = json_decode($this->wellnessStatus($userB['id'])->response()->getBody(), true)['data'];
        $this->assertFalse($bodyB['has_sufficient_data'], "User B must not see user A's wellness data");
    }

    public function testTrendIsStableWhenThereIsNoPriorSnapshot(): void
    {
        $user = $this->createUser();
        (new DeviceReadingModel())->insert([
            'user_id' => $user['id'], 'device_name' => 'Glucometer', 'reading_value' => 95,
            'reading_unit' => 'mg/dL', 'status' => 'normal', 'recorded_at' => date('Y-m-d H:i:s'),
        ]);

        $body = json_decode($this->wellnessStatus($user['id'])->response()->getBody(), true)['data'];
        $this->assertSame('stable', $body['trend']);
    }

    public function testSufficientDataCreatesASnapshotButInsufficientDataDoesNot(): void
    {
        $sufficientUser = $this->createUser();
        (new DeviceReadingModel())->insert([
            'user_id' => $sufficientUser['id'], 'device_name' => 'Glucometer', 'reading_value' => 95,
            'reading_unit' => 'mg/dL', 'status' => 'normal', 'recorded_at' => date('Y-m-d H:i:s'),
        ]);
        $this->wellnessStatus($sufficientUser['id']);

        $emptyUser = $this->createUser();
        $this->wellnessStatus($emptyUser['id']);

        $wellnessModel = new WellnessModel();
        $this->assertNotEmpty($wellnessModel->where('user_id', $sufficientUser['id'])->findAll());
        $this->assertEmpty($wellnessModel->where('user_id', $emptyUser['id'])->findAll());
    }
}
