<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;

class AccessControlTest extends ShopTestCase
{
    public function test_public_pages_load(): void
    {
        $this->get('/')->assertOk();
        $this->get('/product/'.$this->artistProductId())->assertOk();
        $this->get('/userprofile/'.$this->artist->id)->assertOk();
        $this->get('/login')->assertOk();
        $this->get('/delivery/login')->assertOk();
    }

    public function test_missing_product_and_profile_return_404(): void
    {
        $this->get('/product/999999')->assertNotFound();
        $this->get('/userprofile/999999')->assertNotFound();
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get('/user')->assertRedirect('/login');
        $this->get('/admin/dashboard')->assertRedirect('/login');
        $this->get('/cart')->assertRedirect('/');
        $this->get('/delivery/profile')->assertRedirect('/delivery/login');

        $this->postJson('/addFav', ['id' => $this->artistProductId()])
            ->assertJson(['success' => 'Sign in first!']);
        $this->postJson('/confirmOrder', ['id' => 1, 'delTime' => '2030-01-01'])
            ->assertUnauthorized();
    }

    public function test_state_changing_routes_do_not_accept_get(): void
    {
        $this->actingAs($this->artist)
            ->get('/deleteProduct?id='.$this->artistProductId())
            ->assertStatus(405);

        $this->assertDatabaseHas('product', ['id' => $this->artistProductId()]);
    }

    public function test_supplier_cannot_touch_another_suppliers_product(): void
    {
        $this->actingAs($this->artist);

        $this->getJson('/returnProduct?id='.$this->otherProductId)->assertNotFound();
        $this->postJson('/deleteProduct', ['id' => $this->otherProductId])->assertNotFound();
        $this->get('/Comments/'.$this->otherProductId)->assertNotFound();

        $this->assertDatabaseHas('product', ['id' => $this->otherProductId]);
    }

    public function test_supplier_can_delete_own_product(): void
    {
        $id = $this->artistProductId();

        $this->actingAs($this->artist)
            ->postJson('/deleteProduct', ['id' => $id])
            ->assertOk();

        $this->assertDatabaseMissing('product', ['id' => $id]);
    }

    public function test_supplier_can_only_manage_own_orders(): void
    {
        $own = $this->insertOrder($this->artistProductId(), $this->artist->id);
        $other = $this->insertOrder($this->otherProductId, $this->otherSupplier->id);
        $this->actingAs($this->artist);

        $this->postJson('/confirmOrder', ['id' => $other, 'delTime' => '2030-01-01'])->assertNotFound();
        $this->postJson('/cancelOrder', ['id' => $other])->assertNotFound();
        $this->assertDatabaseHas('orders', ['id' => $other, 'status' => 'pending']);

        $this->postJson('/confirmOrder', ['id' => $own, 'delTime' => '2030-01-01'])
            ->assertJson(['success' => 'Order Confirmed']);
        $this->assertDatabaseHas('orders', ['id' => $own, 'status' => 'confirmed']);
    }

    public function test_supplier_profile_update_ignores_the_id_in_the_request(): void
    {
        $this->actingAs($this->artist)
            ->postJson('/updateUser', ['id' => $this->otherSupplier->id, 'name' => 'Renamed', 'phone' => '+10000000002'])
            ->assertOk();

        $this->assertDatabaseHas('users', ['id' => $this->artist->id, 'name' => 'Renamed']);
        $this->assertDatabaseHas('users', ['id' => $this->otherSupplier->id, 'name' => 'Other Supplier']);
    }

    public function test_buyer_profile_update_ignores_the_id_in_the_request(): void
    {
        $someoneElse = DB::table('client')->insertGetId([
            'name' => 'Someone Else',
            'email' => 'else@callyworld.test',
            'password' => bcrypt('password'),
            'phone' => '1',
        ]);

        $this->asBuyer()
            ->postJson('/updateClient', ['id' => $someoneElse, 'name' => 'Changed', 'phone' => '+10000000003'])
            ->assertOk();

        $this->assertDatabaseHas('client', ['id' => $this->buyer->id, 'name' => 'Changed']);
        $this->assertDatabaseHas('client', ['id' => $someoneElse, 'name' => 'Someone Else']);
    }

    public function test_buyer_cannot_delete_another_buyers_comment(): void
    {
        $comment = DB::table('comment')->insertGetId([
            'productId' => $this->artistProductId(),
            'clientId' => 999,
            'comment' => 'Not yours',
        ]);

        $this->asBuyer()->postJson('/deletecomment', ['id' => $comment])->assertNotFound();

        $this->assertDatabaseHas('comment', ['id' => $comment]);
    }

    public function test_comments_are_escaped(): void
    {
        $this->asBuyer()
            ->postJson('/addcomment', ['id' => $this->artistProductId(), 'comment' => '<script>alert(1)</script>'])
            ->assertOk()
            ->assertSee('&lt;script&gt;', false)
            ->assertDontSee('<script>', false);
    }

    public function test_courier_can_only_answer_assigned_deliveries(): void
    {
        $courier = DB::table('deliveryman')->where('username', 'courier')->first();
        $cart = fn ($courierId) => DB::table('cart')->insertGetId([
            'clientId' => $this->buyer->id,
            'items' => '[]',
            'status' => 'On Delivery',
            'total_amount' => 10,
            'expecting_delivery_date' => now(),
            'payment_method' => 'Cash on Delivery',
            'pref_address' => 'Somewhere',
            'delivery_details' => $courierId,
            'delivery_response' => 'waiting',
        ]);
        $assigned = $cart($courier->id);
        $notAssigned = $cart(null);

        $session = $this->withSession(['deliveryman' => 'courier']);
        $session->postJson('/deliveryResponse', ['id' => $notAssigned, 'response' => 'Delivered'])->assertNotFound();
        $session->postJson('/deliveryResponse', ['id' => $assigned, 'response' => 'Something'])->assertUnprocessable();
        $session->postJson('/deliveryResponse', ['id' => $assigned, 'response' => 'Delivered'])->assertOk();

        $this->assertDatabaseHas('cart', ['id' => $assigned, 'delivery_response' => 'Delivered']);
        $this->assertDatabaseHas('cart', ['id' => $notAssigned, 'delivery_response' => 'waiting']);
    }

    public function test_admin_pages_are_limited_to_the_admin_panel(): void
    {
        $this->actingAs($this->admin);

        $this->get('/admin/dashboard')->assertOk();
        $this->get('/admin/product')->assertOk();
        $this->get('/admin/user2')->assertNotFound();
    }

    public function test_artist_cannot_open_the_admin_panel(): void
    {
        $this->actingAs($this->artist)->get('/admin/dashboard')->assertRedirect('/');
    }
}
