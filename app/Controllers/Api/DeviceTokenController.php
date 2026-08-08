<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\DeviceTokenModel;
use CodeIgniter\HTTP\ResponseInterface;

class DeviceTokenController extends BaseController
{
    protected $deviceTokenModel;

    public function __construct()
    {
        $this->deviceTokenModel = new DeviceTokenModel();
    }

    public function registerToken(): ResponseInterface
    {
        try {
            $body = $this->request->getJSON(true) ?? [];
            $token = $body['token'] ?? null;
            $deviceType = $body['device_type'] ?? 'android';

            if (!$token) {
                return sendApiResponse(null, 'Token is required', 400);
            }

            $this->deviceTokenModel->registerToken(
                (int) $this->current_user_id,
                $token,
                $deviceType
            );

            return sendApiResponse(null, 'Token registered successfully', 200);
        } catch (\Throwable $e) {
            log_message('error', 'Register token error: ' . $e->getMessage());
            return sendApiResponse(null, 'Failed to register token', 500);
        }
    }

    public function removeToken(): ResponseInterface
    {
        try {
            $body = $this->request->getJSON(true) ?? [];
            $token = $body['token'] ?? null;

            if (!$token) {
                return sendApiResponse(null, 'Token is required', 400);
            }

            $this->deviceTokenModel->removeToken($token);

            return sendApiResponse(null, 'Token removed successfully', 200);
        } catch (\Throwable $e) {
            log_message('error', 'Remove token error: ' . $e->getMessage());
            return sendApiResponse(null, 'Failed to remove token', 500);
        }
    }
}
