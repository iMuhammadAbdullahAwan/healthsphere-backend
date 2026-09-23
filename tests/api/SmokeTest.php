<?php

namespace Tests\Api;

use Tests\Support\Api\ApiTestCase;

/**
 * @internal
 */
final class SmokeTest extends ApiTestCase
{
    public function testMigrationsRunAndAuthenticatedRequestSucceeds(): void
    {
        $user = $this->createUser();

        $result = $this->withHeaders($this->authHeaders($user['id']))
            ->get('api/notifications');

        $result->assertStatus(200);
        $result->assertJSONFragment(['status' => 200]);
    }

    public function testUnauthenticatedRequestIsRejected(): void
    {
        $result = $this->get('api/notifications');

        $result->assertStatus(401);
    }
}
