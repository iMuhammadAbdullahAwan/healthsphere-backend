<?php

namespace App\Libraries;

use Dompdf\Dompdf;
use Dompdf\Options;

class ReportExportService
{
    private $db;

    public function __construct()
    {
        $this->db = \Config\Database::connect();
    }

    /**
     * Generate an export in PDF or CSV format
     */
    public function generateExport(int $userId, string $format = 'pdf', string $module = 'all'): array
    {
        $user = $this->db->table('users')->where('id', $userId)->get()->getRowArray();
        if (!$user) {
            throw new \Exception("User not found");
        }

        $data = $this->gatherReportData($userId, $module);

        if ($format === 'csv') {
            if ($module === 'all') {
                return $this->generateMultiCsvZip($user, $data);
            } else {
                return $this->generateSingleCsv($user, $module, $data);
            }
        } else {
            return $this->generatePdfReport($user, $module, $data);
        }
    }

    /**
     * Gather data for export
     */
    private function gatherReportData(int $userId, string $module): array
    {
        $data = [];

        // 1. User details & Overall summary stats
        $statsController = new \App\Controllers\Api\StatsController();
        // Use reflection or duplicate stats gathering if needed. Since StatsController methods are private, let's gather directly:
        $data['summary'] = $this->getAggregatedSummary($userId);

        // 2. Module specific lists
        if ($module === 'all' || $module === 'scheduler') {
            $data['schedules'] = $this->db->table('schedules')->where('user_id', $userId)->get()->getResultArray();
            $data['schedule_history'] = $this->db->table('schedule_history')
                ->where('user_id', $userId)
                ->orderBy('scheduled_for', 'DESC')
                ->limit(500)
                ->get()->getResultArray();
        }

        if ($module === 'all' || $module === 'device_guider') {
            $data['device_readings'] = $this->db->table('device_readings')
                ->where('user_id', $userId)
                ->where('deleted_at', null)
                ->orderBy('recorded_at', 'DESC')
                ->limit(500)
                ->get()->getResultArray();
        }

        if ($module === 'all' || $module === 'food_lens') {
            $data['food_logs'] = $this->db->table('food_logs')
                ->where('user_id', $userId)
                ->where('deleted_at', null)
                ->orderBy('consumed_at', 'DESC')
                ->limit(500)
                ->get()->getResultArray();
        }

        if ($module === 'all' || $module === 'steps') {
            $data['step_sessions'] = $this->db->table('step_sessions')
                ->where('user_id', $userId)
                ->orderBy('started_at', 'DESC')
                ->limit(500)
                ->get()->getResultArray();
        }

        if ($module === 'all' || $module === 'therapist') {
            $data['exercise_logs'] = $this->db->table('exercise_logs')
                ->where('user_id', $userId)
                ->orderBy('logged_at', 'DESC')
                ->limit(500)
                ->get()->getResultArray();
        }

        return $data;
    }

    /**
     * Get high-level aggregated summary
     */
    private function getAggregatedSummary(int $userId): array
    {
        // Scheduler
        $completedLogs = $this->db->table('schedule_history')->where('user_id', $userId)->where('status', 'completed')->countAllResults();
        $missedLogs = $this->db->table('schedule_history')->where('user_id', $userId)->whereIn('status', ['canceled', 'skipped', 'missed'])->countAllResults();
        $totalLogs = $completedLogs + $missedLogs;
        $adherenceRate = $totalLogs > 0 ? round(($completedLogs / $totalLogs) * 100, 2) : 0;

        // Food
        $foodLogs = $this->db->table('food_logs')->where('user_id', $userId)->where('deleted_at', null)->get()->getResultArray();
        $totalCals = 0;
        foreach ($foodLogs as $fl) {
            $totalCals += (float)$fl['calories'];
        }
        $avgCals = count($foodLogs) > 0 ? round($totalCals / count($foodLogs), 2) : 0;

        // Steps
        $stepSessions = $this->db->table('step_sessions')->where('user_id', $userId)->get()->getResultArray();
        $totalSteps = 0;
        foreach ($stepSessions as $ss) {
            $totalSteps += (int)$ss['steps'];
        }

        // Devices
        $readings = $this->db->table('device_readings')->where('user_id', $userId)->where('deleted_at', null)->countAllResults();

        return [
            'adherence_rate' => $adherenceRate,
            'total_completed_routines' => $completedLogs,
            'average_meal_calories' => $avgCals,
            'total_steps_recorded' => $totalSteps,
            'total_device_readings' => $readings,
            'generated_at' => date('Y-m-d H:i:s')
        ];
    }

    /**
     * Generate single CSV file
     */
    private function generateSingleCsv(array $user, string $module, array $data): array
    {
        $output = fopen('php://temp', 'r+');

        if ($module === 'scheduler' && isset($data['schedule_history'])) {
            fputcsv($output, ['Schedule ID', 'Scheduled For', 'Status', 'Completed At', 'Notes']);
            foreach ($data['schedule_history'] as $row) {
                fputcsv($output, [$row['schedule_id'], $row['scheduled_for'], $row['status'], $row['completed_at'] ?? 'N/A', $row['notes'] ?? '']);
            }
        } elseif ($module === 'device_guider' && isset($data['device_readings'])) {
            fputcsv($output, ['Reading ID', 'Device Name', 'Recorded At', 'Status', 'Raw Data', 'Notes']);
            foreach ($data['device_readings'] as $row) {
                fputcsv($output, [$row['id'], $row['device_name'], $row['recorded_at'], $row['status'], is_array($row['raw_data']) ? json_encode($row['raw_data']) : $row['raw_data'], $row['notes'] ?? '']);
            }
        } elseif ($module === 'food_lens' && isset($data['food_logs'])) {
            fputcsv($output, ['Log ID', 'Food Name', 'Calories', 'Protein (g)', 'Carbs (g)', 'Fat (g)', 'Consumed At']);
            foreach ($data['food_logs'] as $row) {
                fputcsv($output, [$row['id'], $row['food_name'], $row['calories'], $row['protein'], $row['carbohydrates'], $row['fat'], $row['consumed_at']]);
            }
        } elseif ($module === 'steps' && isset($data['step_sessions'])) {
            fputcsv($output, ['Session ID', 'Steps', 'Distance (km)', 'Calories Burned', 'Started At', 'Ended At']);
            foreach ($data['step_sessions'] as $row) {
                fputcsv($output, [$row['id'], $row['steps'], $row['distance_km'], $row['calories'], $row['started_at'], $row['ended_at'] ?? 'N/A']);
            }
        } elseif ($module === 'therapist' && isset($data['exercise_logs'])) {
            fputcsv($output, ['Log ID', 'Exercise Name', 'Duration (min)', 'Calories Burned', 'Logged At']);
            foreach ($data['exercise_logs'] as $row) {
                fputcsv($output, [$row['id'], $row['exercise_name'], $row['duration_minutes'], $row['calories_burned'], $row['logged_at']]);
            }
        } else {
            // Summary
            fputcsv($output, ['Metric', 'Value']);
            foreach ($data['summary'] as $k => $v) {
                fputcsv($output, [ucwords(str_replace('_', ' ', $k)), $v]);
            }
        }

        rewind($output);
        $csvContent = stream_get_contents($output);
        fclose($output);

        $filename = "healthsphere_{$module}_export_" . date('Ymd_His') . ".csv";
        return [
            'content_type' => 'text/csv',
            'filename'     => $filename,
            'content'      => $csvContent
        ];
    }

    /**
     * Generate ZIP archive containing multiple CSVs
     */
    private function generateMultiCsvZip(array $user, array $data): array
    {
        $zipFile = WRITEPATH . 'uploads/export_' . md5(uniqid()) . '.zip';
        if (!is_dir(WRITEPATH . 'uploads')) {
            mkdir(WRITEPATH . 'uploads', 0777, true);
        }

        $zip = new \ZipArchive();
        if ($zip->open($zipFile, \ZipArchive::CREATE) !== true) {
            throw new \Exception("Could not create ZIP file");
        }

        // Summary CSV
        $sum = fopen('php://temp', 'r+');
        fputcsv($sum, ['Metric', 'Value']);
        foreach ($data['summary'] as $k => $v) {
            fputcsv($sum, [ucwords(str_replace('_', ' ', $k)), $v]);
        }
        rewind($sum);
        $zip->addFromString('summary_stats.csv', stream_get_contents($sum));
        fclose($sum);

        // Schedules CSV
        if (isset($data['schedule_history'])) {
            $sh = fopen('php://temp', 'r+');
            fputcsv($sh, ['Schedule ID', 'Scheduled For', 'Status', 'Completed At', 'Notes']);
            foreach ($data['schedule_history'] as $row) {
                fputcsv($sh, [$row['schedule_id'], $row['scheduled_for'], $row['status'], $row['completed_at'] ?? 'N/A', $row['notes'] ?? '']);
            }
            rewind($sh);
            $zip->addFromString('schedule_history.csv', stream_get_contents($sh));
            fclose($sh);
        }

        // Devices CSV
        if (isset($data['device_readings'])) {
            $dr = fopen('php://temp', 'r+');
            fputcsv($dr, ['Reading ID', 'Device Name', 'Recorded At', 'Status', 'Raw Data', 'Notes']);
            foreach ($data['device_readings'] as $row) {
                fputcsv($dr, [$row['id'], $row['device_name'], $row['recorded_at'], $row['status'], is_array($row['raw_data']) ? json_encode($row['raw_data']) : $row['raw_data'], $row['notes'] ?? '']);
            }
            rewind($dr);
            $zip->addFromString('device_readings.csv', stream_get_contents($dr));
            fclose($dr);
        }

        // Food CSV
        if (isset($data['food_logs'])) {
            $fl = fopen('php://temp', 'r+');
            fputcsv($fl, ['Log ID', 'Food Name', 'Calories', 'Protein (g)', 'Carbs (g)', 'Fat (g)', 'Consumed At']);
            foreach ($data['food_logs'] as $row) {
                fputcsv($fl, [$row['id'], $row['food_name'], $row['calories'], $row['protein'], $row['carbohydrates'], $row['fat'], $row['consumed_at']]);
            }
            rewind($fl);
            $zip->addFromString('food_logs.csv', stream_get_contents($fl));
            fclose($fl);
        }

        // Steps CSV
        if (isset($data['step_sessions'])) {
            $ss = fopen('php://temp', 'r+');
            fputcsv($ss, ['Session ID', 'Steps', 'Distance (km)', 'Calories Burned', 'Started At', 'Ended At']);
            foreach ($data['step_sessions'] as $row) {
                fputcsv($ss, [$row['id'], $row['steps'], $row['distance_km'], $row['calories'], $row['started_at'], $row['ended_at'] ?? 'N/A']);
            }
            rewind($ss);
            $zip->addFromString('step_sessions.csv', stream_get_contents($ss));
            fclose($ss);
        }

        // Exercises CSV
        if (isset($data['exercise_logs'])) {
            $el = fopen('php://temp', 'r+');
            fputcsv($el, ['Log ID', 'Exercise Name', 'Duration (min)', 'Calories Burned', 'Logged At']);
            foreach ($data['exercise_logs'] as $row) {
                fputcsv($el, [$row['id'], $row['exercise_name'], $row['duration_minutes'], $row['calories_burned'], $row['logged_at']]);
            }
            rewind($el);
            $zip->addFromString('exercise_logs.csv', stream_get_contents($el));
            fclose($el);
        }

        $zip->close();
        $zipContent = file_get_contents($zipFile);
        @unlink($zipFile);

        $filename = "healthsphere_complete_export_" . date('Ymd_His') . ".zip";
        return [
            'content_type' => 'application/zip',
            'filename'     => $filename,
            'content'      => $zipContent
        ];
    }

    /**
     * Generate PDF Report using Dompdf
     */
    private function generatePdfReport(array $user, string $module, array $data): array
    {
        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', true);
        $options->set('defaultFont', 'Helvetica');

        $dompdf = new Dompdf($options);

        // Build beautiful HTML
        $html = '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="utf-8">
            <title>HealthSphere Report</title>
            <style>
                body {
                    font-family: "Helvetica Neue", Helvetica, Arial, sans-serif;
                    color: #333;
                    line-height: 1.5;
                    font-size: 13px;
                }
                .header {
                    border-bottom: 3px solid #3b82f6;
                    padding-bottom: 15px;
                    margin-bottom: 25px;
                }
                .logo-title {
                    font-size: 26px;
                    font-weight: bold;
                    color: #1e3a8a;
                }
                .meta {
                    font-size: 12px;
                    color: #6b7280;
                    margin-top: 5px;
                }
                h1 {
                    color: #1e3a8a;
                    font-size: 20px;
                    margin-top: 25px;
                    border-bottom: 1px solid #e5e7eb;
                    padding-bottom: 5px;
                }
                .summary-box {
                    background-color: #eff6ff;
                    border-left: 4px solid #3b82f6;
                    padding: 15px;
                    margin-bottom: 25px;
                    border-radius: 4px;
                }
                .summary-grid {
                    width: 100%;
                }
                .summary-item {
                    width: 50%;
                    padding: 8px 0;
                }
                .summary-label {
                    font-weight: bold;
                    color: #1e40af;
                }
                table {
                    width: 100%;
                    border-collapse: collapse;
                    margin-top: 15px;
                    margin-bottom: 25px;
                }
                th {
                    background-color: #f3f4f6;
                    color: #374151;
                    font-weight: bold;
                    text-align: left;
                    padding: 10px;
                    border-bottom: 2px solid #d1d5db;
                }
                td {
                    padding: 10px;
                    border-bottom: 1px solid #e5e7eb;
                }
                tr:nth-child(even) td {
                    background-color: #f9fafb;
                }
                .badge {
                    padding: 3px 8px;
                    border-radius: 12px;
                    font-size: 11px;
                    font-weight: bold;
                }
                .badge-completed, .badge-normal {
                    background-color: #d1fae5;
                    color: #065f46;
                }
                .badge-pending {
                    background-color: #fef3c7;
                    color: #92400e;
                }
                .badge-abnormal, .badge-missed {
                    background-color: #fee2e2;
                    color: #991b1b;
                }
                .footer {
                    position: fixed;
                    bottom: -15px;
                    left: 0px;
                    right: 0px;
                    height: 30px;
                    text-align: center;
                    font-size: 11px;
                    color: #9ca3af;
                    border-top: 1px solid #e5e7eb;
                    padding-top: 5px;
                }
            </style>
        </head>
        <body>
            <div class="header">
                <div class="logo-title">HealthSphere Executive Report</div>
                <div class="meta">Generated for User ID: ' . htmlspecialchars($user['id'] . ' (' . ($user['name'] ?? $user['email'] ?? 'User') . ')') . ' &bull; Date: ' . date('F d, Y H:i:s') . '</div>
            </div>

            <div class="summary-box">
                <table class="summary-grid">
                    <tr>
                        <td class="summary-item"><span class="summary-label">Routine Adherence:</span> ' . $data['summary']['adherence_rate'] . '%</td>
                        <td class="summary-item"><span class="summary-label">Completed Routines:</span> ' . $data['summary']['total_completed_routines'] . '</td>
                    </tr>
                    <tr>
                        <td class="summary-item"><span class="summary-label">Average Meal Calories:</span> ' . $data['summary']['average_meal_calories'] . ' kcal</td>
                        <td class="summary-item"><span class="summary-label">Total Steps Recorded:</span> ' . number_format($data['summary']['total_steps_recorded']) . '</td>
                    </tr>
                </table>
            </div>';

        if ($module === 'all' || $module === 'scheduler') {
            $html .= '<h1>Routine & Schedule History</h1>';
            if (!empty($data['schedule_history'])) {
                $html .= '<table>
                    <thead>
                        <tr>
                            <th>Scheduled For</th>
                            <th>Status</th>
                            <th>Completed At</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody>';
                foreach (array_slice($data['schedule_history'], 0, 40) as $sh) {
                    $badge = $sh['status'] === 'completed' ? 'badge-completed' : ($sh['status'] === 'pending' ? 'badge-pending' : 'badge-missed');
                    $html .= '<tr>
                        <td>' . htmlspecialchars(substr($sh['scheduled_for'], 0, 16)) . '</td>
                        <td><span class="badge ' . $badge . '">' . htmlspecialchars(ucfirst($sh['status'])) . '</span></td>
                        <td>' . htmlspecialchars($sh['completed_at'] ?? '--') . '</td>
                        <td>' . htmlspecialchars(substr($sh['notes'] ?? '', 0, 30)) . '</td>
                    </tr>';
                }
                $html .= '</tbody></table>';
            } else {
                $html .= '<p style="color: #6b7280;">No schedule history recorded.</p>';
            }
        }

        if ($module === 'all' || $module === 'device_guider') {
            $html .= '<h1>Biomarker & Device Readings</h1>';
            if (!empty($data['device_readings'])) {
                $html .= '<table>
                    <thead>
                        <tr>
                            <th>Device Name</th>
                            <th>Recorded At</th>
                            <th>Status</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody>';
                foreach (array_slice($data['device_readings'], 0, 40) as $dr) {
                    $badge = $dr['status'] === 'normal' ? 'badge-normal' : 'badge-abnormal';
                    $html .= '<tr>
                        <td>' . htmlspecialchars($dr['device_name']) . '</td>
                        <td>' . htmlspecialchars(substr($dr['recorded_at'], 0, 16)) . '</td>
                        <td><span class="badge ' . $badge . '">' . htmlspecialchars(ucfirst($dr['status'])) . '</span></td>
                        <td>' . htmlspecialchars(substr($dr['notes'] ?? '', 0, 30)) . '</td>
                    </tr>';
                }
                $html .= '</tbody></table>';
            } else {
                $html .= '<p style="color: #6b7280;">No device readings recorded.</p>';
            }
        }

        if ($module === 'all' || $module === 'food_lens') {
            $html .= '<h1>Nutritional Analysis & Food Logs</h1>';
            if (!empty($data['food_logs'])) {
                $html .= '<table>
                    <thead>
                        <tr>
                            <th>Food Item</th>
                            <th>Calories</th>
                            <th>Macros (P / C / F)</th>
                            <th>Consumed At</th>
                        </tr>
                    </thead>
                    <tbody>';
                foreach (array_slice($data['food_logs'], 0, 40) as $fl) {
                    $html .= '<tr>
                        <td>' . htmlspecialchars($fl['food_name']) . '</td>
                        <td>' . htmlspecialchars($fl['calories']) . ' kcal</td>
                        <td>' . htmlspecialchars($fl['protein'] . 'g / ' . $fl['carbohydrates'] . 'g / ' . $fl['fat'] . 'g') . '</td>
                        <td>' . htmlspecialchars(substr($fl['consumed_at'], 0, 16)) . '</td>
                    </tr>';
                }
                $html .= '</tbody></table>';
            } else {
                $html .= '<p style="color: #6b7280;">No food logs recorded.</p>';
            }
        }

        if ($module === 'all' || $module === 'steps') {
            $html .= '<h1>Activity & Step Tracking</h1>';
            if (!empty($data['step_sessions'])) {
                $html .= '<table>
                    <thead>
                        <tr>
                            <th>Started At</th>
                            <th>Steps</th>
                            <th>Distance</th>
                            <th>Calories Burned</th>
                        </tr>
                    </thead>
                    <tbody>';
                foreach (array_slice($data['step_sessions'], 0, 40) as $ss) {
                    $html .= '<tr>
                        <td>' . htmlspecialchars(substr($ss['started_at'], 0, 16)) . '</td>
                        <td>' . number_format($ss['steps']) . '</td>
                        <td>' . htmlspecialchars($ss['distance_km']) . ' km</td>
                        <td>' . htmlspecialchars($ss['calories']) . ' kcal</td>
                    </tr>';
                }
                $html .= '</tbody></table>';
            } else {
                $html .= '<p style="color: #6b7280;">No step tracking sessions recorded.</p>';
            }
        }

        if ($module === 'all' || $module === 'therapist') {
            $html .= '<h1>Therapeutic Exercises</h1>';
            if (!empty($data['exercise_logs'])) {
                $html .= '<table>
                    <thead>
                        <tr>
                            <th>Exercise Name</th>
                            <th>Duration</th>
                            <th>Calories Burned</th>
                            <th>Logged At</th>
                        </tr>
                    </thead>
                    <tbody>';
                foreach (array_slice($data['exercise_logs'], 0, 40) as $el) {
                    $html .= '<tr>
                        <td>' . htmlspecialchars($el['exercise_name']) . '</td>
                        <td>' . htmlspecialchars($el['duration_minutes']) . ' min</td>
                        <td>' . htmlspecialchars($el['calories_burned']) . ' kcal</td>
                        <td>' . htmlspecialchars(substr($el['logged_at'], 0, 16)) . '</td>
                    </tr>';
                }
                $html .= '</tbody></table>';
            } else {
                $html .= '<p style="color: #6b7280;">No exercise logs recorded.</p>';
            }
        }

        $html .= '
            <div class="footer">
                HealthSphere Health & Wellness Platform &bull; Page generated securely
            </div>
        </body>
        </html>';

        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $pdfContent = $dompdf->output();

        $filename = "healthsphere_{$module}_report_" . date('Ymd_His') . ".pdf";
        return [
            'content_type' => 'application/pdf',
            'filename'     => $filename,
            'content'      => $pdfContent
        ];
    }
}
