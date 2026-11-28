<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Base class for the feature tests: a fresh database with the demo data
 * (admin, artist, buyer, courier, four products) and a second supplier
 * whose rows the demo accounts must not be able to touch.
 */
abstract class ShopTestCase extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected User $artist;
    protected User $admin;
    protected Client $buyer;
    protected User $otherSupplier;
    protected int $otherProductId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artist = User::where('email', 'artist@callyworld.test')->firstOrFail();
        $this->admin = User::where('email', 'admin@callyworld.test')->firstOrFail();
        $this->buyer = Client::where('email', 'buyer@callyworld.test')->firstOrFail();

        $this->otherSupplier = User::create([
            'name' => 'Other Supplier',
            'email' => 'other@callyworld.test',
            'password' => Hash::make('password'),
            'phone' => '+10000000009',
        ]);
        $this->otherSupplier->status = 'verified';
        $this->otherSupplier->save();

        $this->otherProductId = $this->insertProduct($this->otherSupplier->id, 'Other piece', 80);
    }

    protected function insertProduct(int $userId, string $name, float $price, int $promotion = 0): int
    {
        return DB::table('product')->insertGetId([
            'name' => $name,
            'userId' => $userId,
            'price' => $price,
            'description' => 'Test product',
            'width' => 10,
            'height' => 10,
            'categoryId' => DB::table('categories')->value('id'),
            'stock' => 5,
            'expecting_delivery_time' => 7,
            'delivery_time_type' => 'days',
            'promotion' => $promotion,
            'validated' => 'yes',
            'our_stock' => 0,
            'sales_after_promotion' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function insertOrder(int $productId, int $supplierId, string $status = 'pending'): int
    {
        return DB::table('orders')->insertGetId([
            'productId' => $productId,
            'clientId' => $this->buyer->id,
            'userId' => $supplierId,
            'quantity' => 1,
            'total_price' => 10,
            'status' => $status,
            'expecting_delivery_date' => now()->addWeek(),
            'cartId' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function artistProductId(): int
    {
        return DB::table('product')->where('userId', $this->artist->id)->value('id');
    }

    /** Acts as the demo buyer, who signs in through the session rather than Laravel auth. */
    protected function asBuyer(array $items = [])
    {
        return $this->withSession(['clientemail' => $this->buyer->email, 'items' => $items]);
    }
}
