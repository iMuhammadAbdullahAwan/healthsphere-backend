<?php

namespace App\Models;

use CodeIgniter\Model;

class ScheduledTaskLogModel extends Model
{
    protected $table            = 'scheduled_task_logs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'task_name',
        'command',
        'status',
        'output',
        'executed_at',
    ];

    protected bool $allowEmptyInserts = false;
    protected bool $updateOnlyChanged = true;

    protected $useTimestamps = false;
}
