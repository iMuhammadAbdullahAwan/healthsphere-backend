<?php

namespace App\Libraries;

use App\Models\DeviceTokenModel;
use Firebase\JWT\JWT;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

class PushNotificationService
{
    protected $deviceTokenModel;
    protected $httpClient;
    protected $serviceAccount;
    protected $projectId;
    protected $accessToken;

    public function __construct()
    {
        $this->deviceTokenModel = new \App\Models\DeviceTokenModel();
        $this->httpClient = new Client([
            'timeout' => 15,
        ]);

        $serviceAccountPath = env('FIREBASE_CREDENTIALS') ?: ROOTPATH . 'firebase-service-account.json';

        if (file_exists($serviceAccountPath)) {
            $serviceAccount = json_decode((string) file_get_contents($serviceAccountPath), true);

            if (is_array($serviceAccount) && !empty($serviceAccount['client_email']) && !empty($serviceAccount['private_key']) && !empty($serviceAccount['project_id'])) {
                $this->serviceAccount = $serviceAccount;
                $this->projectId = $serviceAccount['project_id'];
            } else {
                log_message('error', 'PushNotificationService: invalid firebase-service-account.json contents');
            }
        } else {
            log_message('error', 'PushNotificationService: firebase service account NOT FOUND at: ' . $serviceAccountPath);
        }
    }

    public function sendToUsers(array $userIds, string $title, string $body, array $data = []): void
    {
        if (!$this->serviceAccount || !$this->projectId) {
            log_message('error', 'PushNotificationService: Firebase not initialized. Skipping push.');
            return;
        }

        $tokenRows = $this->deviceTokenModel->getTokensForUsers($userIds);

        if (empty($tokenRows)) {
            log_message('info', 'PushNotificationService: No device tokens found for users: ' . implode(',', $userIds));
            return;
        }

        $tokens = array_column($tokenRows, 'token');
        $stringData = array_map('strval', $data);

        $successCount = 0;
        $failedTokens = [];

        foreach ($tokens as $token) {
            try {
                $this->sendToToken($token, $title, $body, $stringData);
                $successCount++;
            } catch (\Throwable $e) {
                $failedTokens[] = $token;
                log_message('error', 'PushNotificationService: Send failed for token: ' . substr($token, 0, 20) . '... ' . $e->getMessage());
            }
        }

        log_message('info', sprintf(
            'PushNotificationService: Sent to %d devices. Success: %d, Failed: %d',
            count($tokens),
            $successCount,
            count($failedTokens)
        ));

        foreach ($failedTokens as $failedToken) {
            log_message('warning', 'PushNotificationService: Removing invalid token: ' . substr($failedToken, 0, 20) . '...');
            $this->deviceTokenModel->removeToken($failedToken);
        }
    }

    protected function sendToToken(string $token, string $title, string $body, array $data): void
    {
        $accessToken = $this->getAccessToken();

        $payload = [
            'message' => [
                'token' => $token,
                'notification' => [
                    'title' => $title,
                    'body' => $body,
                ],
                'data' => $data,
            ],
        ];

        try {
            $response = $this->httpClient->post(
                sprintf('https://fcm.googleapis.com/v1/projects/%s/messages:send', $this->projectId),
                [
                    'headers' => [
                        'Authorization' => 'Bearer ' . $accessToken,
                        'Content-Type' => 'application/json; charset=utf-8',
                    ],
                    'json' => $payload,
                ]
            );

            $statusCode = $response->getStatusCode();

            if ($statusCode < 200 || $statusCode >= 300) {
                throw new \RuntimeException('Unexpected FCM response status: ' . $statusCode);
            }
        } catch (GuzzleException $e) {
            throw new \RuntimeException('FCM request failed: ' . $e->getMessage(), 0, $e);
        }
    }

    protected function getAccessToken(): string
    {
        if ($this->accessToken) {
            return $this->accessToken;
        }

        $now = time();
        $assertion = JWT::encode([
            'iss' => $this->serviceAccount['client_email'],
            'sub' => $this->serviceAccount['client_email'],
            'aud' => 'https://oauth2.googleapis.com/token',
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'iat' => $now,
            'exp' => $now + 3600,
        ], $this->serviceAccount['private_key'], 'RS256');

        $response = $this->httpClient->post('https://oauth2.googleapis.com/token', [
            'form_params' => [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $assertion,
            ],
            'headers' => [
                'Content-Type' => 'application/x-www-form-urlencoded',
            ],
        ]);

        $payload = json_decode((string) $response->getBody(), true);

        if (empty($payload['access_token'])) {
            throw new \RuntimeException('Failed to obtain Firebase access token');
        }

        $this->accessToken = $payload['access_token'];

        return $this->accessToken;
    }
}
