<?php

namespace App\Models;

use CodeIgniter\Model;

class DeviceTokenModel extends Model
{
    protected $table            = 'device_tokens';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'user_id',
        'token',
        'device_type',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    public function registerToken(int $userId, string $token, string $deviceType = 'android'): bool
    {
        $this->where('token', $token)->delete();

        return (bool) $this->insert([
            'user_id' => $userId,
            'token' => $token,
            'device_type' => $deviceType,
        ]);
    }

    public function removeToken(string $token): bool
    {
        return (bool) $this->where('token', $token)->delete();
    }

    public function getTokensForUser(int $userId): array
    {
        return $this->where('user_id', $userId)->findAll();
    }

    public function getTokensForUsers(array $userIds): array
    {
        if (empty($userIds)) {
            return [];
        }

        return $this->whereIn('user_id', $userIds)->findAll();
    }
}
