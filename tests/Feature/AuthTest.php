<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthTest extends ShopTestCase
{
    public function test_supplier_signs_in_to_the_dashboard(): void
    {
        $this->post('/custom-login', ['email' => 'artist@callyworld.test', 'password' => 'password'])
            ->assertRedirect(route('user'));

        $this->assertAuthenticatedAs($this->artist);
        $this->assertFalse(session()->has('password'));
    }

    public function test_admin_signs_in_to_the_admin_panel(): void
    {
        $this->post('/custom-login', ['email' => 'admin@callyworld.test', 'password' => 'password'])
            ->assertRedirect(route('admin'));
    }

    public function test_wrong_password_is_refused(): void
    {
        $this->from('/login')
            ->post('/custom-login', ['email' => 'artist@callyworld.test', 'password' => 'wrong-password'])
            ->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_unverified_supplier_is_not_left_signed_in(): void
    {
        $this->otherSupplier->status = 'pending';
        $this->otherSupplier->save();

        $this->from('/login')
            ->post('/custom-login', ['email' => 'other@callyworld.test', 'password' => 'password'])
            ->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_signed_in_supplier_opening_login_goes_to_dashboard(): void
    {
        $this->actingAs($this->artist)->get('/login')->assertRedirect(route('user'));
    }

    public function test_buyer_login_does_not_return_account_data(): void
    {
        $response = $this->postJson('/custom-client-login', [
            'email' => 'buyer@callyworld.test',
            'password' => 'password',
        ]);

        $response->assertExactJson(['success' => 'Logged in successfully.']);
        $this->assertSame('buyer@callyworld.test', session('clientemail'));
    }

    public function test_buyer_login_with_wrong_password_is_refused(): void
    {
        $this->postJson('/custom-client-login', ['email' => 'buyer@callyworld.test', 'password' => 'nope'])
            ->assertJson(['success' => 'Login details are not valid.']);

        $this->assertNull(session('clientemail'));
    }

    public function test_courier_password_is_checked_against_the_hash(): void
    {
        $this->postJson('/deliveryLogin', ['username' => 'courier', 'password' => 'wrong'])
            ->assertJson(['success' => 'Login details are not valid.']);

        $this->postJson('/deliveryLogin', ['username' => 'courier', 'password' => 'password'])
            ->assertJson(['success' => 'Logged in successfully!']);

        $this->assertTrue(Hash::check('password', DB::table('deliveryman')->where('username', 'courier')->value('password')));
    }

    public function test_supplier_registration_creates_an_unverified_account(): void
    {
        $this->post('/custom-registration', [
            'name' => 'New Artist',
            'email' => 'new@callyworld.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'phone' => '70123456',
            'countryCode' => '961',
        ])->assertRedirect(route('register-user'));

        $user = DB::table('users')->where('email', 'new@callyworld.test')->first();
        $this->assertNotNull($user);
        $this->assertNotSame('verified', $user->status);

        $this->get('/verifiy/'.$user->verification_token)->assertRedirect(route('register-user'));
        $this->assertDatabaseHas('users', ['email' => 'new@callyworld.test', 'status' => 'verified']);
    }
}
