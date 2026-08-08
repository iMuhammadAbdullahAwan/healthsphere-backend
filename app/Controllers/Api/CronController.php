<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

/**
 * Web Cron Controller for Webhook Execution (e.g. IONOS shared hosting)
 * 
 * Endpoint: GET /api/cron/run?token=YOUR_CRON_SECRET
 * Can be called by IONOS web cron every minute:
 * curl -s "https://yourdomain.com/api/cron/run?token=healthsphere_secure_cron_token_2026"
 */
class CronController extends BaseController
{
    private string $cronSecret = 'healthsphere_secure_cron_token_2026';

    public function run(): ResponseInterface
    {
        // 1. Secure Authentication
        $token = $this->request->getGet('token') ?? $this->request->getHeaderLine('X-Cron-Token');
        $expectedToken = getenv('CRON_SECRET') ?: $this->cronSecret;

        if (!hash_equals($expectedToken, $token)) {
            return sendApiResponse(null, 'Unauthorized cron token', 401);
        }

        $now = new \DateTime();
        $currentHour = (int) $now->format('H');
        $currentMinute = (int) $now->format('i');
        $currentDay = (int) $now->format('w'); // 0 = Sunday
        $currentTime = $now->format('H:i');

        $tasks = [
            [
                'name'      => 'Dispatch Schedule Reminders',
                'command'   => 'schedules:dispatch-reminders',
                'class'     => \App\Commands\DispatchScheduleReminders::class,
                'params'    => [],
                'frequency' => 'everyMinute',
                'enabled'   => true,
            ],
            [
                'name'      => 'Process Job Queue (Web Batch)',
                'command'   => 'queue:work --once',
                'class'     => \App\Commands\QueueWorker::class,
                'params'    => ['once' => true],
                'frequency' => 'everyMinute',
                'enabled'   => true,
            ],
            [
                'name'      => 'Wellness Reminders',
                'command'   => 'wellness:reminders',
                'class'     => \App\Commands\SendWellnessReminders::class,
                'params'    => [],
                'frequency' => 'hourly',
                'time'      => '00', // minute 0 of the hour
                'hours'     => [6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22],
                'enabled'   => true,
            ],
            [
                'name'      => 'Generate Diet Plans',
                'command'   => 'diet:generate',
                'class'     => \App\Commands\GenerateDietPlans::class,
                'params'    => [],
                'frequency' => 'daily',
                'time'      => '05:00', // 5 AM UTC
                'enabled'   => true,
            ],
            [
                'name'      => 'Generate Schedule Logs',
                'command'   => 'schedules:generate-logs',
                'class'     => \App\Commands\GenerateScheduleLogs::class,
                'params'    => ['days' => 7],
                'frequency' => 'daily',
                'time'      => '00:00', // Midnight UTC
                'enabled'   => true,
            ],
            [
                'name'      => 'Analyze Wellness Trends',
                'command'   => 'wellness:analyze',
                'class'     => \App\Commands\AnalyzeWellnessTrends::class,
                'params'    => [],
                'frequency' => 'weekly',
                'time'      => '22:00', // 10 PM UTC
                'day'       => 0, // Sunday
                'enabled'   => true,
            ],
        ];

        $results = [];
        $ranCount = 0;

        $logger = Services::logger();
        $commands = Services::commands();

        foreach ($tasks as $task) {
            if (!$task['enabled']) {
                continue;
            }

            if ($this->shouldRun($task, $currentHour, $currentMinute, $currentDay, $currentTime)) {
                $taskName = $task['name'];
                $className = $task['class'];
                $params = $task['params'];

                ob_start();
                $status = 'success';
                $errorMessage = null;

                try {
                    $cmdInstance = new $className($logger, $commands);
                    $cmdInstance->run($params);
                } catch (\Throwable $e) {
                    $status = 'failed';
                    $errorMessage = $e->getMessage();
                    log_message('error', "Web Cron Task [{$taskName}] Failed: " . $e->getMessage() . " " . $e->getTraceAsString());
                }

                $output = ob_get_clean();
                if ($errorMessage) {
                    $output .= "\nError: " . $errorMessage;
                }

                $this->logTaskRun($taskName, $task['command'], $status, trim($output));

                $results[] = [
                    'task'   => $taskName,
                    'status' => $status,
                    'output' => trim($output),
                ];
                $ranCount++;
            }
        }

        return sendApiResponse([
            'executed_count' => $ranCount,
            'timestamp'      => $now->format('Y-m-d H:i:s'),
            'tasks_executed' => $results
        ], "Web cron batch completed successfully", 200);
    }

    /**
     * Determine if a task should run based on current time
     */
    private function shouldRun(array $task, int $hour, int $minute, int $day, string $time): bool
    {
        switch ($task['frequency']) {
            case 'everyMinute':
                return true;

            case 'hourly':
                $targetMinute = (int) ($task['time'] ?? '00');
                $shouldRunThisHour = true;
                if (isset($task['hours']) && is_array($task['hours'])) {
                    $shouldRunThisHour = in_array($hour, $task['hours']);
                }
                return $minute === $targetMinute && $shouldRunThisHour;

            case 'daily':
                return $time === $task['time'];

            case 'weekly':
                return $day === ($task['day'] ?? 0) && $time === $task['time'];

            default:
                return false;
        }
    }

    /**
     * Log task execution to database
     */
    private function logTaskRun(string $taskName, string $command, string $status, string $output): void
    {
        try {
            $db = \Config\Database::connect();
            $db->table('scheduled_task_logs')->insert([
                'task_name'   => $taskName,
                'command'     => 'web_cron: ' . $command,
                'status'      => $status,
                'output'      => substr($output, 0, 5000), // cap length
                'executed_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Could not log web cron task run: ' . $e->getMessage());
        }
    }
}
