<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\StepSessionModel;
use App\Models\StepTrackingSessionModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * StepsController
 *
 * Handles pedometer step sessions and tracking preferences
 *
 * @package HealthSphere
 */
class StepsController extends BaseController
{
    protected $stepSessionModel;
    protected $trackingSessionModel;
    protected $userModel;

    public function __construct()
    {
        $this->stepSessionModel = new StepSessionModel();
        $this->trackingSessionModel = new StepTrackingSessionModel();
        $this->userModel = new UserModel();
    }

    /**
     * Resolves the local calendar date a request counts toward. Clients may
     * pass `localDate` (Y-m-d) so activity near midnight is attributed to
     * the user's own day rather than the server's UTC day; falls back to
     * the server date for older clients that don't send it yet.
     */
    private function resolveTrackingDate(?string $localDate): string
    {
        if ($localDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $localDate)) {
            return $localDate;
        }

        return date('Y-m-d');
    }

    /**
     * Get all step sessions with pagination
     * GET /api/steps/sessions?page=1&limit=20
     */
    public function index(): ResponseInterface
    {
        try {
            if (!$this->current_user_id) {
                return sendApiResponse(null, 'User not authenticated', 401);
            }

            $page = $this->request->getVar('page') ?? 1;
            $limit = $this->request->getVar('limit') ?? 20;
            $offset = ($page - 1) * $limit;

            $query = $this->stepSessionModel->where('user_id', $this->current_user_id);

            // See the identical fix/explanation in ExerciseController::index():
            // cloning a Model doesn't clone its underlying builder, so
            // countAllResults()'s default reset was wiping the user_id
            // scope before the findAll() below ran, leaking every user's
            // step sessions to any authenticated caller.
            $total = $query->countAllResults(false);
            $sessions = $query->orderBy('started_at', 'DESC')->findAll($limit, $offset);

            return sendApiResponse([
                'sessions' => $sessions,
                'pagination' => [
                    'total' => $total,
                    'page' => (int)$page,
                    'limit' => (int)$limit,
                    'pages' => ceil($total / $limit)
                ]
            ], 'Step sessions retrieved successfully');
        } catch (\Throwable $e) {
            log_message('error', 'Get step sessions error: ' . $e->getMessage());
            return sendApiResponse(null, 'Failed to retrieve sessions', 500);
        }
    }

    /**
     * Get a single step session
     * GET /api/steps/sessions/:id
     */
    public function show($id = null): ResponseInterface
    {
        try {
            if (!$this->current_user_id) {
                return sendApiResponse(null, 'User not authenticated', 401);
            }

            $session = $this->stepSessionModel->where('user_id', $this->current_user_id)->find($id);

            if (!$session) {
                return sendApiResponse(null, 'Session not found', 404);
            }

            return sendApiResponse($session, 'Session retrieved successfully');
        } catch (\Throwable $e) {
            log_message('error', 'Get step session error: ' . $e->getMessage());
            return sendApiResponse(null, 'Failed to retrieve session', 500);
        }
    }

    /**
     * Save a completed step session
     * POST /api/steps/sessions
     */
    public function create(): ResponseInterface
    {
        try {
            if (!$this->current_user_id) {
                return sendApiResponse(null, 'User not authenticated', 401);
            }

            $rules = [
                'steps'            => 'required|integer',
                'distanceKm'       => 'required|numeric',
                'durationSeconds'  => 'required|integer',
                'startedAt'        => 'required',
            ];

            if (!$this->validate($rules)) {
                return sendApiResponse(null, 'Validation failed', 400, $this->validator->getErrors());
            }

            $steps = (int)$this->request->getVar('steps');

            // Calculate calories if not provided (rough estimate: 0.04 kcal per step)
            $calories = $this->request->getVar('calories') ?? ($steps * 0.04);

            $startedAt = $this->request->getVar('startedAt');
            $localDate = $this->request->getVar('localDate');

            $data = [
                'user_id'          => $this->current_user_id,
                'steps'            => $steps,
                'distance_km'      => $this->request->getVar('distanceKm'),
                'duration_seconds' => $this->request->getVar('durationSeconds'),
                'calories'         => $calories,
                'started_at'       => $startedAt,
                // A completed session describes its own (possibly past) day,
                // so default to the date it actually started on rather than
                // "today"; an explicit localDate still wins if the client sends one.
                'tracking_date'    => $localDate ? $this->resolveTrackingDate($localDate) : date('Y-m-d', strtotime($startedAt)),
                'source'           => 'manual',
            ];

            $id = $this->stepSessionModel->insert($data);

            if (!$id) {
                log_message('error', 'Step session save failed: ' . json_encode($this->stepSessionModel->errors()));
                return sendApiResponse(null, 'Failed to save session', 500);
            }

            return sendApiResponse(['id' => $id], 'Session saved successfully', 201);
        } catch (\Throwable $e) {
            log_message('error', 'Create step session error: ' . $e->getMessage());
            return sendApiResponse(null, 'Failed to save session', 500);
        }
    }

    /**
     * Delete a step session
     * DELETE /api/steps/sessions/:id
     */
    public function delete($id = null): ResponseInterface
    {
        try {
            if (!$this->current_user_id) {
                return sendApiResponse(null, 'User not authenticated', 401);
            }

            $session = $this->stepSessionModel->where('user_id', $this->current_user_id)->find($id);

            if (!$session) {
                return sendApiResponse(null, 'Session not found', 404);
            }

            $this->stepSessionModel->delete($id);

            return sendApiResponse(null, 'Session deleted successfully');
        } catch (\Throwable $e) {
            log_message('error', 'Delete step session error: ' . $e->getMessage());
            return sendApiResponse(null, 'Failed to delete session', 500);
        }
    }

    /**
     * Check if tracking is enabled and get daily goal
     * GET /api/steps/tracking/status
     */
    public function getStatus(): ResponseInterface
    {
        try {
            if (!$this->current_user_id) {
                return sendApiResponse(null, 'User not authenticated', 401);
            }

            $user = $this->userModel->find($this->current_user_id);
            $trackingDate = $this->resolveTrackingDate($this->request->getGet('localDate'));

            $saved = $this->stepSessionModel->totalsForDate($this->current_user_id, $trackingDate);
            $active = $this->trackingSessionModel->findActiveForUser($this->current_user_id);

            return sendApiResponse([
                'enabled' => (bool)($user['step_tracking_enabled'] ?? false),
                'goal'    => (int)($user['daily_step_goal'] ?? 10000),
                // Additive fields: the saved/historical total for the day
                // (never includes live-in-progress data) and the current
                // live session, if any, kept as separate, clearly labeled
                // views rather than merged into one ambiguous number.
                'today_saved' => $saved,
                'active_session' => $active ? [
                    'session_id'       => (int) $active['id'],
                    'tracking_date'    => $active['tracking_date'],
                    'started_at'       => $active['started_at'],
                    'steps'            => (int) $active['steps'],
                    'distance_km'      => (float) $active['distance_km'],
                    'duration_seconds' => (int) $active['duration_seconds'],
                    'calories'         => (float) $active['calories'],
                ] : null,
            ], 'Tracking status retrieved successfully');
        } catch (\Throwable $e) {
            log_message('error', 'Get tracking status error: ' . $e->getMessage());
            return sendApiResponse(null, 'Failed to retrieve status', 500);
        }
    }

    /**
     * Toggle tracking on/off and update daily goal
     * PATCH /api/steps/tracking
     */
    public function toggleTracking(): ResponseInterface
    {
        try {
            if (!$this->current_user_id) {
                return sendApiResponse(null, 'User not authenticated', 401);
            }

            $json = $this->request->getJSON(true);
            $enabled = $json['enabled'] ?? null;
            $goal = $json['goal'] ?? null;

            $updateData = [];
            if ($enabled !== null) $updateData['step_tracking_enabled'] = $enabled ? 1 : 0;
            if ($goal !== null) $updateData['daily_step_goal'] = (int)$goal;

            if (empty($updateData)) {
                return sendApiResponse(null, 'No data provided for update', 400);
            }

            $this->userModel->update($this->current_user_id, $updateData);

            return sendApiResponse($updateData, 'Tracking updated successfully');
        } catch (\Throwable $e) {
            log_message('error', 'Toggle tracking error: ' . $e->getMessage());
            return sendApiResponse(null, 'Failed to update tracking', 500);
        }
    }

    /**
     * Legacy convenience endpoint kept for backward compatibility with
     * clients that don't yet manage an explicit session id: transparently
     * finds-or-starts today's live tracking session and applies a live
     * update to it, in one call. Internally it is now sugar over the same
     * StepTrackingSessionModel used by start()/liveUpdate()/stop() below —
     * it no longer writes directly into the saved/historical log (that only
     * happens once, on finalize), which is what previously allowed this
     * endpoint and create() to double-count the same day's activity.
     *
     * POST /api/steps/auto-session
     *
     * Request body:
     * {
     *   "steps": 1250,
     *   "distanceKm": 0.85,
     *   "durationSeconds": 900,
     *   "calories": 50,
     *   "localDate": "2026-09-22",   // optional, defaults to server date
     *   "reset": false               // optional, true after a pedometer/session reset
     * }
     */
    public function autoSession(): ResponseInterface
    {
        try {
            if (!$this->current_user_id) {
                return sendApiResponse(null, 'User not authenticated', 401);
            }

            $user = $this->userModel->find($this->current_user_id);
            if (!$user || !$user['step_tracking_enabled']) {
                return sendApiResponse(null, 'Step tracking is not enabled', 403);
            }

            $json = $this->request->getJSON(true);

            $rules = [
                'steps'           => 'required|integer|greater_than_equal_to[0]',
                'distanceKm'      => 'required|numeric|greater_than_equal_to[0]',
                'durationSeconds' => 'required|integer|greater_than_equal_to[0]',
            ];

            if (!$this->validate($rules)) {
                return sendApiResponse(null, 'Validation failed', 400, $this->validator->getErrors());
            }

            $trackingDate = $this->resolveTrackingDate($json['localDate'] ?? null);
            $reset = (bool) ($json['reset'] ?? false);

            $activeBefore = $this->trackingSessionModel->findActiveForUser($this->current_user_id);
            $isNew = $activeBefore === null || $activeBefore['tracking_date'] !== $trackingDate;

            $session = $this->trackingSessionModel->startOrGetActive(
                $this->current_user_id,
                $trackingDate,
                $this->stepSessionModel
            );

            $updated = $this->trackingSessionModel->applyLiveUpdate($session, $json, $reset);
            if ($updated === null) {
                // Extremely rare race: the session was finalized between our
                // read and write (e.g. a concurrent stop()/day rollover).
                // This legacy endpoint has no session id for the caller to
                // retry with, so transparently start a fresh one and apply
                // the update to that instead, rather than failing a simple
                // sequential client.
                $session = $this->trackingSessionModel->startOrGetActive(
                    $this->current_user_id,
                    $trackingDate,
                    $this->stepSessionModel
                );
                $updated = $this->trackingSessionModel->applyLiveUpdate($session, $json, $reset) ?? $session;
                $isNew = true;
            }

            return sendApiResponse([
                'id'               => (int) $updated['id'],
                'session_id'       => (int) $updated['id'],
                'is_new'           => $isNew,
                'user_id'          => (int) $updated['user_id'],
                'steps'            => (int) $updated['steps'],
                'distance_km'      => (float) $updated['distance_km'],
                'duration_seconds' => (int) $updated['duration_seconds'],
                'calories'         => (float) $updated['calories'],
                'started_at'       => $updated['started_at'],
                'tracking_date'    => $updated['tracking_date'],
            ], $isNew ? 'Auto session created' : 'Auto session updated', $isNew ? 201 : 200);
        } catch (\Throwable $e) {
            log_message('error', 'Auto session error: ' . $e->getMessage());
            return sendApiResponse(null, 'Failed to process auto session', 500);
        }
    }

    /**
     * Starts (or returns the already-active) live tracking session for
     * today. Idempotent: calling this twice in a row, or from two
     * concurrent requests, returns the same session rather than creating a
     * duplicate (see StepTrackingSessionModel::startOrGetActive()).
     *
     * POST /api/steps/tracking/start
     */
    public function startTracking(): ResponseInterface
    {
        try {
            if (!$this->current_user_id) {
                return sendApiResponse(null, 'User not authenticated', 401);
            }

            $user = $this->userModel->find($this->current_user_id);
            if (!$user || !$user['step_tracking_enabled']) {
                return sendApiResponse(null, 'Step tracking is not enabled', 403);
            }

            $json = $this->request->getJSON(true) ?? [];
            $trackingDate = $this->resolveTrackingDate($json['localDate'] ?? null);

            $session = $this->trackingSessionModel->startOrGetActive(
                $this->current_user_id,
                $trackingDate,
                $this->stepSessionModel
            );

            return sendApiResponse($this->sessionPayload($session), 'Tracking session started', 200);
        } catch (\Throwable $e) {
            log_message('error', 'Start tracking error: ' . $e->getMessage());
            return sendApiResponse(null, 'Failed to start tracking session', 500);
        }
    }

    /**
     * Applies a live progress update to a specific, currently-active
     * session. Rejects (409) any request whose session_id does not match
     * the caller's current active session — including a session that has
     * already been stopped/finalized, or one that belongs to another user —
     * so a stale or out-of-order update can never silently overwrite
     * whichever session is actually current.
     *
     * PATCH /api/steps/tracking/live
     */
    public function liveUpdate(): ResponseInterface
    {
        try {
            if (!$this->current_user_id) {
                return sendApiResponse(null, 'User not authenticated', 401);
            }

            $json = $this->request->getJSON(true);

            $rules = [
                'session_id'      => 'required|integer',
                'steps'           => 'required|integer|greater_than_equal_to[0]',
                'distanceKm'      => 'required|numeric|greater_than_equal_to[0]',
                'durationSeconds' => 'required|integer|greater_than_equal_to[0]',
            ];

            if (!$this->validate($rules)) {
                return sendApiResponse(null, 'Validation failed', 400, $this->validator->getErrors());
            }

            $session = $this->trackingSessionModel->find((int) $json['session_id']);

            if (!$session || (int) $session['user_id'] !== $this->current_user_id || $session['status'] !== 'active') {
                return sendApiResponse(null, 'Tracking session is not active', 409);
            }

            $updated = $this->trackingSessionModel->applyLiveUpdate($session, $json, (bool) ($json['reset'] ?? false));

            if ($updated === null) {
                return sendApiResponse(null, 'Tracking session is not active', 409);
            }

            return sendApiResponse($this->sessionPayload($updated), 'Live tracking updated', 200);
        } catch (\Throwable $e) {
            log_message('error', 'Live tracking update error: ' . $e->getMessage());
            return sendApiResponse(null, 'Failed to update live tracking', 500);
        }
    }

    /**
     * Stops/finalizes a session, reconciling it into the saved daily log
     * exactly once. Idempotent: calling this again for an already-finalized
     * session returns the same result rather than reconciling twice.
     *
     * POST /api/steps/tracking/stop
     */
    public function stopTracking(): ResponseInterface
    {
        try {
            if (!$this->current_user_id) {
                return sendApiResponse(null, 'User not authenticated', 401);
            }

            $json = $this->request->getJSON(true);

            $rules = [
                'session_id'      => 'required|integer',
                'steps'           => 'required|integer|greater_than_equal_to[0]',
                'distanceKm'      => 'required|numeric|greater_than_equal_to[0]',
                'durationSeconds' => 'required|integer|greater_than_equal_to[0]',
            ];

            if (!$this->validate($rules)) {
                return sendApiResponse(null, 'Validation failed', 400, $this->validator->getErrors());
            }

            $session = $this->trackingSessionModel->find((int) $json['session_id']);

            if (!$session || (int) $session['user_id'] !== $this->current_user_id) {
                return sendApiResponse(null, 'Tracking session not found', 404);
            }

            $finalized = $this->trackingSessionModel->finalize($session, $json, $this->stepSessionModel);

            return sendApiResponse(array_merge(
                $this->sessionPayload($finalized),
                ['finalized_step_session_id' => $finalized['finalized_step_session_id'] !== null ? (int) $finalized['finalized_step_session_id'] : null]
            ), 'Tracking session stopped', 200);
        } catch (\Throwable $e) {
            log_message('error', 'Stop tracking error: ' . $e->getMessage());
            return sendApiResponse(null, 'Failed to stop tracking session', 500);
        }
    }

    private function sessionPayload(array $session): array
    {
        return [
            'session_id'       => (int) $session['id'],
            'status'           => $session['status'],
            'tracking_date'    => $session['tracking_date'],
            'started_at'       => $session['started_at'],
            'steps'            => (int) $session['steps'],
            'distance_km'      => (float) $session['distance_km'],
            'duration_seconds' => (int) $session['duration_seconds'],
            'calories'         => (float) $session['calories'],
        ];
    }
}
