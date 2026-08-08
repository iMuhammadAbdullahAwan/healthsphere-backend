<?php

namespace App\Models;

use CodeIgniter\Model;

class UserInsightModel extends Model
{
    protected $table            = 'user_insights';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'user_id',
        'type',
        'severity',
        'message',
        'suggestion',
        'is_read',
        'created_at',
    ];

    protected bool $allowEmptyInserts = false;
    protected bool $updateOnlyChanged = true;

    protected $useTimestamps = false; // Using custom created_at handling if needed or auto
}
