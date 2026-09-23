<?php

namespace Tests\Api;

use Tests\Support\Api\ApiTestCase;

/**
 * Phase 3 regression tests: phone stays optional at registration, but is
 * now required when editing an existing profile (self or admin-managed).
 *
 * @internal
 */
final class ProfilePhoneValidationTest extends ApiTestCase
{
    public function testRegistrationWithoutPhoneSucceeds(): void
    {
        $result = $this->withBodyFormat('json')->post('api/auth/register', [
            'email'     => 'nophone_' . uniqid() . '@example.test',
            'password'  => 'Password1!',
            'full_name' => 'No Phone User',
        ]);

        $result->assertStatus(201);
    }

    public function testProfileUpdateWithoutPhoneFails(): void
    {
        $user = $this->createUser();

        $result = $this->apiPut('api/users/profile', ['full_name' => 'New Name'], $user['id']);

        $result->assertStatus(422);
    }

    public function testProfileUpdateWithValidPhoneSucceeds(): void
    {
        $user = $this->createUser();

        $result = $this->apiPut('api/users/profile', ['full_name' => 'New Name', 'phone' => '+15551234567'], $user['id']);

        $result->assertStatus(200);
    }

    public function testProfileUpdateWithInvalidPhoneFormatFails(): void
    {
        $user = $this->createUser();

        $result = $this->apiPut('api/users/profile', ['phone' => 'not-a-phone!!'], $user['id']);

        $result->assertStatus(422);
    }

    public function testAdminManagedProfileUpdateWithoutPhoneFails(): void
    {
        $admin   = $this->createUser(['role' => 'user_admin']);
        $managed = $this->createUser(['managed_by_admin_id' => $admin['id']]);

        $result = $this->apiPut('api/admin/users/' . $managed['id'] . '/profile', ['full_name' => 'Updated'], $admin['id']);

        $result->assertStatus(422);
    }

    public function testAdminManagedProfileUpdateWithPhoneSucceeds(): void
    {
        $admin   = $this->createUser(['role' => 'user_admin']);
        $managed = $this->createUser(['managed_by_admin_id' => $admin['id']]);

        $result = $this->apiPut('api/admin/users/' . $managed['id'] . '/profile', ['full_name' => 'Updated', 'phone' => '+15559876543'], $admin['id']);

        $result->assertStatus(200);
    }

    public function testExistingNullPhoneUserIsNotBlockedFromUnrelatedOperations(): void
    {
        $user = $this->createUser(['phone' => null]);

        $this->apiGet('api/users/profile', $user['id'])->assertStatus(200);
        $this->apiGet('api/notifications', $user['id'])->assertStatus(200);
    }
}
