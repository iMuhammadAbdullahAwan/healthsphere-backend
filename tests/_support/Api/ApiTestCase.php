<?php

namespace Tests\Support\Api;

use App\Models\NotificationModel;
use App\Models\NotificationUserModel;
use App\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Firebase\JWT\JWT;

/**
 * Shared base for API/feature tests.
 *
 * Runs every migration (App namespace) against the isolated
 * in-memory SQLite `tests` database group (see app/Config/Database.php),
 * never against the configured `default` (remote/live) connection.
 */
abstract class ApiTestCase extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $refresh = true;

    // Migrate the schema up once for the whole run instead of down+up between
    // every test. Two pre-existing migrations (2025-12-17-000002/000003, the
    // notifications table refactor) have a down() chain that cannot cleanly
    // roll back to zero, so regressing between every test method errors out.
    // Running "up" once against a disposable local database and relying on
    // unique per-test data (see createUser()) gives the same isolation
    // without touching that unrelated migration history.
    protected $migrateOnce = true;

    // null = run migrations from every namespace (App + Tests\Support)
    protected $namespace = null;

    protected function createUser(array $overrides = []): array
    {
        static $seq = 0;
        $seq++;

        $data = array_merge([
            'email'         => "user{$seq}_" . uniqid() . '@example.test',
            'password'      => 'Password1!',
            'full_name'     => 'Test User ' . $seq,
            'role'          => 'user',
            'phone'         => '+10000000000',
            'date_of_birth' => '1990-01-01',
            'gender'        => 'other',
        ], $overrides);

        $model = new UserModel();
        $id    = $model->insert($data, true);

        if (!$id) {
            $this->fail('Failed to create test user: ' . json_encode($model->errors()));
        }

        $user     = $model->find($id);
        $user['id'] = (int) $id;

        return $user;
    }

    protected function tokenFor(int $userId): string
    {
        $payload = [
            'iat' => time(),
            'exp' => time() + 3600,
            'uid' => $userId,
        ];

        return JWT::encode($payload, getenv('JWT_SECRET'), 'HS256');
    }

    /**
     * Auth headers for a given user, optionally delegating via X-Act-As-User-Id.
     */
    protected function authHeaders(int $userId, ?int $actAsUserId = null): array
    {
        $headers = [
            'Authorization' => 'Bearer ' . $this->tokenFor($userId),
        ];

        if ($actAsUserId !== null) {
            $headers['X-Act-As-User-Id'] = (string) $actAsUserId;
        }

        return $headers;
    }

    /**
     * JSON-body, authenticated request helpers (this API reads getJSON()
     * everywhere, so writes must be sent with the json body format).
     */
    protected function apiPost(string $path, array $body, int $userId, ?int $actAsUserId = null)
    {
        return $this->withHeaders($this->authHeaders($userId, $actAsUserId))
            ->withBodyFormat('json')
            ->post($path, $body);
    }

    protected function apiPut(string $path, array $body, int $userId, ?int $actAsUserId = null)
    {
        return $this->withHeaders($this->authHeaders($userId, $actAsUserId))
            ->withBodyFormat('json')
            ->put($path, $body);
    }

    protected function apiPatch(string $path, array $body, int $userId, ?int $actAsUserId = null)
    {
        return $this->withHeaders($this->authHeaders($userId, $actAsUserId))
            ->withBodyFormat('json')
            ->patch($path, $body);
    }

    protected function apiGet(string $path, int $userId, ?int $actAsUserId = null)
    {
        return $this->withHeaders($this->authHeaders($userId, $actAsUserId))
            ->get($path);
    }

    protected function apiDelete(string $path, int $userId, ?int $actAsUserId = null)
    {
        return $this->withHeaders($this->authHeaders($userId, $actAsUserId))
            ->delete($path);
    }

    /**
     * Creates a notification (bypassing NotificationService, which would
     * otherwise attempt a real push-notification call) and delivers it to
     * one recipient via the notification_users ownership pivot.
     */
    protected function createNotificationFor(int $recipientUserId, int $creatorUserId, array $overrides = []): array
    {
        $notificationModel = new NotificationModel();
        $notificationId    = $notificationModel->insert(array_merge([
            'created_by' => $creatorUserId,
            'message'    => 'Test notification',
            'type'       => 'test',
        ], $overrides), true);

        (new NotificationUserModel())->insert([
            'notification_id' => $notificationId,
            'user_id'         => $recipientUserId,
        ]);

        return $notificationModel->find($notificationId);
    }
}
