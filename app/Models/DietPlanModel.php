<?php

namespace App\Models;

use CodeIgniter\Model;

class DietPlanModel extends Model
{
    protected $table            = 'diet_plans';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'user_id',
        'plan_name',
        'start_date',
        'end_date',
        'calorie_target',
        'status',
        'generated_by',
        'meals_breakdown',
    ];

    protected bool $allowEmptyInserts = false;
    protected bool $updateOnlyChanged = true;

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
}
