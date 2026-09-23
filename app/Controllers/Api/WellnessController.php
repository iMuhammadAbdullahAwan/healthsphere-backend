<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\WellnessModel;
use App\Models\ScheduleLogModel;
use App\Models\DeviceReadingModel;
use App\Models\FoodLogModel;
use App\Models\ExerciseLogModel;
use App\Models\StepSessionModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;

class WellnessController extends BaseController
{
    protected WellnessModel $wellnessModel;

    public function __construct()
    {
        $this->wellnessModel = new WellnessModel();
    }

    /**
     * Get real-time wellness status and insights
     * GET /api/wellness/status
     */
    public function getStatus(): ResponseInterface
    {
        try {
            if (!$this->current_user_id) {
                return sendApiResponse(null, 'User not authenticated', 401);
            }

            // Define the 7-day window
            $endDate = date('Y-m-d H:i:s');
            $startDate = date('Y-m-d H:i:s', strtotime('-7 days'));

            // Each domain now reports whether it actually has data in the
            // window, not just a score — a domain with zero rows is a
            // different thing from a domain with rows that legitimately
            // average out low, and only domains with real data should
            // influence the overall score (Phase 6: no more fabricated
            // optimistic defaults for "no data").
            $domainWeights = ['metabolic' => 0.30, 'routine' => 0.30, 'nutrition' => 0.20, 'activity' => 0.20];
            $domains = [
                'metabolic' => $this->calculateMetabolicScore($startDate, $endDate),
                'routine'   => $this->calculateRoutineScore($startDate, $endDate),
                'nutrition' => $this->calculateNutritionScore($startDate, $endDate),
                'activity'  => $this->calculateActivityScore($startDate, $endDate),
            ];

            $availableWeight = 0.0;
            $weightedSum = 0.0;
            foreach ($domains as $key => $domain) {
                if ($domain['has_data']) {
                    $availableWeight += $domainWeights[$key];
                    $weightedSum += $domain['score'] * $domainWeights[$key];
                }
            }

            $hasSufficientData = $availableWeight > 0;
            // Renormalize across only the domains that actually have data,
            // so e.g. activity-only data isn't diluted by three assumed zeros.
            $overallScore = $hasSufficientData ? round($weightedSum / $availableWeight) : null;

            $status = $hasSufficientData ? $this->wellnessModel->getStatusFromScore($overallScore) : 'insufficient_data';
            $trend = $hasSufficientData ? $this->determineTrend($overallScore) : 'stable';
            $insight = $hasSufficientData
                ? $this->generateAIInsight([
                    'overall'   => $overallScore,
                    'metabolic' => $domains['metabolic']['score'],
                    'routine'   => $domains['routine']['score'],
                    'nutrition' => $domains['nutrition']['score'],
                    'activity'  => $domains['activity']['score'],
                    'status'    => $status,
                    'domains'   => $domains,
                ])
                : 'Not enough health data yet to calculate your wellness score. Log a device reading, a meal, an activity, or a schedule to get started.';

            $data = [
                'overall_score'        => $hasSufficientData ? (int) $overallScore : null,
                'health_status'        => $status,
                'has_sufficient_data'  => $hasSufficientData,
                'trend'                => $trend,
                'ai_advisor'           => $insight,
                'domains' => [
                    'metabolic' => [
                        'score' => $domains['metabolic']['has_data'] ? (int) $domains['metabolic']['score'] : null,
                        'has_data' => $domains['metabolic']['has_data'],
                        'label' => 'Metabolic Integrity',
                        'description' => 'Stability of vitals like glucose and BP.'
                    ],
                    'routine' => [
                        'score' => $domains['routine']['has_data'] ? (int) $domains['routine']['score'] : null,
                        'has_data' => $domains['routine']['has_data'],
                        'label' => 'Routine Adherence',
                        'description' => 'Consistency in following medication and health tasks.'
                    ],
                    'nutrition' => [
                        'score' => $domains['nutrition']['has_data'] ? (int) $domains['nutrition']['score'] : null,
                        'has_data' => $domains['nutrition']['has_data'],
                        'label' => 'Nutritional Balance',
                        'description' => 'Regularity and quality of meal logging.'
                    ],
                    'activity' => [
                        'score' => $domains['activity']['has_data'] ? (int) $domains['activity']['score'] : null,
                        'has_data' => $domains['activity']['has_data'],
                        'label' => 'Activity & Vigor',
                        'description' => 'Physical movement and workout frequency.'
                    ]
                ],
                'updated_at' => date('Y-m-d H:i:s')
            ];

            // Only snapshot days with an actual score: the wellness_scores
            // schema's overall_score/status columns are NOT NULL with a
            // fixed status enum that has no "insufficient data" value, and
            // widening it isn't warranted just to persist "nothing to show
            // yet" — skipping the snapshot is the safer, schema-preserving
            // choice (see the implementation report).
            if ($hasSufficientData) {
                $this->saveDailySnapshot($data);
            }

            return sendApiResponse($data, 'Wellness intelligence retrieved successfully');
        } catch (\Throwable $e) {
            log_message('error', 'Wellness status error: ' . $e->getMessage());
            return sendApiResponse(null, 'An error occurred while analyzing your wellness data', 500);
        }
    }

    /**
     * Get historical wellness trend
     * GET /api/wellness/history?days=30
     */
    public function getHistory(): ResponseInterface
    {
        try {
            if (!$this->current_user_id) {
                return sendApiResponse(null, 'User not authenticated', 401);
            }

            $days = (int)($this->request->getVar('days') ?? 30);

            $history = $this->wellnessModel->builder()
                ->where('user_id', $this->current_user_id)
                ->orderBy('score_date', 'ASC')
                ->limit($days)
                ->get()
                ->getResultArray();

            // Manually decode breakdown (handles single or double encoding)
            foreach ($history as &$item) {
                if (isset($item['breakdown']) && is_string($item['breakdown']) && !empty($item['breakdown'])) {
                    $decoded = json_decode($item['breakdown'], true);
                    // If still a string after first decode, decode again (handles double-encoding)
                    if (is_string($decoded)) {
                        $decoded = json_decode($decoded, true);
                    }
                    $item['breakdown'] = $decoded ?? [];
                } elseif (empty($item['breakdown'])) {
                    $item['breakdown'] = [];
                }
            }

            return sendApiResponse($history, 'Wellness history retrieved successfully');
        } catch (\Throwable $e) {
            log_message('error', 'Wellness history error: ' . $e->getMessage());
            return sendApiResponse(null, 'Failed to retrieve wellness history', 500);
        }
    }

    // --- Private Calculation Methods ---

    /**
     * @return array{score: float, has_data: bool}
     */
    private function calculateMetabolicScore($start, $end): array
    {
        $deviceModel = new DeviceReadingModel();
        $readings = $deviceModel->builder()
            ->where('user_id', $this->current_user_id)
            ->where('recorded_at >=', $start)
            ->where('recorded_at <=', $end)
            ->where('deleted_at', null)
            ->get()
            ->getResultArray();

        if (empty($readings)) {
            return ['score' => 0.0, 'has_data' => false];
        }

        $normalCount = 0;
        foreach ($readings as $r) {
            if (isset($r['status']) && $r['status'] === 'normal') $normalCount++;
        }

        return ['score' => round(($normalCount / count($readings)) * 100, 2), 'has_data' => true];
    }

    /**
     * @return array{score: float, has_data: bool}
     */
    private function calculateRoutineScore($start, $end): array
    {
        $logModel = new \App\Models\ScheduleLogModel();
        $historyModel = new \App\Models\ScheduleHistoryModel();

        // Get active logs
        $logs = $logModel->builder()
            ->where('user_id', $this->current_user_id)
            ->where('scheduled_for >=', $start)
            ->where('scheduled_for <=', $end)
            ->get()
            ->getResultArray();

        // Get historical logs
        $history = $historyModel->builder()
            ->where('user_id', $this->current_user_id)
            ->where('scheduled_for >=', $start)
            ->where('scheduled_for <=', $end)
            ->get()
            ->getResultArray();

        $totalItems = count($logs) + count($history);
        if ($totalItems === 0) {
            return ['score' => 0.0, 'has_data' => false];
        }

        $doneCount = 0;
        foreach ($logs as $l) {
            if (isset($l['status']) && ($l['status'] === 'completed' || $l['status'] === 'done')) $doneCount++;
        }
        foreach ($history as $h) {
            if (isset($h['status']) && ($h['status'] === 'completed' || $h['status'] === 'done')) $doneCount++;
        }

        return ['score' => round(($doneCount / $totalItems) * 100, 2), 'has_data' => true];
    }

    /**
     * @return array{score: float, has_data: bool}
     */
    private function calculateNutritionScore($start, $end): array
    {
        $foodModel = new FoodLogModel();
        $logs = $foodModel->builder()
            ->where('user_id', $this->current_user_id)
            ->where('consumed_at >=', $start)
            ->where('consumed_at <=', $end)
            ->where('deleted_at', null)
            ->get()
            ->getResultArray();

        if (empty($logs)) {
            return ['score' => 0.0, 'has_data' => false];
        }

        $days = [];
        foreach ($logs as $l) {
            if (isset($l['consumed_at'])) {
                $day = substr($l['consumed_at'], 0, 10);
                $days[$day] = ($days[$day] ?? 0) + 1;
            }
        }

        $consistencyScore = 0;
        foreach ($days as $count) {
            if ($count >= 3) $consistencyScore += (100 / 7);
            elseif ($count >= 1) $consistencyScore += (50 / 7);
        }

        return ['score' => min(100, round($consistencyScore, 2)), 'has_data' => true];
    }

    /**
     * @return array{score: float, has_data: bool}
     */
    private function calculateActivityScore($start, $end): array
    {
        $userModel = new UserModel();
        $user = $userModel->find($this->current_user_id);
        $goal = (int)($user['daily_step_goal'] ?? 5000);

        $stepModel = new StepSessionModel();
        $stepRow = $stepModel->builder()
            ->where('user_id', $this->current_user_id)
            ->where('started_at >=', $start)
            ->where('started_at <=', $end)
            ->selectSum('steps')
            ->selectCount('id', 'row_count')
            ->get()
            ->getRowArray();

        $exerciseModel = new ExerciseLogModel();
        $workouts = $exerciseModel->builder()
            ->where('user_id', $this->current_user_id)
            ->where('performed_at >=', $start)
            ->where('performed_at <=', $end)
            ->countAllResults();

        // Has data if there is at least one step session or exercise log row
        // in the window — distinct from "rows exist but summed to zero
        // steps" (a legitimate zero), which must still score 0, not be
        // treated as "no data".
        $hasData = ((int) ($stepRow['row_count'] ?? 0)) > 0 || $workouts > 0;
        if (!$hasData) {
            return ['score' => 0.0, 'has_data' => false];
        }

        $totalSteps = (int)($stepRow['steps'] ?? 0);
        $avgDailySteps = $totalSteps / 7;
        $stepRatio = ($goal > 0) ? min(1, $avgDailySteps / $goal) : 1;

        $workoutRatio = min(1, $workouts / 3);

        return ['score' => round((($stepRatio * 50) + ($workoutRatio * 50)), 2), 'has_data' => true];
    }

    private function determineTrend($currentScore): string
    {
        $lastSnapshot = $this->wellnessModel->where('user_id', $this->current_user_id)
            ->orderBy('score_date', 'DESC')
            ->first();

        if (!$lastSnapshot) return 'stable';

        $diff = $currentScore - $lastSnapshot['overall_score'];
        if ($diff > 3) return 'improving';
        if ($diff < -3) return 'declining';
        return 'stable';
    }

    private function generateAIInsight($data): string
    {
        $status = $data['status'];
        $overall = $data['overall'];

        if ($status === 'optimal') {
            return "Your health intelligence is at an optimal level. You are maintaining excellent consistency across all pillars. Continue your current routine to sustain this vitality.";
        }

        if ($status === 'critical') {
            return "Alert: Your wellness indicators suggest a critical decline. Multiple missed routines combined with abnormal vitals require immediate attention. Please review your medication adherence and consult your healthcare provider.";
        }

        // Identify the weakest domain among those that actually have data —
        // a domain with no data isn't "weak", it's simply unknown, and
        // shouldn't be singled out for advice ahead of a domain that
        // genuinely scored low.
        $available = array_filter(['metabolic', 'routine', 'nutrition', 'activity'], static function ($d) use ($data) {
            return $data['domains'][$d]['has_data'] ?? true;
        });
        $available = $available ?: ['metabolic', 'routine', 'nutrition', 'activity'];

        $weakest = $available[array_key_first($available)];
        $minScore = $data[$weakest];

        foreach ($available as $d) {
            if ($data[$d] < $minScore) {
                $minScore = $data[$d];
                $weakest = $d;
            }
        }

        $advice = [
            'metabolic' => "Your vitals show some instability. Focus on monitoring your triggers and ensuring your device readings are performed at consistent times.",
            'routine'   => "Consistency is key. You've missed several scheduled tasks this week. Setting stronger reminders could help bridge the adherence gap.",
            'nutrition' => "Your nutritional logging has been irregular. To get better insights, try to log at least three meals a day to help the AI better understand your metabolic patterns.",
            'activity'  => "Your physical vigor is lower than your goals. Even a 10-minute daily walk can significantly boost your overall health score and metabolic response."
        ];

        return "Your overall wellness is $status. " . $advice[$weakest];
    }

    private function saveDailySnapshot($data): void
    {
        $today = date('Y-m-d');
        $snapshot = [
            'user_id'       => $this->current_user_id,
            'overall_score' => $data['overall_score'],
            'status'        => $data['health_status'],
            'breakdown'     => $data['domains'],
            'ai_insight'    => $data['ai_advisor'],
            'score_date'    => $today
        ];

        $existing = $this->wellnessModel->builder()
            ->where('user_id', $this->current_user_id)
            ->where('score_date', $today)
            ->get()
            ->getRowArray();

        if ($existing) {
            $this->wellnessModel->update($existing['id'], $snapshot);
        } else {
            $this->wellnessModel->insert($snapshot);
        }
    }
}
