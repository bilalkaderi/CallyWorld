<?php

namespace Tests\Feature;

use App\Services\CartCheckout;
use Illuminate\Support\Facades\DB;

class CheckoutTest extends ShopTestCase
{
    public function test_cart_price_comes_from_the_database_not_the_request(): void
    {
        $id = $this->insertProduct($this->artist->id, 'Priced piece', 100, 20); // 80 after promotion

        $this->asBuyer()
            ->postJson('/addToCart', ['id' => $id, 'price' => 1])
            ->assertJson(['success' => 'Item added!']);

        $this->assertEquals(80, session('items')[0]['price']);
    }

    public function test_cart_quantity_can_be_changed_within_limits(): void
    {
        $id = (string) $this->artistProductId();
        $session = $this->asBuyer([['id' => $id, 'quantity' => 4, 'price' => 1]]);

        $session->postJson('/increase', ['id' => $id])->assertOk();
        $session->postJson('/increase', ['id' => $id])->assertOk(); // capped at 5
        $this->assertSame(5, session('items')[0]['quantity']);

        $session->postJson('/decrease', ['id' => $id])->assertJsonStructure(['price']);
        $this->assertSame(4, session('items')[0]['quantity']);

        $session->postJson('/removeFromCart', ['id' => $id])->assertOk();
        $this->assertEmpty(session('items'));
    }

    public function test_order_totals_are_computed_on_the_server(): void
    {
        $a = $this->insertProduct($this->artist->id, 'Piece A', 50);
        $b = $this->insertProduct($this->otherSupplier->id, 'Piece B', 100, 10); // 90 each

        // The prices in the session are forged; only ids and quantities may be used.
        $this->asBuyer([
            ['id' => (string) $a, 'quantity' => 2, 'price' => 0.01],
            ['id' => (string) $b, 'quantity' => 1, 'price' => 0.01],
        ])->postJson('/orderCart', [
            'paymentMethod' => 'Cash on Delivery',
            'address' => 'Beirut',
            'date' => 7,
        ])->assertJson(['success' => 'added']);

        $cart = DB::table('cart')->where('clientId', $this->buyer->id)->latest('id')->first();
        $this->assertEquals(50 * 2 + 90 + CartCheckout::DELIVERY_FEE, $cart->total_amount);
        $this->assertSame('Beirut', $cart->pref_address);

        $this->assertEquals(100, DB::table('orders')->where('cartId', $cart->id)->where('productId', $a)->sum('total_price'));
        $this->assertEquals(90, DB::table('orders')->where('cartId', $cart->id)->where('productId', $b)->sum('total_price'));
        $this->assertEmpty(session('items'));
    }

    public function test_empty_cart_cannot_be_ordered(): void
    {
        $this->asBuyer([])
            ->postJson('/orderCart', ['paymentMethod' => 'Cash on Delivery', 'address' => 'x', 'date' => 7])
            ->assertJson(['success' => 'Your cart is empty.']);

        $this->assertSame(0, DB::table('cart')->where('clientId', $this->buyer->id)->where('pref_address', 'x')->count());
    }

    public function test_cart_page_renders_for_a_signed_in_buyer(): void
    {
        $this->asBuyer([['id' => (string) $this->artistProductId(), 'quantity' => 1, 'price' => 1]])
            ->get('/cart')
            ->assertOk();
    }
}
