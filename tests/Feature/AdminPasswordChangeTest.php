<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Admin Faza 5: promena lozinke kroz postojeću Breeze rutu password.update.
 */
class AdminPasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $otherUser;

    protected function setUp(): void
    {
        parent::setUp();

        $restaurant = Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true]);

        $this->admin = $this->user('admin@example.test', 'admin', $restaurant->id);
        $this->otherUser = $this->user('drugi@example.test', 'editor');
    }

    public function test_password_page_is_shown_to_admin(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.account.password'))
            ->assertOk()
            ->assertSee('Trenutna lozinka')
            ->assertSee('Potvrda nove lozinke')
            ->assertSee(route('password.update'), false);
    }

    public function test_password_is_changed_with_correct_current_password(): void
    {
        $this->actingAs($this->admin)
            ->from(route('admin.account.password'))
            ->put(route('password.update'), [
                'current_password' => 'password',
                'password' => 'nova-lozinka-123',
                'password_confirmation' => 'nova-lozinka-123',
            ])
            ->assertRedirect(route('admin.account.password'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'password-updated');

        $this->assertTrue(Hash::check('nova-lozinka-123', $this->admin->fresh()->password));
        $this->assertNotSame('nova-lozinka-123', $this->admin->fresh()->password);   // čuva se hash
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        $this->actingAs($this->admin)
            ->from(route('admin.account.password'))
            ->put(route('password.update'), [
                'current_password' => 'pogresna',
                'password' => 'nova-lozinka-123',
                'password_confirmation' => 'nova-lozinka-123',
            ])
            ->assertSessionHasErrorsIn('updatePassword', ['current_password' => 'Trenutna lozinka nije ispravna.']);

        $this->assertTrue(Hash::check('password', $this->admin->fresh()->password));
    }

    public function test_invalid_new_password_is_rejected(): void
    {
        // Prekratka
        $this->actingAs($this->admin)
            ->put(route('password.update'), [
                'current_password' => 'password',
                'password' => 'kratka',
                'password_confirmation' => 'kratka',
            ])
            ->assertSessionHasErrorsIn('updatePassword', 'password');

        // Potvrda se ne poklapa
        $this->actingAs($this->admin)
            ->put(route('password.update'), [
                'current_password' => 'password',
                'password' => 'nova-lozinka-123',
                'password_confirmation' => 'druga-lozinka-123',
            ])
            ->assertSessionHasErrorsIn('updatePassword', ['password' => 'Potvrda nove lozinke se ne poklapa.']);

        $this->assertTrue(Hash::check('password', $this->admin->fresh()->password));
    }

    public function test_user_cannot_change_password_of_another_user(): void
    {
        $this->actingAs($this->admin)
            ->put(route('password.update'), [
                'user_id' => $this->otherUser->id,
                'id' => $this->otherUser->id,
                'email' => $this->otherUser->email,
                'current_password' => 'password',
                'password' => 'nova-lozinka-123',
                'password_confirmation' => 'nova-lozinka-123',
            ])
            ->assertSessionHasNoErrors();

        // Menja se samo lozinka prijavljenog korisnika
        $this->assertTrue(Hash::check('password', $this->otherUser->fresh()->password));
        $this->assertTrue(Hash::check('nova-lozinka-123', $this->admin->fresh()->password));
    }

    public function test_guest_cannot_change_password(): void
    {
        $this->put(route('password.update'), [
            'current_password' => 'password',
            'password' => 'nova-lozinka-123',
            'password_confirmation' => 'nova-lozinka-123',
        ])->assertRedirect(route('login'));

        $this->get(route('admin.account.password'))->assertRedirect(route('login'));
    }

    private function user(string $email, string $role, ?int $restaurantId = null): User
    {
        return User::forceCreate([
            'name' => ucfirst($role), 'email' => $email, 'password' => Hash::make('password'),
            'role' => $role, 'restaurant_id' => $restaurantId,
        ]);
    }
}
