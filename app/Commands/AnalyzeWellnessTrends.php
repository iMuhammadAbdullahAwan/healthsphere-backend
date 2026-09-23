<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use App\Models\UserModel;

/**
 * Cron Job: Analyze wellness trends and send insights
 * 
 * Usage: php spark wellness:analyze
 * Recommended cron: 0 22 * * 0 (weekly on Sunday at 10 PM)
 */
class AnalyzeWellnessTrends extends BaseCommand
{
    protected $group       = 'HealthSphere';
    protected $name        = 'wellness:analyze';
    protected $description = 'Analyze user wellness data and generate weekly insights';
    protected $usage       = 'wellness:analyze [--user=<id>]';
    protected $options     = [
        '--user' => 'Analyze specific user ID (default: all active users)',
    ];

    public function run(array $params)
    {
        $specificUserId = $params['user'] ?? null;

        CLI::write('Starting wellness trend analysis...', 'yellow');

        $userModel = new UserModel();

        if ($specificUserId) {
            $users = [$userModel->find($specificUserId)];
        } else {
            // Phase 6 fix: the users table has no `status` column (only
            // role/email_verified_at/deleted_at exist — see UserModel's
            // migration), so this previously filtered every real run down
            // to zero rows via a DB error. There's no "active" vs
            // "inactive" concept for users today, so this now simply
            // analyzes every non-deleted user.
            $users = $userModel->where('deleted_at IS NULL')->findAll();
        }

        $analyzed = 0;

        foreach ($users as $user) {
            if (!$user) continue;

            try {
                $insights = $this->analyzeUserWellness($user['id']);

                if (!empty($insights)) {
                    $this->saveInsights($user['id'], $insights);
                    $analyzed++;
                    CLI::write("  → Analyzed user {$user['id']}: " . count($insights) . " insights", 'light_gray');
                }
            } catch (\Throwable $e) {
                log_message('error', "Failed to analyze user {$user['id']}: " . $e->getMessage());
            }
        }

        CLI::write("Analyzed {$analyzed} users.", 'green');
    }

    /**
     * Analyze wellness data for a user
     */
    private function analyzeUserWellness(int $userId): array
    {
        $insights = [];
        $db = \Config\Database::connect();

        // Get last 7 days of wellness data
        $startDate = date('Y-m-d', strtotime('-7 days'));
        $endDate = date('Y-m-d');

        // Analyze water intake from schedule_history
        $waterHistory = $db->table('schedule_history h')
            ->select('h.schedule_snapshot, DATE(h.scheduled_for) as date')
            ->join('schedules s', 'h.schedule_id = s.id')
            ->where('h.user_id', $userId)
            ->where('s.schedule_type', 'water')
            ->where('h.status', 'completed')
            ->where('h.scheduled_for >=', $startDate . ' 00:00:00')
            ->get()
            ->getResultArray();

        $totalWaterMl = 0;
        $waterDays = [];
        foreach ($waterHistory as $wh) {
            $snap = is_string($wh['schedule_snapshot']) ? json_decode($wh['schedule_snapshot'], true) : $wh['schedule_snapshot'];
            if (is_string($snap)) $snap = json_decode($snap, true);

            $amount = $snap['water_details']['amount_ml'] ?? 0;
            $totalWaterMl += (float)$amount;
            $waterDays[$wh['date']] = true;
        }
        $avgWater = count($waterDays) > 0 ? round($totalWaterMl / count($waterDays), 2) : 0;

        if (count($waterDays) > 0) {
            if ($avgWater < 2000) {
                $insights[] = [
                    'type'       => 'hydration',
                    'severity'   => 'warning',
                    'message'    => "Your average daily water intake is {$avgWater}ml over active days this week. Aim for at least 2000ml.",
                    'suggestion' => 'Set hourly reminders to drink water throughout the day.'
                ];
            } elseif ($avgWater >= 2500) {
                $insights[] = [
                    'type'       => 'hydration',
                    'severity'   => 'positive',
                    'message'    => "Excellent hydration! You're averaging {$avgWater}ml daily. 💧",
                    'suggestion' => 'Keep up the great work!'
                ];
            }
        }

        // Analyze exercise sessions from exercise_logs
        // Phase 6 fix: exercise_logs has no `logged_at` column; the actual
        // timestamp column is `performed_at` (see ExerciseLogModel).
        $exerciseLogs = $db->table('exercise_logs')
            ->where('user_id', $userId)
            ->where('performed_at >=', $startDate . ' 00:00:00')
            ->get()
            ->getResultArray();

        $sessionCount = count($exerciseLogs);
        if ($sessionCount < 3) {
            $insights[] = [
                'type'       => 'exercise',
                'severity'   => 'warning',
                'message'    => "You completed only {$sessionCount} exercise session(s) this week.",
                'suggestion' => 'Aim for at least 3-4 sessions per week for optimal health.'
            ];
        } else {
            $insights[] = [
                'type'       => 'exercise',
                'severity'   => 'positive',
                'message'    => "Great job! {$sessionCount} exercise sessions completed this week. 🏃",
                'suggestion' => 'Keep the momentum going!'
            ];
        }

        // Analyze food logging consistency from food_logs
        $mealData = $db->table('food_logs')
            ->select('COUNT(DISTINCT DATE(consumed_at)) as days_logged')
            ->where('user_id', $userId)
            ->where('deleted_at', null)
            ->where('consumed_at >=', $startDate . ' 00:00:00')
            ->get()
            ->getRowArray();

        if ($mealData) {
            $daysLogged = (int) ($mealData['days_logged'] ?? 0);

            if ($daysLogged > 0 && $daysLogged < 5) {
                $insights[] = [
                    'type'       => 'nutrition',
                    'severity'   => 'warning',
                    'message'    => "You logged meals on only {$daysLogged} day(s) this week.",
                    'suggestion' => 'Consistent logging helps AI provide better diet recommendations.'
                ];
            }
        }

        return $insights;
    }

    /**
     * Save insights to database and optionally notify user
     */
    private function saveInsights(int $userId, array $insights): void
    {
        $db = \Config\Database::connect();

        foreach ($insights as $insight) {
            $db->table('user_insights')->insert([
                'user_id'    => $userId,
                'type'       => $insight['type'],
                'severity'   => $insight['severity'],
                'message'    => $insight['message'],
                'suggestion' => $insight['suggestion'],
                'created_at' => date('Y-m-d H:i:s')
            ]);
        }

        // Send summary notification. created_by is a NOT NULL foreign key
        // to users.id with no "system" account to attribute automated
        // notifications to (Phase 6 fix: this previously used 0, which
        // violated the FK on every run); the recipient is used instead,
        // matching how this app has no separate system-actor concept.
        $notificationService = new \App\Libraries\NotificationService();
        $notificationService->createNotification([
            'user_ids'   => [$userId],
            'created_by' => $userId,
            'message'    => '📊 Your weekly wellness insights are ready! Check your dashboard.',
            'type'       => 'wellness_insight',
            'link'       => '/insights'
        ]);
    }
}
