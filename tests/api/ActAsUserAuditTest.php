<?php

namespace Tests\Api;

use Tests\Support\Api\ApiTestCase;

/**
 * Phase 2 regression tests: X-Act-As-User-Id delegation must remain fully
 * functional, and every authorized use of it must be recorded via the
 * project's existing log_message() mechanism; unauthorized attempts must
 * keep being rejected and must never be logged as if they succeeded.
 *
 * @internal
 */
final class ActAsUserAuditTest extends ApiTestCase
{
    private function todayLogContents(): string
    {
        $path = WRITEPATH . 'logs/log-' . date('Y-m-d') . '.log';

        return is_file($path) ? (string) file_get_contents($path) : '';
    }

    public function testNormalRequestDoesNotGenerateActAsEvent(): void
    {
        $user = $this->createUser();

        $before = strlen($this->todayLogContents());

        $result = $this->withHeaders($this->authHeaders($user['id']))
            ->get('api/notifications');
        $result->assertStatus(200);

        $logTail = substr($this->todayLogContents(), $before);
        $this->assertStringNotContainsString('ACT_AS_USER', $logTail);
    }

    public function testLegitimateDelegatedRequestIsLoggedAndIdentifiable(): void
    {
        $admin   = $this->createUser(['role' => 'user_admin']);
        $managed = $this->createUser(['managed_by_admin_id' => $admin['id']]);

        $before = strlen($this->todayLogContents());

        $result = $this->withHeaders($this->authHeaders($admin['id'], $managed['id']))
            ->get('api/notifications');
        $result->assertStatus(200);

        $logTail = substr($this->todayLogContents(), $before);
        $this->assertStringContainsString('ACT_AS_USER', $logTail);
        $this->assertStringContainsString('actor_user_id=' . $admin['id'], $logTail);
        $this->assertStringContainsString('target_user_id=' . $managed['id'], $logTail);
        $this->assertStringContainsString('actor_role=user_admin', $logTail);

        // Never log sensitive material.
        $this->assertStringNotContainsString($this->tokenFor($admin['id']), $logTail);
    }

    public function testNormalUserCannotActAsAnotherUserAndNoEventIsLogged(): void
    {
        $normal = $this->createUser(['role' => 'user']);
        $other  = $this->createUser();

        $before = strlen($this->todayLogContents());

        $result = $this->withHeaders($this->authHeaders($normal['id'], $other['id']))
            ->get('api/notifications');
        $result->assertStatus(403);

        $logTail = substr($this->todayLogContents(), $before);
        $this->assertStringNotContainsString('ACT_AS_USER', $logTail);
    }

    public function testUserAdminCannotActAsAnUnassignedUser(): void
    {
        $admin       = $this->createUser(['role' => 'user_admin']);
        $unmanaged   = $this->createUser(); // managed_by_admin_id left null

        $before = strlen($this->todayLogContents());

        $result = $this->withHeaders($this->authHeaders($admin['id'], $unmanaged['id']))
            ->get('api/notifications');
        $result->assertStatus(403);

        $logTail = substr($this->todayLogContents(), $before);
        $this->assertStringNotContainsString('ACT_AS_USER', $logTail);
    }

    public function testSuperAdminCanActAsAnyPlainUserAndItIsLogged(): void
    {
        $superAdmin = $this->createUser(['role' => 'super_admin']);
        $anyUser    = $this->createUser();

        $before = strlen($this->todayLogContents());

        $result = $this->withHeaders($this->authHeaders($superAdmin['id'], $anyUser['id']))
            ->get('api/notifications');
        $result->assertStatus(200);

        $logTail = substr($this->todayLogContents(), $before);
        $this->assertStringContainsString('ACT_AS_USER', $logTail);
        $this->assertStringContainsString('actor_role=super_admin', $logTail);
    }
}
