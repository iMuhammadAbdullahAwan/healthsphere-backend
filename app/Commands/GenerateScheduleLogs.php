<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use App\Models\ScheduleModel;
use App\Models\ScheduleLogModel;

/**
 * Generate schedule_logs for upcoming occurrences
 * Usage: php spark schedules:generate-logs --days=7
 */
class GenerateScheduleLogs extends BaseCommand
{
    protected $group = 'HealthSphere';
    protected $name = 'schedules:generate-logs';
    protected $description = 'Generate schedule log occurrences for active schedules';
    protected $usage = 'schedules:generate-logs [--days=<n>]';

    public function run(array $params)
    {
        $days = (int) ($params['days'] ?? CLI::getOption('days') ?? 7);
        $today = new \DateTime();
        $future = (clone $today)->modify("+{$days} days");

        CLI::write("Generating schedule logs for next {$days} days...", 'yellow');

        $scheduleModel = new ScheduleModel();
        $logModel = new ScheduleLogModel();

        $schedules = $scheduleModel->where('status', 'active')->findAll();
        $created = 0;

        foreach ($schedules as $s) {
            $from = max(new \DateTime($s['start_date']), $today);
            $created += $logModel->generateForSchedule($s, $from, $future);
        }

        CLI::write("Created {$created} schedule log(s).", 'green');
    }
}
