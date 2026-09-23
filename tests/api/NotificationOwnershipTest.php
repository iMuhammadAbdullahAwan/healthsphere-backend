<?php

namespace Tests\Api;

use Tests\Support\Api\ApiTestCase;

/**
 * Phase 1 regression tests: GET /api/notifications/{id} must only ever
 * return a notification belonging to the authenticated (or legitimately
 * delegated) user.
 *
 * @internal
 */
final class NotificationOwnershipTest extends ApiTestCase
{
    public function testUserCanRetrieveOwnNotification(): void
    {
        $owner  = $this->createUser();
        $sender = $this->createUser();
        $note   = $this->createNotificationFor($owner['id'], $sender['id'], ['message' => 'Hello owner']);

        $result = $this->withHeaders($this->authHeaders($owner['id']))
            ->get('api/notifications/' . $note['id']);

        $result->assertStatus(200);
        $body = json_decode($result->response()->getBody(), true);
        $this->assertSame('Hello owner', $body['data']['message']);
    }

    public function testOtherUserCannotRetrieveSomeoneElsesNotification(): void
    {
        $owner    = $this->createUser();
        $attacker = $this->createUser();
        $sender   = $this->createUser();
        $note     = $this->createNotificationFor($owner['id'], $sender['id']);

        $result = $this->withHeaders($this->authHeaders($attacker['id']))
            ->get('api/notifications/' . $note['id']);

        $result->assertStatus(404);
        $body = json_decode($result->response()->getBody(), true);
        $this->assertNull($body['data']);
        // Must not leak the creator's PII (name/email) for a notification
        // that does not belong to this requester.
        $raw = $result->response()->getBody();
        $this->assertStringNotContainsString('Hello owner', $raw);
    }

    public function testNonexistentNotificationReturnsSameNotFoundPattern(): void
    {
        $user = $this->createUser();

        $missing = $this->withHeaders($this->authHeaders($user['id']))
            ->get('api/notifications/999999');
        $missing->assertStatus(404);

        $foreign = $this->withHeaders($this->authHeaders($user['id']))
            ->get('api/notifications/999998');
        $foreign->assertStatus(404);

        // Same status/message shape for "doesn't exist" and "not yours" —
        // existence of another user's notification is never disclosed.
        $missingBody = json_decode($missing->response()->getBody(), true);
        $foreignBody = json_decode($foreign->response()->getBody(), true);
        $this->assertSame($missingBody['message'], $foreignBody['message']);
    }

    public function testAuthorizedActAsUserCanRetrieveTheManagedUsersNotification(): void
    {
        $admin    = $this->createUser(['role' => 'user_admin']);
        $managed  = $this->createUser(['managed_by_admin_id' => $admin['id']]);
        $sender   = $this->createUser();
        $note     = $this->createNotificationFor($managed['id'], $sender['id'], ['message' => 'For managed user']);

        $result = $this->withHeaders($this->authHeaders($admin['id'], $managed['id']))
            ->get('api/notifications/' . $note['id']);

        $result->assertStatus(200);
        $body = json_decode($result->response()->getBody(), true);
        $this->assertSame('For managed user', $body['data']['message']);
    }
}
