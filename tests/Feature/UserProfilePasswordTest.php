<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Faza 6: Moj profil i promena lozinke za registrovane kupce (postojeća Breeze ruta password.update).
 */
class UserProfilePasswordTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    private User $customer;

    private User $otherCustomer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->restaurant = Restaurant::create(['name' => 'Miljakovac', 'slug' => 'miljakovac', 'is_active' => true]);

        $this->customer = $this->user('kupac@example.test', 'Pera Kupac');
        $this->otherCustomer = $this->user('drugi@example.test', 'Mika Drugi');
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->withSession(['restaurant_id' => $this->restaurant->id])
            ->get(route('user.profile'))
            ->assertRedirect(route('login'));

        $this->put(route('password.update'), [
            'current_password' => 'password',
            'password' => 'nova-lozinka-123',
            'password_confirmation' => 'nova-lozinka-123',
        ])->assertRedirect(route('login'));
    }

    public function test_customer_sees_profile_and_password_form(): void
    {
        $this->actingAs($this->customer)
            ->withSession(['restaurant_id' => $this->restaurant->id])
            ->get(route('user.profile'))
            ->assertOk()
            ->assertSee('Moj profil')
            ->assertSee('Pera Kupac')
            ->assertSee('kupac@example.test')
            ->assertDontSee('drugi@example.test')
            ->assertSee('Trenutna lozinka')
            ->assertSee('Potvrda nove lozinke')
            ->assertSee(route('password.update'), false)
            ->assertSee(route('user.orders.index'), false);
    }

    public function test_orders_page_links_to_profile(): void
    {
        $this->actingAs($this->customer)
            ->withSession(['restaurant_id' => $this->restaurant->id])
            ->get(route('user.orders.index'))
            ->assertOk()
            ->assertSee(route('user.profile'), false);
    }

    public function test_password_is_changed_and_user_returns_to_profile(): void
    {
        $this->actingAs($this->customer)
            ->from(route('user.profile'))
            ->put(route('password.update'), [
                'current_password' => 'password',
                'password' => 'nova-lozinka-123',
                'password_confirmation' => 'nova-lozinka-123',
            ])
            ->assertRedirect(route('user.profile'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'password-updated');

        $this->assertTrue(Hash::check('nova-lozinka-123', $this->customer->fresh()->password));

        // Poruka o uspehu na srpskom na stranici profila
        $this->actingAs($this->customer->fresh())
            ->withSession(['restaurant_id' => $this->restaurant->id, 'status' => 'password-updated'])
            ->get(route('user.profile'))
            ->assertSee('Lozinka je uspešno promenjena.');
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        $this->actingAs($this->customer)
            ->from(route('user.profile'))
            ->put(route('password.update'), [
                'current_password' => 'pogresna-lozinka',
                'password' => 'nova-lozinka-123',
                'password_confirmation' => 'nova-lozinka-123',
            ])
            ->assertRedirect(route('user.profile'))
            ->assertSessionHasErrorsIn('updatePassword', ['current_password' => 'Trenutna lozinka nije ispravna.']);

        $this->assertTrue(Hash::check('password', $this->customer->fresh()->password));
    }

    public function test_short_new_password_is_rejected(): void
    {
        $this->actingAs($this->customer)
            ->from(route('user.profile'))
            ->put(route('password.update'), [
                'current_password' => 'password',
                'password' => 'kratka',
                'password_confirmation' => 'kratka',
            ])
            ->assertSessionHasErrorsIn('updatePassword', ['password' => 'Nova lozinka mora imati najmanje 8 karaktera.']);

        $this->assertTrue(Hash::check('password', $this->customer->fresh()->password));
    }

    public function test_mismatched_confirmation_is_rejected(): void
    {
        $this->actingAs($this->customer)
            ->from(route('user.profile'))
            ->put(route('password.update'), [
                'current_password' => 'password',
                'password' => 'nova-lozinka-123',
                'password_confirmation' => 'druga-lozinka-456',
            ])
            ->assertSessionHasErrorsIn('updatePassword', ['password' => 'Potvrda nove lozinke se ne poklapa.']);

        $this->assertTrue(Hash::check('password', $this->customer->fresh()->password));
    }

    public function test_customer_cannot_change_another_users_password(): void
    {
        // Identitet je uvek prijavljeni korisnik – ID/email iz zahteva se ignorišu
        $this->actingAs($this->customer)
            ->put(route('password.update'), [
                'user_id' => $this->otherCustomer->id,
                'id' => $this->otherCustomer->id,
                'email' => $this->otherCustomer->email,
                'current_password' => 'password',
                'password' => 'nova-lozinka-123',
                'password_confirmation' => 'nova-lozinka-123',
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('password', $this->otherCustomer->fresh()->password));
        $this->assertTrue(Hash::check('nova-lozinka-123', $this->customer->fresh()->password));
    }

    private function user(string $email, string $name): User
    {
        return User::forceCreate([
            'name' => $name, 'email' => $email, 'password' => Hash::make('password'), 'role' => 'user',
        ]);
    }
}
