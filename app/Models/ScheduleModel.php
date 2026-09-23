<?php

namespace App\Models;

use CodeIgniter\Model;

class ScheduleModel extends Model
{
    protected $table            = 'schedules';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'user_id',
        'schedule_type',
        'title',
        'description',
        'start_date',
        'start_time',
        'repeat_type',
        'repeat_days',
        'end_condition',
        'end_date',
        'max_occurrences',
        'reminder_enabled',
        'reminder_mode',
        // voice_command_text intentionally removed (Phase 10): nothing
        // downstream ever reads it, so it's no longer part of the write
        // contract. Column is left in place (existing rows still show it
        // on read) — dropping it is a separate, documented follow-up.
        'status',
        'medicine_details',
        'food_details',
        'water_details',
        'running_details',
        'sleep_details',
        'custom_details',
        'image',
    ];

    // Dates
    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    // Validation
    protected $validationRules = [
        'user_id'        => 'required|integer',
        'schedule_type'  => 'required|in_list[medicine,food,water,running,sleep,custom]',
        'title'          => 'required|string|max_length[255]',
        'description'    => 'permit_empty|string',
        'start_date'     => 'required|valid_date[Y-m-d]',
        'start_time'     => 'required|regex_match[/^([0-1][0-9]|2[0-3]):[0-5][0-9]$/]',
        'repeat_type'    => 'required|in_list[once,daily,weekly,custom_days]',
        'end_condition'  => 'required|in_list[never,on_date,after_occurrences]',
        'reminder_enabled' => 'permit_empty|in_list[0,1]',
        // Phase 10: 'voice'/'both' are no longer accepted; the controller
        // normalizes to 'notification' before this ever runs, and the rule
        // is tightened here too as defense-in-depth/documentation of intent.
        'reminder_mode'  => 'permit_empty|in_list[notification]',
        'status'         => 'permit_empty|in_list[active,paused,completed,canceled]',
        'image'          => 'permit_empty|string|max_length[255]',
    ];

    protected $validationMessages = [
        'user_id' => [
            'required' => 'User ID is required',
            'integer'  => 'User ID must be an integer',
        ],
        'schedule_type' => [
            'required' => 'Schedule type is required',
            'in_list'  => 'Invalid schedule type',
        ],
        'title' => [
            'required'   => 'Title is required',
            'max_length' => 'Title cannot exceed 255 characters',
        ],
        'start_date' => [
            'required'   => 'Start date is required',
            'valid_date' => 'Start date must be in YYYY-MM-DD format',
        ],
        'start_time' => [
            'required'     => 'Start time is required',
            'regex_match'  => 'Start time must be in HH:mm format',
        ],
    ];

    protected $skipValidation       = false;
    protected $cleanValidationRules = true;

    // Callbacks
    protected $allowCallbacks = true;
    protected $beforeInsert   = ['jsonEncodeFields'];
    protected $beforeUpdate   = ['jsonEncodeFields'];
    protected $afterFind      = ['jsonDecodeFields'];

    /**
     * JSON encode specific fields before insert/update
     */
    protected function jsonEncodeFields(array $data)
    {
        $jsonFields = [
            'repeat_days',
            'medicine_details',
            'food_details',
            'water_details',
            'running_details',
            'sleep_details',
            'custom_details',
        ];

        foreach ($jsonFields as $field) {
            if (isset($data['data'][$field]) && is_array($data['data'][$field])) {
                $data['data'][$field] = json_encode($data['data'][$field]);
            }
        }

        return $data;
    }

    /**
     * JSON decode specific fields after retrieval
     */
    protected function jsonDecodeFields(array $data)
    {
        $jsonFields = [
            'repeat_days',
            'medicine_details',
            'food_details',
            'water_details',
            'running_details',
            'sleep_details',
            'custom_details',
        ];

        if (isset($data['data'])) {
            // Single record
            foreach ($jsonFields as $field) {
                if (isset($data['data'][$field]) && is_string($data['data'][$field]) && $data['data'][$field] !== '') {
                    $decoded = json_decode($data['data'][$field], true);
                    if (is_string($decoded)) {
                        $decoded = json_decode($decoded, true);
                    }
                    $data['data'][$field] = $decoded ?? [];
                } elseif (isset($data['data'][$field]) && empty($data['data'][$field])) {
                    $data['data'][$field] = [];
                }
            }
        } elseif (isset($data['id'])) {
            // When using find() directly
            foreach ($jsonFields as $field) {
                if (isset($data[$field]) && is_string($data[$field]) && $data[$field] !== '') {
                    $decoded = json_decode($data[$field], true);
                    if (is_string($decoded)) {
                        $decoded = json_decode($decoded, true);
                    }
                    $data[$field] = $decoded ?? [];
                } elseif (isset($data[$field]) && empty($data[$field])) {
                    $data[$field] = [];
                }
            }
        }

        return $data;
    }

    /**
     * Decode JSON fields for a single row array (from query builder)
     */
    protected function decodeJsonFieldsRow(array $row): array
    {
        $jsonFields = [
            'repeat_days',
            'medicine_details',
            'food_details',
            'water_details',
            'running_details',
            'sleep_details',
            'custom_details',
        ];

        foreach ($jsonFields as $field) {
            if (isset($row[$field]) && is_string($row[$field]) && $row[$field] !== '') {
                $decoded = json_decode($row[$field], true);
                // Handle double encoding
                if (is_string($decoded)) {
                    $decoded = json_decode($decoded, true);
                }
                if (json_last_error() === JSON_ERROR_NONE) {
                    $row[$field] = $decoded;
                } else {
                    $row[$field] = [];
                }
            } elseif (isset($row[$field]) && empty($row[$field])) {
                $row[$field] = [];
            }
        }

        return $row;
    }

    /**
     * Decode JSON fields for an array of rows
     */
    protected function decodeJsonFieldsArray(array $rows): array
    {
        foreach ($rows as $i => $row) {
            $rows[$i] = $this->decodeJsonFieldsRow($row);
        }

        return $rows;
    }

    /**
     * Get all schedules for a specific user with optional filters and pagination
     */
    public function getUserSchedules(int $userId, array $filters = [], int $page = 1, int $perPage = 20)
    {
        $builder = $this->builder();
        $builder->where('user_id', $userId);

        // Filter by schedule type
        if (!empty($filters['schedule_type'])) {
            $builder->where('schedule_type', $filters['schedule_type']);
        }

        // Filter by status
        if (!empty($filters['status'])) {
            $builder->where('status', $filters['status']);
        } else {
            // Default: exclude completed schedules
            $builder->whereIn('status', ['active', 'paused']);
        }

        // Filter by date range
        if (!empty($filters['start_date'])) {
            $builder->where('start_date >=', $filters['start_date']);
        }
        if (!empty($filters['end_date'])) {
            $builder->where('start_date <=', $filters['end_date']);
        }

        // Search by title
        if (!empty($filters['q'])) {
            $builder->like('title', $filters['q']);
        }

        // Count total
        $countBuilder = clone $builder;
        $total = (int) $countBuilder->countAllResults();

        // Apply ordering and pagination
        $offset = max(0, ($page - 1) * $perPage);
        $items = $builder->orderBy('start_date', 'ASC')
            ->orderBy('start_time', 'ASC')
            ->limit($perPage, $offset)
            ->get()
            ->getResultArray();

        $items = $this->decodeJsonFieldsArray($items);

        $totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 1;

        return [
            'data' => $items,
            'meta' => [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => $totalPages,
            ],
        ];
    }

    /**
     * Get a specific schedule for a user
     */
    public function getUserSchedule(int $scheduleId, int $userId)
    {
        return $this->where([
            'id'      => $scheduleId,
            'user_id' => $userId,
        ])->first();
    }

    /**
     * Get today's schedules for a user
     */
    public function getTodaySchedules(int $userId, int $page = 1, int $perPage = 20)
    {
        $today = date('Y-m-d');
        $builder = $this->builder()
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->groupStart()
            ->where('start_date <=', $today)
            ->groupStart()
            ->where('end_condition', 'never')
            ->orWhere('end_date >=', $today)
            ->orWhere('end_date IS NULL')
            ->groupEnd()
            ->groupEnd();

        $countBuilder = clone $builder;
        $total = (int) $countBuilder->countAllResults();

        $offset = max(0, ($page - 1) * $perPage);
        $items = $builder->orderBy('start_time', 'ASC')
            ->limit($perPage, $offset)
            ->get()
            ->getResultArray();

        $items = $this->decodeJsonFieldsArray($items);

        $totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 1;

        return [
            'data' => $items,
            'meta' => [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => $totalPages,
            ],
        ];
    }

    /**
     * Get upcoming schedules (next 7 days)
     */
    public function getUpcomingSchedules(int $userId, int $days = 7, int $page = 1, int $perPage = 20)
    {
        $today = date('Y-m-d');
        $futureDate = date('Y-m-d', strtotime("+{$days} days"));
        $builder = $this->builder()
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->where('start_date >=', $today)
            ->where('start_date <=', $futureDate);

        $countBuilder = clone $builder;
        $total = (int) $countBuilder->countAllResults();

        $offset = max(0, ($page - 1) * $perPage);
        $items = $builder->orderBy('start_date', 'ASC')
            ->orderBy('start_time', 'ASC')
            ->limit($perPage, $offset)
            ->get()
            ->getResultArray();

        $items = $this->decodeJsonFieldsArray($items);

        $totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 1;

        return [
            'data' => $items,
            'meta' => [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => $totalPages,
            ],
        ];
    }

    /**
     * Update schedule status
     */
    public function updateStatus(int $scheduleId, int $userId, string $status)
    {
        if (!in_array($status, ['active', 'paused', 'completed', 'canceled'])) {
            return false;
        }

        $updated = $this->where([
            'id'      => $scheduleId,
            'user_id' => $userId,
        ])->set('status', $status)->update();

        // If this is a terminal status, archive schedule logs into schedule_history
        if ($updated && in_array($status, ['completed', 'canceled'], true)) {
            try {
                $historyModel = new \App\Models\ScheduleHistoryModel();
                $logModel = new \App\Models\ScheduleLogModel();

                $schedule = $this->find($scheduleId);

                // Move all existing logs for this schedule into history
                $logs = $logModel->where('schedule_id', $scheduleId)->findAll();
                if (!empty($logs)) {
                    foreach ($logs as $l) {
                        $historyModel->insert([
                            'original_log_id' => $l['id'],
                            'schedule_id' => $l['schedule_id'],
                            'user_id' => $l['user_id'],
                            'scheduled_for' => $l['scheduled_for'],
                            'status' => $status,
                            'notes' => $l['notes'] ?? null,
                            'notified_at' => $l['notified_at'] ?? null,
                            'completed_at' => $l['completed_at'] ?? null,
                            'schedule_snapshot' => $schedule ? json_encode($schedule) : null,
                            'archived_at' => date('Y-m-d H:i:s'),
                        ]);
                        $logModel->delete($l['id']);
                    }
                } else {
                    // No generated logs: create a single history entry representing the schedule
                    $historyModel->insert([
                        'original_log_id' => null,
                        'schedule_id' => $scheduleId,
                        'user_id' => $userId,
                        'scheduled_for' => $schedule['start_date'] . ' ' . ($schedule['start_time'] ?? '00:00') . ':00',
                        'status' => $status,
                        'notes' => null,
                        'notified_at' => null,
                        'completed_at' => ($status === 'completed') ? date('Y-m-d H:i:s') : null,
                        'schedule_snapshot' => $schedule ? json_encode($schedule) : null,
                        'archived_at' => date('Y-m-d H:i:s'),
                    ]);
                }
            } catch (\Throwable $e) {
                // log and continue; schedule status was updated even if archiving failed
                log_message('error', 'Failed to archive schedule on status change: ' . $e->getMessage());
            }
        }

        return $updated;
    }

    /**
     * Delete user schedule
     */
    /**
     * Deletes a schedule if it belongs to the given user, returning whether
     * a row was actually found and removed. Checks existence explicitly
     * first (matching the pattern already used by ExerciseController and
     * StepsController's own delete() methods) rather than trusting a bare
     * delete()'s return value: CI4's Model::delete() reports whether the
     * DELETE query executed successfully, not whether any row matched the
     * WHERE clause, so a delete attempt against another user's or a
     * nonexistent schedule ID previously still reported "success" (HTTP 200)
     * even though nothing was actually removed.
     */
    public function deleteUserSchedule(int $scheduleId, int $userId): bool
    {
        $exists = $this->where([
            'id'      => $scheduleId,
            'user_id' => $userId,
        ])->countAllResults() > 0;

        if (!$exists) {
            return false;
        }

        return (bool) $this->where([
            'id'      => $scheduleId,
            'user_id' => $userId,
        ])->delete();
    }

    /**
     * Count active schedules by type for a user
     */
    public function countByType(int $userId)
    {
        return $this->select('schedule_type, COUNT(*) as count')
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->groupBy('schedule_type')
            ->findAll();
    }
}
