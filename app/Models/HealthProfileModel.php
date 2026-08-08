<?php

namespace App\Models;

use CodeIgniter\Model;

class HealthProfileModel extends Model
{
    protected $table            = 'health_profiles';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'user_id',
        'age',
        'gender',
        'height',
        'weight',
        'bmi',
        'activity_level',
        'health_goals',
    ];

    protected bool $allowEmptyInserts = false;
    protected bool $updateOnlyChanged = true;

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
}
