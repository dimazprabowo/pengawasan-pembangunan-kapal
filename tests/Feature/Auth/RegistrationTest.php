<?php

namespace Tests\Feature\Auth;

use App\Enums\UserApprovalStatus;
use App\Livewire\Pages\Auth\Register;
use App\Models\SystemConfiguration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create(['name' => 'user']);
    }

    private function openRegistration(bool $requiresApproval = false): void
    {
        SystemConfiguration::set('registration.deadline', now()->addDays(7)->toDateTimeString(), 'general', 'datetime');
        SystemConfiguration::set('registration.requires_approval', $requiresApproval);
        SystemConfiguration::set('registration.default_role', 'user');
    }

    public function test_registration_screen_redirects_to_login_when_closed(): void
    {
        $response = $this->get('/register');

        $response->assertRedirect(route('login'));
    }

    public function test_registration_screen_can_be_rendered_when_open(): void
    {
        $this->openRegistration();

        $response = $this->get('/register');

        $response
            ->assertOk()
            ->assertSeeLivewire(Register::class);
    }

    public function test_new_users_can_register_without_approval(): void
    {
        $this->openRegistration(requiresApproval: false);

        $component = Livewire::test(Register::class)
            ->set('name', 'Test User')
            ->set('email', 'test@example.com')
            ->set('password', 'password')
            ->set('password_confirmation', 'password');

        $component->call('register');

        $component->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticated();

        $user = User::where('email', 'test@example.com')->firstOrFail();
        $this->assertTrue($user->is_active);
        $this->assertSame(UserApprovalStatus::Approved, $user->approval_status);
        $this->assertTrue($user->hasRole('user'));
    }

    public function test_new_users_pending_when_approval_required(): void
    {
        $this->openRegistration(requiresApproval: true);

        $component = Livewire::test(Register::class)
            ->set('name', 'Test User')
            ->set('email', 'test@example.com')
            ->set('password', 'password')
            ->set('password_confirmation', 'password');

        $component->call('register');

        $component->assertRedirect(route('login'));

        $this->assertGuest();

        $user = User::where('email', 'test@example.com')->firstOrFail();
        $this->assertFalse($user->is_active);
        $this->assertSame(UserApprovalStatus::Pending, $user->approval_status);
        $this->assertEmpty($user->getRoleNames());
    }
}
