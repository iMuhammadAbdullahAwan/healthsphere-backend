<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * StepSessionModel
 * 
 * Manages recorded step sessions from the pedometer
 * 
 * @package HealthSphere
 */
class StepSessionModel extends Model
{
    protected $table            = 'step_sessions';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'user_id',
        'steps',
        'distance_km',
        'duration_seconds',
        'calories',
        'started_at',
        'tracking_date',
        'source',
    ];

    // Dates
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    // Validation
    protected $validationRules = [
        'user_id'          => 'required|integer',
        'steps'            => 'required|integer',
        'distance_km'      => 'required|numeric',
        'duration_seconds' => 'required|integer',
        'calories'         => 'permit_empty|numeric',
        'started_at'       => 'required',
        'source'           => 'permit_empty|in_list[manual,auto,live]',
    ];

    /**
     * Get user sessions paginated
     */
    public function getUserSessions(int $userId, int $limit = 20, int $offset = 0)
    {
        return $this->where('user_id', $userId)
                    ->orderBy('started_at', 'DESC')
                    ->findAll($limit, $offset);
    }

    /**
     * Saved/historical total for one local calendar day: the sum of every
     * discrete completed session recorded for that date (manual entries via
     * create(), and live-tracking sessions once finalized). Each
     * contributing row is additive and written exactly once, so this SUM
     * cannot double-count the same activity.
     */
    public function totalsForDate(int $userId, string $trackingDate): array
    {
        $row = $this->selectSum('steps')
            ->selectSum('distance_km')
            ->selectSum('duration_seconds')
            ->selectSum('calories')
            ->selectCount('id', 'session_count')
            ->where('user_id', $userId)
            ->where('tracking_date', $trackingDate)
            ->get()
            ->getRowArray();

        return [
            'steps'            => (int) ($row['steps'] ?? 0),
            'distance_km'      => round((float) ($row['distance_km'] ?? 0), 3),
            'duration_seconds' => (int) ($row['duration_seconds'] ?? 0),
            'calories'         => round((float) ($row['calories'] ?? 0), 2),
            'session_count'    => (int) ($row['session_count'] ?? 0),
        ];
    }
}
