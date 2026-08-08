<?php

namespace App\Libraries;

class DemoDataBootstrapService
{
    private const DEMO_EMAIL = 'immuhammadabdullahawan@gmail.com';
    private const DEMO_PASSWORD = 'immuhammadabdullahawan';
    private const DEMO_NAME = 'Muhammad Abdullah Awan';

    protected \CodeIgniter\Database\BaseConnection $db;

    public function __construct()
    {
        $this->db = \Config\Database::connect();
    }

    public function seedDemoUser(): array
    {
        $this->db->transBegin();

        try {
            $existingUser = $this->db->table('users')
                ->where('email', self::DEMO_EMAIL)
                ->get()
                ->getRowArray();

            if ($existingUser) {
                $this->purgeExistingData((int) $existingUser['id']);
            }

            $userId = $this->createUser();
            $healthProfileId = $this->createHealthProfile($userId);
            $dietPlanIds = $this->createDietPlans($userId);
            $scheduleIds = $this->createSchedules($userId);
            $this->createScheduleLogs($userId, $scheduleIds);
            $this->createScheduleHistory($userId, $scheduleIds);
            $this->createFoodLogs($userId);
            $this->createStepSessions($userId);
            $this->createExerciseLogs($userId);
            $this->createDeviceReadings($userId);
            $this->createWellnessScores($userId);
            $this->createUserInsights($userId);
            $this->createNotifications($userId, $scheduleIds, $dietPlanIds);
            $this->createScheduledTaskLogs();
            $this->createJobQueueEntries($userId);

            $this->db->transCommit();

            return [
                'user' => [
                    'id' => $userId,
                    'email' => self::DEMO_EMAIL,
                    'full_name' => self::DEMO_NAME,
                ],
                'created' => [
                    'health_profile_id' => $healthProfileId,
                    'diet_plans' => count($dietPlanIds),
                    'schedules' => count($scheduleIds),
                    'schedule_logs' => count($scheduleIds),
                    'schedule_history' => 5,
                    'food_logs' => 5,
                    'step_sessions' => 5,
                    'exercise_logs' => 5,
                    'device_readings' => 5,
                    'wellness_scores' => 5,
                    'user_insights' => 5,
                    'notifications' => 5,
                    'scheduled_task_logs' => 5,
                    'job_queue' => 5,
                ],
            ];
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    protected function createUser(): int
    {
        $now = $this->now();

        $this->db->table('users')->insert([
            'email' => self::DEMO_EMAIL,
            'password_hash' => password_hash(self::DEMO_PASSWORD, PASSWORD_BCRYPT),
            'full_name' => self::DEMO_NAME,
            'date_of_birth' => '1992-08-14',
            'gender' => 'male',
            'phone' => '+923001234567',
            'profile_img' => 'https://ui-avatars.com/api/?name=Muhammad+Abdullah+Awan&background=0D8ABC&color=fff',
            'subscription_tier' => 'premium',
            'role' => 'user',
            'step_tracking_enabled' => 1,
            'daily_step_goal' => 12000,
            'email_verified_at' => $now,
            'last_login' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->db->insertID();
    }

    protected function purgeExistingData(int $userId): void
    {
        $this->db->table('notification_users')->where('user_id', $userId)->delete();
        $this->db->table('notifications')->where('created_by', $userId)->delete();
        $this->db->table('schedule_history')->where('user_id', $userId)->delete();
        $this->db->table('schedule_logs')->where('user_id', $userId)->delete();
        $this->db->table('schedules')->where('user_id', $userId)->delete();
        $this->db->table('food_logs')->where('user_id', $userId)->delete();
        $this->db->table('step_sessions')->where('user_id', $userId)->delete();
        $this->db->table('exercise_logs')->where('user_id', $userId)->delete();
        $this->db->table('device_readings')->where('user_id', $userId)->delete();
        $this->db->table('wellness_scores')->where('user_id', $userId)->delete();
        $this->db->table('diet_plans')->where('user_id', $userId)->delete();
        $this->db->table('health_profiles')->where('user_id', $userId)->delete();
        $this->db->table('user_insights')->where('user_id', $userId)->delete();
        $this->db->table('scheduled_task_logs')->like('task_name', 'bootstrap:', 'after')->delete();
        $this->db->table('job_queue')->like('payload', self::DEMO_EMAIL)->delete();
        $this->db->table('users')->where('id', $userId)->delete();
    }

    protected function createHealthProfile(int $userId): int
    {
        $now = $this->now();

        $this->db->table('health_profiles')->insert([
            'user_id' => $userId,
            'age' => 33,
            'gender' => 'male',
            'height' => 178,
            'weight' => 82,
            'bmi' => 25.9,
            'activity_level' => 'moderate',
            'health_goals' => 'Improve daily activity, stabilize nutrition, and maintain consistent sleep and hydration habits.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->db->insertID();
    }

    protected function createDietPlans(int $userId): array
    {
        $now = new \DateTimeImmutable('now');
        $plans = [
            ['Balanced Lean Bulk', 0, 6, 2500, 'active'],
            ['Cutting Phase', 7, 13, 2200, 'active'],
            ['Maintenance Week', 14, 20, 2400, 'paused'],
            ['High Protein Reset', 21, 27, 2550, 'completed'],
            ['Hydration Focus Plan', 28, 34, 2300, 'active'],
        ];

        $ids = [];
        foreach ($plans as [$name, $startOffset, $endOffset, $calories, $status]) {
            $startDate = $now->modify('+' . $startOffset . ' days')->format('Y-m-d');
            $endDate = $now->modify('+' . $endOffset . ' days')->format('Y-m-d');

            $this->db->table('diet_plans')->insert([
                'user_id' => $userId,
                'plan_name' => $name,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'calorie_target' => $calories,
                'status' => $status,
                'generated_by' => 'AI',
                'meals_breakdown' => json_encode([
                    'breakfast' => ['oats', 'eggs', 'fruit'],
                    'lunch' => ['rice', 'chicken', 'salad'],
                    'dinner' => ['protein', 'vegetables', 'yogurt'],
                ]),
                'created_at' => $this->dateTimeOffset($startOffset, '08:00:00'),
                'updated_at' => $this->dateTimeOffset($startOffset, '08:00:00'),
            ]);

            $ids[] = (int) $this->db->insertID();
        }

        return $ids;
    }

    protected function createSchedules(int $userId): array
    {
        $now = new \DateTimeImmutable('now');
        $schedules = [
            [
                'schedule_type' => 'medicine',
                'title' => 'Morning Blood Pressure Tablet',
                'description' => 'Daily medicine reminder for blood pressure control.',
                'start_offset' => 0,
                'time' => '07:30:00',
                'repeat_type' => 'daily',
                'repeat_days' => null,
                'end_condition' => 'never',
                'end_offset' => null,
                'medicine_details' => ['dosage' => '1 tablet', 'with_food' => true],
            ],
            [
                'schedule_type' => 'food',
                'title' => 'Breakfast Meal Plan',
                'description' => 'High protein breakfast reminder.',
                'start_offset' => 0,
                'time' => '08:30:00',
                'repeat_type' => 'daily',
                'repeat_days' => null,
                'end_condition' => 'never',
                'end_offset' => null,
                'food_details' => ['meal' => 'Greek yogurt, oats, berries'],
            ],
            [
                'schedule_type' => 'water',
                'title' => 'Hydration Reminder',
                'description' => 'Drink water regularly throughout the day.',
                'start_offset' => 0,
                'time' => '10:00:00',
                'repeat_type' => 'daily',
                'repeat_days' => null,
                'end_condition' => 'never',
                'end_offset' => null,
                'water_details' => ['ml' => 500, 'interval_minutes' => 120],
            ],
            [
                'schedule_type' => 'running',
                'title' => 'Evening Run',
                'description' => 'Cardio session for endurance and calories.',
                'start_offset' => 1,
                'time' => '18:15:00',
                'repeat_type' => 'weekly',
                'repeat_days' => [1, 3, 5],
                'end_condition' => 'on_date',
                'end_offset' => 28,
                'running_details' => ['distance_km' => 5, 'pace' => 'moderate'],
            ],
            [
                'schedule_type' => 'sleep',
                'title' => 'Sleep Window',
                'description' => 'Wind down and sleep on time.',
                'start_offset' => 0,
                'time' => '22:30:00',
                'repeat_type' => 'daily',
                'repeat_days' => null,
                'end_condition' => 'never',
                'end_offset' => null,
                'sleep_details' => ['target_hours' => 8, 'wind_down_minutes' => 30],
            ],
            [
                'schedule_type' => 'custom',
                'title' => 'Weekly Review',
                'description' => 'Review progress and plan the next week.',
                'start_offset' => 2,
                'time' => '20:00:00',
                'repeat_type' => 'weekly',
                'repeat_days' => [6],
                'end_condition' => 'after_occurrences',
                'end_offset' => null,
                'custom_details' => ['agenda' => 'Measure progress, set goals, review tasks'],
            ],
        ];

        $ids = [];
        foreach ($schedules as $schedule) {
            $startDate = $now->modify('+' . (int) $schedule['start_offset'] . ' days')->format('Y-m-d');
            $endDate = $schedule['end_condition'] === 'on_date'
                ? $now->modify('+' . (int) $schedule['end_offset'] . ' days')->format('Y-m-d')
                : null;

            $row = [
                'user_id' => $userId,
                'schedule_type' => $schedule['schedule_type'],
                'title' => $schedule['title'],
                'description' => $schedule['description'],
                'start_date' => $startDate,
                'start_time' => $schedule['time'],
                'repeat_type' => $schedule['repeat_type'],
                'repeat_days' => $schedule['repeat_days'] ? json_encode($schedule['repeat_days']) : null,
                'end_condition' => $schedule['end_condition'],
                'end_date' => $endDate,
                'max_occurrences' => $schedule['end_condition'] === 'after_occurrences' ? 12 : null,
                'reminder_enabled' => 1,
                'reminder_mode' => 'notification',
                'status' => 'active',
                'medicine_details' => null,
                'food_details' => null,
                'water_details' => null,
                'running_details' => null,
                'sleep_details' => null,
                'custom_details' => null,
                'created_at' => $this->dateTimeOffset((int) $schedule['start_offset'], '06:00:00'),
                'updated_at' => $this->dateTimeOffset((int) $schedule['start_offset'], '06:00:00'),
            ];

            $detailsField = $schedule['schedule_type'] . '_details';
            $row[$detailsField] = json_encode($schedule[$detailsField]);

            $this->db->table('schedules')->insert($row);
            $ids[] = (int) $this->db->insertID();
        }

        return $ids;
    }

    protected function createScheduleLogs(int $userId, array $scheduleIds): void
    {
        $statuses = ['pending', 'completed', 'skipped', 'missed', 'pending', 'pending'];

        foreach ($scheduleIds as $index => $scheduleId) {
            $scheduledFor = $this->dateTimeOffset(- (5 - $index), '09:00:00');

            $this->db->table('schedule_logs')->insert([
                'schedule_id' => $scheduleId,
                'user_id' => $userId,
                'scheduled_for' => $scheduledFor,
                'completed_at' => in_array($statuses[$index], ['completed', 'skipped'], true) ? $this->dateTimeOffset(- (5 - $index), '09:20:00') : null,
                'status' => $statuses[$index],
                'notes' => $statuses[$index] === 'pending' ? 'Upcoming reminder for demo testing.' : 'Seeded occurrence for feature testing.',
                'notified_at' => $this->dateTimeOffset(- (5 - $index), '08:45:00'),
                'created_at' => $this->dateTimeOffset(- (5 - $index), '08:40:00'),
                'updated_at' => $this->dateTimeOffset(- (5 - $index), '08:40:00'),
            ]);
        }
    }

    protected function createScheduleHistory(int $userId, array $scheduleIds): void
    {
        $historyStatuses = ['completed', 'completed', 'skipped', 'missed', 'completed'];

        foreach (array_slice($scheduleIds, 0, 5) as $index => $scheduleId) {
            $schedule = $this->db->table('schedules')->where('id', $scheduleId)->get()->getRowArray();
            $scheduledFor = $this->dateTimeOffset(- (10 - $index), '09:00:00');

            $this->db->table('schedule_history')->insert([
                'original_log_id' => null,
                'schedule_id' => $scheduleId,
                'user_id' => $userId,
                'scheduled_for' => $scheduledFor,
                'status' => $historyStatuses[$index],
                'notes' => 'Historical seeded record for reporting and export tests.',
                'notified_at' => $this->dateTimeOffset(- (10 - $index), '08:45:00'),
                'completed_at' => in_array($historyStatuses[$index], ['completed', 'skipped'], true) ? $this->dateTimeOffset(- (10 - $index), '09:18:00') : null,
                'schedule_snapshot' => $schedule ? json_encode($schedule) : null,
                'archived_at' => $this->dateTimeOffset(- (10 - $index), '09:30:00'),
                'created_at' => $this->dateTimeOffset(- (10 - $index), '09:30:00'),
                'updated_at' => $this->dateTimeOffset(- (10 - $index), '09:30:00'),
            ]);
        }
    }

    protected function createFoodLogs(int $userId): void
    {
        $meals = [
            ['Breakfast Bowl', 'breakfast', 420, 28, 35, 16, 7, 9, 410],
            ['Chicken Rice Plate', 'lunch', 610, 42, 58, 20, 8, 11, 620],
            ['Fruit Yogurt Snack', 'snack', 180, 10, 22, 5, 3, 17, 95],
            ['Grilled Salmon Dinner', 'dinner', 540, 38, 18, 30, 4, 6, 520],
            ['Protein Smoothie', 'snack', 240, 24, 18, 6, 2, 14, 210],
        ];

        foreach ($meals as $index => [$name, $mealType, $calories, $protein, $carbs, $fat, $fiber, $sugar, $sodium]) {
            $this->db->table('food_logs')->insert([
                'user_id' => $userId,
                'food_name' => $name,
                'image_path' => 'uploads/food/demo_' . ($index + 1) . '.jpg',
                'portion_size' => '1 serving',
                'calories' => $calories,
                'protein' => $protein,
                'carbohydrates' => $carbs,
                'fat' => $fat,
                'fiber' => $fiber,
                'sugar' => $sugar,
                'sodium' => $sodium,
                'other_nutrients' => json_encode(['vitamin_c' => 20 + $index, 'iron' => 3 + $index]),
                'confidence_score' => 90 - ($index * 2),
                'raw_analysis' => json_encode(['source' => 'demo-bootstrap', 'meal_type' => $mealType]),
                'meal_type' => $mealType,
                'consumed_at' => $this->dateTimeOffset(-$index, '13:00:00'),
                'created_at' => $this->dateTimeOffset(-$index, '13:10:00'),
                'updated_at' => $this->dateTimeOffset(-$index, '13:10:00'),
            ]);
        }
    }

    protected function createStepSessions(int $userId): void
    {
        $sessions = [
            [8421, 6.20, 3720, 430, '2026-08-03 07:10:00'],
            [9180, 6.80, 4010, 470, '2026-08-04 07:05:00'],
            [10350, 7.35, 4380, 510, '2026-08-05 06:55:00'],
            [7650, 5.40, 3420, 390, '2026-08-06 07:15:00'],
            [11220, 8.10, 4725, 560, '2026-08-07 06:45:00'],
        ];

        foreach ($sessions as [$steps, $distanceKm, $duration, $calories, $startedAt]) {
            $this->db->table('step_sessions')->insert([
                'user_id' => $userId,
                'steps' => $steps,
                'distance_km' => $distanceKm,
                'duration_seconds' => $duration,
                'calories' => $calories,
                'started_at' => $startedAt,
                'created_at' => $startedAt,
                'updated_at' => $startedAt,
            ]);
        }
    }

    protected function createExerciseLogs(int $userId): void
    {
        $exercises = [
            ['Push Ups', '3 x 12', 18, 45, '2026-08-03 18:20:00'],
            ['Squats', '4 x 15', 20, 52, '2026-08-04 18:25:00'],
            ['Plank', '3 rounds', 10, 34, '2026-08-05 18:15:00'],
            ['Jumping Jacks', '5 x 30', 15, 48, '2026-08-06 18:30:00'],
            ['Yoga Flow', '1 session', 35, 70, '2026-08-07 19:00:00'],
        ];

        foreach ($exercises as [$name, $count, $minutes, $calories, $performedAt]) {
            $this->db->table('exercise_logs')->insert([
                'user_id' => $userId,
                'exercise_name' => $name,
                'count' => $count,
                'duration_minutes' => $minutes,
                'calories_burned' => $calories,
                'performed_at' => $performedAt,
                'notes' => 'Seeded exercise log for testing full reporting.',
                'created_at' => $performedAt,
                'updated_at' => $performedAt,
            ]);
        }
    }

    protected function createDeviceReadings(int $userId): void
    {
        $readings = [
            ['Blood Glucose Monitor', 92.4, 'mg/dL', 'normal', '2026-08-03 08:20:00'],
            ['Blood Pressure Cuff', 118.0, 'systolic', 'normal', '2026-08-04 08:15:00'],
            ['Pulse Oximeter', 97.0, '%', 'normal', '2026-08-05 08:10:00'],
            ['Blood Glucose Monitor', 142.7, 'mg/dL', 'high', '2026-08-06 08:25:00'],
            ['Blood Pressure Cuff', 88.0, 'systolic', 'low', '2026-08-07 08:12:00'],
        ];

        foreach ($readings as [$deviceName, $value, $unit, $status, $recordedAt]) {
            $this->db->table('device_readings')->insert([
                'user_id' => $userId,
                'device_name' => $deviceName,
                'reading_value' => $value,
                'reading_unit' => $unit,
                'image_path' => null,
                'status' => $status,
                'recorded_at' => $recordedAt,
                'created_at' => $recordedAt,
                'updated_at' => $recordedAt,
            ]);
        }
    }

    protected function createWellnessScores(int $userId): void
    {
        $scores = [
            [72, 'fair', '2026-08-03'],
            [76, 'fair', '2026-08-04'],
            [81, 'optimal', '2026-08-05'],
            [68, 'fair', '2026-08-06'],
            [59, 'guarded', '2026-08-07'],
        ];

        foreach ($scores as [$score, $status, $scoreDate]) {
            $this->db->table('wellness_scores')->insert([
                'user_id' => $userId,
                'overall_score' => $score,
                'status' => $status,
                'breakdown' => json_encode([
                    'sleep' => $score - 6,
                    'hydration' => $score - 2,
                    'activity' => $score - 4,
                    'nutrition' => $score,
                ]),
                'ai_insight' => 'Seeded wellness insight for dashboard and trend testing.',
                'score_date' => $scoreDate,
                'created_at' => $scoreDate . ' 09:00:00',
                'updated_at' => $scoreDate . ' 09:00:00',
            ]);
        }
    }

    protected function createUserInsights(int $userId): void
    {
        $insights = [
            ['hydration', 'info', 'Hydration is steady but can improve after lunch.', 'Drink one extra glass between meals.'],
            ['sleep', 'warning', 'Sleep window has drifted later during the week.', 'Aim to sleep before 10:30 PM.'],
            ['nutrition', 'positive', 'Protein intake is consistently above target.', 'Maintain the current meal structure.'],
            ['activity', 'info', 'Daily step count is close to goal on weekdays.', 'Add a short evening walk on weekends.'],
            ['recovery', 'alert', 'Post-workout recovery needs more consistency.', 'Stretch after exercise and hydrate immediately.'],
        ];

        foreach ($insights as [$type, $severity, $message, $suggestion]) {
            $this->db->table('user_insights')->insert([
                'user_id' => $userId,
                'type' => $type,
                'severity' => $severity,
                'message' => $message,
                'suggestion' => $suggestion,
                'is_read' => 0,
                'created_at' => $this->now(),
            ]);
        }
    }

    protected function createNotifications(int $userId, array $scheduleIds, array $dietPlanIds): void
    {
        $notifications = [
            ['schedule_reminder', 'Time to take your morning medicine.', '/schedules/' . $scheduleIds[0], $scheduleIds[0], 0],
            ['schedule_reminder', 'Drink water and keep hydration on track.', '/schedules/' . $scheduleIds[2], $scheduleIds[2], 1],
            ['diet_plan', 'Your personalized diet plan is ready.', '/reports/export?format=pdf&module=all', $dietPlanIds[0], 0],
            ['insight', 'Weekly wellness insight is available.', null, null, 1],
            ['exercise', 'Evening exercise reminder for today.', '/schedules/' . $scheduleIds[3], $scheduleIds[3], 0],
        ];

        foreach ($notifications as $index => [$type, $message, $link, $relatedId, $isRead]) {
            $createdAt = $this->dateTimeOffset(-$index, '11:00:00');

            $this->db->table('notifications')->insert([
                'created_by' => $userId,
                'message' => $message,
                'type' => $type,
                'link' => $link,
                'related_id' => $relatedId,
                'created_at' => $createdAt,
            ]);

            $notificationId = (int) $this->db->insertID();

            $this->db->table('notification_users')->insert([
                'notification_id' => $notificationId,
                'user_id' => $userId,
                'is_read' => $isRead,
                'read_at' => $isRead ? $this->dateTimeOffset(-$index, '11:20:00') : null,
                'created_at' => $createdAt,
            ]);
        }
    }

    protected function createScheduledTaskLogs(): void
    {
        $tasks = [
            ['bootstrap:task:schedule', 'php spark task:schedule', 'success', 'Demo task scheduler executed successfully.'],
            ['bootstrap:schedules:dispatch-reminders', 'php spark schedules:dispatch-reminders', 'success', 'Reminders queued for demo user.'],
            ['bootstrap:wellness:reminders', 'php spark wellness:reminders', 'success', 'Wellness reminders generated.'],
            ['bootstrap:diet:generate', 'php spark diet:generate', 'success', 'Diet plans refreshed for demo user.'],
            ['bootstrap:wellness:analyze', 'php spark wellness:analyze', 'success', 'Weekly wellness analysis completed.'],
        ];

        foreach ($tasks as [$taskName, $command, $status, $output]) {
            $executedAt = $this->now();

            $this->db->table('scheduled_task_logs')->insert([
                'task_name' => $taskName,
                'command' => $command,
                'status' => $status,
                'output' => $output,
                'executed_at' => $executedAt,
            ]);
        }
    }

    protected function createJobQueueEntries(int $userId): void
    {
        $jobs = [
            ['send_notification', ['bootstrap_owner' => self::DEMO_EMAIL, 'user_id' => $userId, 'title' => 'Demo notification'], 'completed', 10, 0, null],
            ['send_email', ['bootstrap_owner' => self::DEMO_EMAIL, 'user_id' => $userId, 'subject' => 'Welcome'], 'completed', 5, 0, null],
            ['ml_inference', ['bootstrap_owner' => self::DEMO_EMAIL, 'user_id' => $userId, 'model' => 'wellness'], 'completed', 7, 0, null],
            ['generate_report', ['bootstrap_owner' => self::DEMO_EMAIL, 'user_id' => $userId, 'module' => 'all'], 'failed', 9, 1, 'Demo report render timeout.'],
            ['send_notification', ['bootstrap_owner' => self::DEMO_EMAIL, 'user_id' => $userId, 'title' => 'Reminder follow-up'], 'completed', 10, 0, null],
        ];

        foreach ($jobs as [$type, $payload, $status, $priority, $attempts, $lastError]) {
            $createdAt = $this->now();
            $result = $status === 'completed' ? json_encode(['ok' => true]) : null;

            $this->db->table('job_queue')->insert([
                'type' => $type,
                'payload' => json_encode($payload),
                'status' => $status,
                'priority' => $priority,
                'attempts' => $attempts,
                'run_at' => $createdAt,
                'created_at' => $createdAt,
                'started_at' => $status === 'completed' ? $createdAt : null,
                'completed_at' => $status === 'completed' ? $createdAt : null,
                'failed_at' => $status === 'failed' ? $createdAt : null,
                'last_error' => $lastError,
                'result' => $result,
            ]);
        }
    }

    protected function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    protected function dateTimeOffset(int $days, string $time): string
    {
        return (new \DateTimeImmutable('now'))
            ->modify(($days >= 0 ? '+' : '') . $days . ' days')
            ->setTime((int) substr($time, 0, 2), (int) substr($time, 3, 2), (int) substr($time, 6, 2))
            ->format('Y-m-d H:i:s');
    }
}
