<?php

namespace Tests\Api;

use App\Models\StepSessionModel;
use App\Models\StepTrackingSessionModel;
use App\Models\UserModel;
use Tests\Support\Api\ApiTestCase;

/**
 * Phase 5 regression tests: live tracking session vs. saved daily activity
 * separation, finalize-once reconciliation, stale-session rejection,
 * duplicate-write prevention, and user isolation.
 *
 * @internal
 */
final class StepsLiveTrackingTest extends ApiTestCase
{
    protected function createUser(array $overrides = []): array
    {
        $user = parent::createUser($overrides);
        (new UserModel())->update($user['id'], ['step_tracking_enabled' => 1]);
        $user['step_tracking_enabled'] = 1;

        return $user;
    }

    public function testStartCreatesAnActiveSession(): void
    {
        $user = $this->createUser();

        $result = $this->apiPost('api/steps/tracking/start', [], $user['id']);
        $result->assertStatus(200);

        $body = json_decode($result->response()->getBody(), true)['data'];
        $this->assertSame('active', $body['status']);
        $this->assertSame(0, $body['steps']);
    }

    public function testStartingTwiceReturnsTheSameSession(): void
    {
        $user = $this->createUser();

        $first  = json_decode($this->apiPost('api/steps/tracking/start', [], $user['id'])->response()->getBody(), true)['data'];
        $second = json_decode($this->apiPost('api/steps/tracking/start', [], $user['id'])->response()->getBody(), true)['data'];

        $this->assertSame($first['session_id'], $second['session_id'], 'Two simultaneous starts must not create duplicate sessions');
    }

    public function testLiveUpdateAppliesToTheActiveSession(): void
    {
        $user    = $this->createUser();
        $session = $this->startSession($user['id']);

        $result = $this->liveUpdate($user['id'], $session['session_id'], 500, 0.35, 300);
        $result->assertStatus(200);

        $body = json_decode($result->response()->getBody(), true)['data'];
        $this->assertSame(500, $body['steps']);
    }

    public function testRepeatedIdenticalLiveUpdateIsANoOp(): void
    {
        $user    = $this->createUser();
        $session = $this->startSession($user['id']);

        $this->liveUpdate($user['id'], $session['session_id'], 500, 0.35, 300);
        $result = $this->liveUpdate($user['id'], $session['session_id'], 500, 0.35, 300);

        $body = json_decode($result->response()->getBody(), true)['data'];
        $this->assertSame(500, $body['steps']);
    }

    public function testIncreasingLiveUpdateIsAccepted(): void
    {
        $user    = $this->createUser();
        $session = $this->startSession($user['id']);

        $this->liveUpdate($user['id'], $session['session_id'], 500, 0.35, 300);
        $result = $this->liveUpdate($user['id'], $session['session_id'], 900, 0.6, 600);

        $body = json_decode($result->response()->getBody(), true)['data'];
        $this->assertSame(900, $body['steps']);
    }

    public function testDecreasingUpdateWithoutResetFlagDoesNotRegressSteps(): void
    {
        $user    = $this->createUser();
        $session = $this->startSession($user['id']);

        $this->liveUpdate($user['id'], $session['session_id'], 900, 0.6, 600);
        // A stale/duplicate/out-of-order request reporting fewer steps.
        $result = $this->liveUpdate($user['id'], $session['session_id'], 300, 0.2, 200);

        $body = json_decode($result->response()->getBody(), true)['data'];
        $this->assertSame(900, $body['steps'], 'Steps must never silently regress without an explicit reset');
    }

    public function testExplicitResetEstablishesANewBaseline(): void
    {
        $user    = $this->createUser();
        $session = $this->startSession($user['id']);

        $this->liveUpdate($user['id'], $session['session_id'], 900, 0.6, 600);

        $result = $this->apiPatch('api/steps/tracking/live', [
            'session_id'      => $session['session_id'],
            'steps'           => 50,
            'distanceKm'      => 0.03,
            'durationSeconds' => 30,
            'reset'           => true,
        ], $user['id']);
        $result->assertStatus(200);

        $body = json_decode($result->response()->getBody(), true)['data'];
        $this->assertSame(50, $body['steps'], 'An explicit device/session reset must be honored');
    }

    public function testStopFinalizesAndReconcilesIntoSavedLogExactlyOnce(): void
    {
        $user    = $this->createUser();
        $session = $this->startSession($user['id']);
        $this->liveUpdate($user['id'], $session['session_id'], 1200, 0.8, 700);

        $result = $this->apiPost('api/steps/tracking/stop', [
            'session_id'      => $session['session_id'],
            'steps'           => 1200,
            'distanceKm'      => 0.8,
            'durationSeconds' => 700,
        ], $user['id']);
        $result->assertStatus(200);

        $body = json_decode($result->response()->getBody(), true)['data'];
        $this->assertSame('finalized', $body['status']);
        $this->assertNotNull($body['finalized_step_session_id']);

        $stepSessionModel = new StepSessionModel();
        $rows = $stepSessionModel->where('user_id', $user['id'])->findAll();
        $this->assertCount(1, $rows, 'Finalizing must write exactly one saved-log row');
        $this->assertSame(1200, (int) $rows[0]['steps']);
        $this->assertSame('live', $rows[0]['source']);
    }

    public function testFinalizingTwiceDoesNotDoubleReconcile(): void
    {
        $user    = $this->createUser();
        $session = $this->startSession($user['id']);
        $this->liveUpdate($user['id'], $session['session_id'], 1000, 0.7, 600);

        $payload = [
            'session_id'      => $session['session_id'],
            'steps'           => 1000,
            'distanceKm'      => 0.7,
            'durationSeconds' => 600,
        ];
        $this->apiPost('api/steps/tracking/stop', $payload, $user['id'])->assertStatus(200);
        $second = $this->apiPost('api/steps/tracking/stop', $payload, $user['id']);
        $second->assertStatus(200);

        $stepSessionModel = new StepSessionModel();
        $rows = $stepSessionModel->where('user_id', $user['id'])->findAll();
        $this->assertCount(1, $rows, 'A session must never be reconciled into the saved log twice');
    }

    public function testStaleSessionUpdateIsRejected(): void
    {
        $user    = $this->createUser();
        $session = $this->startSession($user['id']);
        $this->apiPost('api/steps/tracking/stop', [
            'session_id' => $session['session_id'], 'steps' => 100, 'distanceKm' => 0.1, 'durationSeconds' => 60,
        ], $user['id']);

        // Now finalized; a live update against it must be rejected, not applied.
        $result = $this->liveUpdate($user['id'], $session['session_id'], 5000, 3, 2000);
        $result->assertStatus(409);
    }

    public function testStaleSessionCannotOverwriteANewerSession(): void
    {
        $user = $this->createUser();

        $old = $this->startSession($user['id']);
        $this->apiPost('api/steps/tracking/stop', [
            'session_id' => $old['session_id'], 'steps' => 200, 'distanceKm' => 0.15, 'durationSeconds' => 120,
        ], $user['id']);

        $new = $this->startSession($user['id']);
        $this->assertNotSame($old['session_id'], $new['session_id']);
        $this->liveUpdate($user['id'], $new['session_id'], 400, 0.3, 200);

        // A late-arriving update tagged with the OLD session id must not
        // touch the new session or resurrect the old one.
        $stale = $this->liveUpdate($user['id'], $old['session_id'], 9999, 9, 9999);
        $stale->assertStatus(409);

        $newSessionNow = $this->apiPost('api/steps/tracking/start', [], $user['id']);
        $body = json_decode($newSessionNow->response()->getBody(), true)['data'];
        $this->assertSame($new['session_id'], $body['session_id']);
        $this->assertSame(400, $body['steps']);
    }

    public function testUserIsolationOnLiveUpdate(): void
    {
        $userA = $this->createUser();
        $userB = $this->createUser();
        $sessionA = $this->startSession($userA['id']);

        $result = $this->liveUpdate($userB['id'], $sessionA['session_id'], 500, 0.3, 300);
        $result->assertStatus(409);
    }

    public function testUserIsolationOnStop(): void
    {
        $userA = $this->createUser();
        $userB = $this->createUser();
        $sessionA = $this->startSession($userA['id']);

        $result = $this->apiPost('api/steps/tracking/stop', [
            'session_id' => $sessionA['session_id'], 'steps' => 500, 'distanceKm' => 0.3, 'durationSeconds' => 300,
        ], $userB['id']);
        $result->assertStatus(404);
    }

    public function testActAsUserTrackingIsScopedToTheManagedUser(): void
    {
        $admin   = $this->createUser(['role' => 'user_admin']);
        $managed = $this->createUser(['managed_by_admin_id' => $admin['id']]);

        $result = $this->apiPost('api/steps/tracking/start', [], $admin['id'], $managed['id']);
        $result->assertStatus(200);
        $session = json_decode($result->response()->getBody(), true)['data'];

        $trackingModel = new StepTrackingSessionModel();
        $row = $trackingModel->find($session['session_id']);
        $this->assertSame($managed['id'], (int) $row['user_id']);
    }

    public function testCreateAndAutoSessionOnTheSameDayDoNotDoubleCountInStats(): void
    {
        $user = $this->createUser();

        // A manually-logged historical session earlier today.
        $this->apiPost('api/steps/sessions', [
            'steps'           => 800,
            'distanceKm'      => 0.5,
            'durationSeconds' => 400,
            'startedAt'       => date('Y-m-d') . ' 07:00:00',
        ], $user['id'])->assertStatus(201);

        // Live tracking for the rest of the day, then finalized.
        $session = $this->startSession($user['id']);
        $this->liveUpdate($user['id'], $session['session_id'], 600, 0.4, 300);
        $this->apiPost('api/steps/tracking/stop', [
            'session_id' => $session['session_id'], 'steps' => 600, 'distanceKm' => 0.4, 'durationSeconds' => 300,
        ], $user['id']);

        $stats = $this->apiGet('api/overall-stats', $user['id']);
        $stats->assertStatus(200);
        $data = json_decode($stats->response()->getBody(), true)['data'];

        $this->assertSame(1400, $data['steps']['total_lifetime_steps'], 'The manual session and the finalized live session must both count, exactly once each');
    }

    public function testStatsDoNotIncludeUnfinalizedLiveProgress(): void
    {
        $user    = $this->createUser();
        $session = $this->startSession($user['id']);
        $this->liveUpdate($user['id'], $session['session_id'], 5000, 3, 2000);

        $status = $this->apiGet('api/steps/tracking/status', $user['id']);
        $body   = json_decode($status->response()->getBody(), true)['data'];

        $this->assertSame(0, $body['today_saved']['steps'], 'Saved/historical total must not include in-progress live data');
        $this->assertSame(5000, $body['active_session']['steps'], 'Live progress is only visible via the separate active_session view');
    }

    public function testStatsIncludeStepsAfterFinalization(): void
    {
        $user    = $this->createUser();
        $session = $this->startSession($user['id']);
        $this->liveUpdate($user['id'], $session['session_id'], 5000, 3, 2000);
        $this->apiPost('api/steps/tracking/stop', [
            'session_id' => $session['session_id'], 'steps' => 5000, 'distanceKm' => 3, 'durationSeconds' => 2000,
        ], $user['id']);

        $status = $this->apiGet('api/steps/tracking/status', $user['id']);
        $body   = json_decode($status->response()->getBody(), true)['data'];

        $this->assertSame(5000, $body['today_saved']['steps']);
        $this->assertNull($body['active_session']);
    }

    public function testTimezoneBoundaryUsesClientSuppliedLocalDate(): void
    {
        $user = $this->createUser();

        // Server "today" vs. a client-supplied local date one day ahead
        // (simulating a user past midnight in a timezone ahead of UTC).
        $localTomorrow = date('Y-m-d', strtotime('+1 day'));

        $result = $this->apiPost('api/steps/tracking/start', ['localDate' => $localTomorrow], $user['id']);
        $body = json_decode($result->response()->getBody(), true)['data'];

        $this->assertSame($localTomorrow, $body['tracking_date']);
    }

    public function testMidnightTransitionFinalizesYesterdaysSessionAutomatically(): void
    {
        $user    = $this->createUser();
        $session = $this->startSession($user['id']);
        $this->liveUpdate($user['id'], $session['session_id'], 3000, 2, 1500);

        // Force the in-DB session to look like it belongs to yesterday,
        // simulating tracking that ran across midnight without an explicit
        // stop from the client.
        (new StepTrackingSessionModel())->update($session['session_id'], [
            'tracking_date' => date('Y-m-d', strtotime('-1 day')),
        ]);

        // A new day's auto-session call should roll the stale session over.
        $result = $this->apiPost('api/steps/auto-session', [
            'steps' => 100, 'distanceKm' => 0.07, 'durationSeconds' => 60,
        ], $user['id']);
        $result->assertStatus(201);
        $body = json_decode($result->response()->getBody(), true)['data'];
        $this->assertNotSame($session['session_id'], $body['session_id']);

        $stepSessionModel = new StepSessionModel();
        $yesterday = $stepSessionModel->where('user_id', $user['id'])
            ->where('tracking_date', date('Y-m-d', strtotime('-1 day')))
            ->first();
        $this->assertNotNull($yesterday, "Yesterday's abandoned session must be reconciled, not lost");
        $this->assertSame(3000, (int) $yesterday['steps']);
    }

    public function testAppRestartReusesTheSameActiveSessionInsteadOfDuplicating(): void
    {
        $user    = $this->createUser();
        $session = $this->startSession($user['id']);
        $this->liveUpdate($user['id'], $session['session_id'], 700, 0.5, 400);

        // Simulate an app restart: the client has lost its in-memory session
        // id and calls the legacy auto-session endpoint again as if fresh.
        $result = $this->apiPost('api/steps/auto-session', [
            'steps' => 900, 'distanceKm' => 0.6, 'durationSeconds' => 500,
        ], $user['id']);
        $result->assertStatus(200);
        $body = json_decode($result->response()->getBody(), true)['data'];

        $this->assertSame($session['session_id'], $body['session_id'], 'Must resume the existing active session, not start a duplicate');
        $this->assertSame(900, $body['steps']);

        $active = (new StepTrackingSessionModel())->where('user_id', $user['id'])->where('status', 'active')->findAll();
        $this->assertCount(1, $active);
    }

    public function testHistoricalRecordsAreNeverAutomaticallyDeleted(): void
    {
        $user = $this->createUser();
        $stepSessionModel = new StepSessionModel();
        $id = $stepSessionModel->insert([
            'user_id' => $user['id'], 'steps' => 4000, 'distance_km' => 2.5,
            'duration_seconds' => 1800, 'calories' => 160,
            'started_at' => date('Y-m-d', strtotime('-10 days')) . ' 09:00:00',
            'tracking_date' => date('Y-m-d', strtotime('-10 days')),
            'source' => 'manual',
        ], true);

        $session = $this->startSession($user['id']);
        $this->apiPost('api/steps/tracking/stop', [
            'session_id' => $session['session_id'], 'steps' => 300, 'distanceKm' => 0.2, 'durationSeconds' => 150,
        ], $user['id']);

        $this->assertNotNull($stepSessionModel->find($id), 'Old historical rows must never be auto-deleted');
    }

    private function startSession(int $userId): array
    {
        $result = $this->apiPost('api/steps/tracking/start', [], $userId);
        $result->assertStatus(200);

        return json_decode($result->response()->getBody(), true)['data'];
    }

    private function liveUpdate(int $userId, int $sessionId, int $steps, float $distanceKm, int $durationSeconds)
    {
        return $this->apiPatch('api/steps/tracking/live', [
            'session_id'      => $sessionId,
            'steps'           => $steps,
            'distanceKm'      => $distanceKm,
            'durationSeconds' => $durationSeconds,
        ], $userId);
    }
}
