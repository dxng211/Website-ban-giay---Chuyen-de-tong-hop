<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(Role $role = Role::Customer, bool $isLocked = false): User
    {
        return User::query()->create([
            'full_name' => $role === Role::Admin ? 'Admin Test' : 'Customer Test',
            'email' => uniqid('user_', true) . '@example.com',
            'password' => Hash::make('password123'),
            'role' => $role,
            'is_locked' => $isLocked,
        ]);
    }

    public function test_dashboard_guest_redirectsToAdminLogin(): void
    {
        // Arrange

        // Act
        $response = $this->get('/admin/dashboard');

        // Assert
        $response->assertRedirect(route('admin.login'));
    }

    public function test_dashboard_customer_returnsForbidden(): void
    {
        // Arrange
        $customer = $this->createUser(Role::Customer);

        // Act
        $response = $this->actingAs($customer)->get('/admin/dashboard');

        // Assert
        $response->assertForbidden();
    }

    public function test_lockedAccount_webRequest_logsOutAndRedirectsToAccount(): void
    {
        // Arrange
        $lockedUser = $this->createUser(Role::Customer, true);

        // Act
        $response = $this->actingAs($lockedUser)->get('/checkout');

        // Assert
        $response->assertRedirect(route('account'));
        $this->assertGuest();
    }

    public function test_lockedAccount_jsonRequest_logsOutAndReturnsForbidden(): void
    {
        // Arrange
        $lockedUser = $this->createUser(Role::Customer, true);

        // Act
        $response = $this->actingAs($lockedUser)->getJson('/chatbot/history');

        // Assert
        $response->assertForbidden()
            ->assertJson(['message' => 'Tài khoản đã bị khóa.']);
        $this->assertGuest();
    }

    public function test_dashboard_admin_returnsOk(): void
    {
        // Arrange
        $admin = $this->createUser(Role::Admin);

        // Act
        $response = $this->actingAs($admin)->get('/admin/dashboard');

        // Assert
        $response->assertOk();
    }

    public function test_lockAccount_admin_locksTargetUser(): void
    {
        // Arrange
        $admin = $this->createUser(Role::Admin);
        $customer = $this->createUser(Role::Customer, false);

        // Act
        $response = $this->actingAs($admin)->patch("/admin/users/{$customer->id}/lock");

        // Assert
        $response->assertRedirect();
        $this->assertTrue($customer->fresh()->is_locked);
    }
}
