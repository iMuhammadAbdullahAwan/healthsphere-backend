<?php

namespace App\Models;

use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Model;

/**
 * StepTrackingSessionModel
 *
 * The ephemeral "live tracking session" entity (Phase 5 steps rework).
 * Kept separate from StepSessionModel (the saved/historical daily log) so
 * live progress has its own identity, ownership, and lifecycle, and is
 * reconciled into the saved log exactly once, on finalize.
 */
class StepTrackingSessionModel extends Model
{
    protected $table            = 'step_tracking_sessions';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'user_id',
        'status',
        'tracking_date',
        'started_at',
        'last_update_at',
        'steps',
        'distance_km',
        'duration_seconds',
        'calories',
        'finalized_at',
        'finalized_step_session_id',
        'active_owner_id',
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'user_id'       => 'required|integer',
        'status'        => 'permit_empty|in_list[active,finalized]',
        'tracking_date' => 'required|valid_date[Y-m-d]',
        'started_at'    => 'required',
    ];

    /**
     * The user's current active session, if any.
     */
    public function findActiveForUser(int $userId): ?array
    {
        return $this->where('user_id', $userId)
            ->where('status', 'active')
            ->first();
    }

    /**
     * Returns the user's active session for $trackingDate, creating one if
     * none exists. If an active session exists but belongs to an earlier
     * date (the app/device was never explicitly stopped — e.g. it was
     * killed, or tracking simply ran past midnight), it is finalized into
     * the saved log first so that stale date's progress isn't lost or
     * silently carried into the new day.
     *
     * Two simultaneous "start" calls for the same user are resolved via the
     * active_owner_id unique constraint: the losing insert fails, and that
     * caller re-reads and returns the winner's session instead of erroring.
     */
    public function startOrGetActive(int $userId, string $trackingDate, StepSessionModel $stepSessionModel, ?string $startedAt = null): array
    {
        $active = $this->findActiveForUser($userId);

        if ($active !== null) {
            if ($active['tracking_date'] === $trackingDate) {
                return $active;
            }

            // Stale session from a previous day: reconcile it, then start fresh.
            $active = $this->finalize($active, [
                'steps'            => $active['steps'],
                'distanceKm'       => $active['distance_km'],
                'durationSeconds'  => $active['duration_seconds'],
                'calories'         => $active['calories'],
            ], $stepSessionModel);
        }

        $startedAt ??= date('Y-m-d H:i:s');

        try {
            $id = $this->insert([
                'user_id'         => $userId,
                'status'          => 'active',
                'tracking_date'   => $trackingDate,
                'started_at'      => $startedAt,
                'last_update_at'  => $startedAt,
                'steps'           => 0,
                'distance_km'     => 0,
                'duration_seconds' => 0,
                'calories'        => 0,
                'active_owner_id' => $userId,
            ], true);

            return $this->find($id);
        } catch (DatabaseException $e) {
            // Lost the race to start a session for this user; use the winner's.
            $existing = $this->findActiveForUser($userId);
            if ($existing !== null) {
                return $existing;
            }

            throw $e;
        }
    }

    /**
     * Applies a live progress update to an active session, atomically and
     * safely: values only ever move forward (GREATEST-based, evaluated by
     * the database at write time so concurrent updates can't lose a write
     * to a race), unless the caller explicitly signals a device/session
     * reset, in which case the new values become the fresh baseline.
     *
     * Returns null if $session is not (or is no longer) active — the
     * caller must treat that as "stale session, request rejected" and must
     * not fall back to writing anywhere else.
     */
    public function applyLiveUpdate(array $session, array $payload, bool $reset = false): ?array
    {
        // Checked explicitly rather than inferred from the update's affected
        // row count: a no-op update (identical values, e.g. a duplicate
        // request replaying the same steps) legitimately affects 0 rows
        // even when the session IS active and valid, so affected-rows can't
        // be used to distinguish that from "session not found/not active".
        $stillActive = $this->where('id', $session['id'])
            ->where('user_id', $session['user_id'])
            ->where('status', 'active')
            ->countAllResults() > 0;

        if (!$stillActive) {
            return null;
        }

        $now = date('Y-m-d H:i:s');

        // Defense-in-depth: the controller already verifies session
        // ownership before calling this, but scoping the write itself by
        // user_id too means this method can never be misused to mutate
        // another user's session even by a future caller that forgets to
        // check first.
        $builder = $this->builder()
            ->where('id', $session['id'])
            ->where('user_id', $session['user_id'])
            ->where('status', 'active');

        if ($reset) {
            $builder->update([
                'steps'            => (int) $payload['steps'],
                'distance_km'      => (float) $payload['distanceKm'],
                'duration_seconds' => (int) $payload['durationSeconds'],
                'calories'         => (float) ($payload['calories'] ?? ((int) $payload['steps'] * 0.04)),
                'last_update_at'   => $now,
            ]);
        } else {
            $builder->set('steps', 'GREATEST(steps, ' . (int) $payload['steps'] . ')', false)
                ->set('distance_km', 'GREATEST(distance_km, ' . (float) $payload['distanceKm'] . ')', false)
                ->set('duration_seconds', 'GREATEST(duration_seconds, ' . (int) $payload['durationSeconds'] . ')', false)
                ->set('calories', 'GREATEST(calories, ' . (float) ($payload['calories'] ?? ((int) $payload['steps'] * 0.04)) . ')', false)
                ->set('last_update_at', "'" . $now . "'", false)
                ->update();
        }

        $result = $this->find($session['id']);

        // Guards the narrow window between the check above and this update:
        // if a concurrent stop() finalized the session in between, this
        // write landed on 0 rows (harmless) and the session is no longer
        // ours to report progress for.
        if ($result === null || $result['status'] !== 'active') {
            return null;
        }

        return $result;
    }

    /**
     * Finalizes a session: reconciles its current values into the saved
     * daily log (StepSessionModel) as exactly one additive row, then marks
     * the session finalized. Idempotent — calling this again on an
     * already-finalized session is a safe no-op that returns the same
     * result instead of double-reconciling.
     */
    public function finalize(array $session, array $payload, StepSessionModel $stepSessionModel): array
    {
        if ($session['status'] === 'finalized') {
            return $session;
        }

        $steps    = max((int) $session['steps'], (int) $payload['steps']);
        $distance = max((float) $session['distance_km'], (float) $payload['distanceKm']);
        $duration = max((int) $session['duration_seconds'], (int) $payload['durationSeconds']);
        $calories = max((float) $session['calories'], (float) ($payload['calories'] ?? ($steps * 0.04)));

        // Atomically "claim" the finalize by transitioning active -> finalized
        // first (guarded by status='active'). If a concurrent finalize call
        // already did this, affectedRows is 0 here and we must NOT insert a
        // second saved-log row — re-read and return the winner's result.
        $claimed = $this->builder()
            ->where('id', $session['id'])
            ->where('user_id', $session['user_id'])
            ->where('status', 'active')
            ->update([
                'status'           => 'finalized',
                'steps'            => $steps,
                'distance_km'      => $distance,
                'duration_seconds' => $duration,
                'calories'         => $calories,
                'finalized_at'     => date('Y-m-d H:i:s'),
                'active_owner_id'  => null,
            ]);

        if (!$claimed || $this->db->affectedRows() === 0) {
            return $this->find($session['id']);
        }

        $stepSessionId = null;

        // Only write a saved-log row if this session actually accumulated
        // anything; an immediately-stopped/empty session leaves no trace.
        if ($steps > 0 || $duration > 0) {
            $stepSessionId = $stepSessionModel->insert([
                'user_id'          => $session['user_id'],
                'steps'            => $steps,
                'distance_km'      => $distance,
                'duration_seconds' => $duration,
                'calories'         => $calories,
                'started_at'       => $session['started_at'],
                'tracking_date'    => $session['tracking_date'],
                'source'           => 'live',
            ], true);

            $this->builder()
                ->where('id', $session['id'])
                ->where('user_id', $session['user_id'])
                ->update(['finalized_step_session_id' => $stepSessionId]);
        }

        return $this->find($session['id']);
    }
}
