<?php

use App\Modules\Catalog\Models\ProductImage;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\InventoryMovement;
use Database\Factories\ProductFactory;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

it('rejects duplicate SKUs regardless of letter case', function () {
    $a = ProductVariant::factory()->create(['sku' => 'ABC-1']);
    expect(fn () => ProductVariant::factory()->create(['sku' => 'abc-1']))->toThrow(QueryException::class);
});

it('rejects two adjustable variants of the same product and color', function () {
    $first = ProductVariant::factory()->adjustable()->create();
    expect(fn () => ProductVariant::factory()->adjustable()->create([
        'product_id' => $first->product_id, 'color_id' => $first->color_id,
    ]))->toThrow(QueryException::class);
});

it('allows the same size in different colors', function () {
    $first = ProductVariant::factory()->create(['head_circumference_cm' => 56]);
    $second = ProductVariant::factory()->create(['product_id' => $first->product_id, 'head_circumference_cm' => 56]);
    expect($second->exists)->toBeTrue();
});

it('allows only one primary image per product and only safe image types', function () {
    $product = ProductFactory::new()->create();
    $base = ['product_id' => $product->id, 'disk' => 'public', 'mime' => 'image/png', 'size_bytes' => 10];
    ProductImage::create($base + ['path' => 'a.png', 'position' => 0, 'is_primary' => true]);

    expect(fn () => ProductImage::create($base + ['path' => 'b.png', 'position' => 1, 'is_primary' => true]))->toThrow(QueryException::class);
    expect(fn () => ProductImage::create(['mime' => 'image/svg+xml', 'path' => 'c.svg', 'position' => 2] + $base))->toThrow(QueryException::class);
});

it('never lets stock go negative or reserved exceed on-hand', function () {
    $variant = sellableVariant(5);
    expect(fn () => DB::table('inventory_levels')->where('variant_id', $variant->id)->update(['on_hand' => -1]))->toThrow(QueryException::class);
    expect(fn () => DB::table('inventory_levels')->where('variant_id', $variant->id)->update(['reserved' => 6]))->toThrow(QueryException::class);
});

it('keeps the inventory ledger append-only', function () {
    sellableVariant(5);
    expect(fn () => InventoryMovement::query()->update(['reason' => 'tampering']))->toThrow(QueryException::class);
    expect(fn () => InventoryMovement::query()->delete())->toThrow(QueryException::class);
});

it('refuses orders whose total does not add up, and a second order for the same checkout session', function () {
    $session = newCheckoutSession();
    expect(fn () => DB::table('orders')->insert([
        'number' => 'HT-X', 'checkout_session_id' => $session, 'customer_name' => 'a', 'customer_email' => 'a@x.test', 'customer_phone' => '0612345678',
        'ship_recipient_name' => 'a', 'ship_phone' => '0612345678', 'ship_city_name' => '{}', 'ship_zone_name' => '{}', 'ship_address_line' => 'l',
        'subtotal' => 100, 'shipping_fee' => 20, 'total' => 100,
    ]))->toThrow(QueryException::class);

    insertOrderFor($session);
    expect(fn () => insertOrderFor($session))->toThrow(QueryException::class);
});

it('cannot mark a COD payment collected without the matching amount', function () {
    $orderId = insertOrderFor(newCheckoutSession());
    expect(fn () => DB::table('payments')->insert(['order_id' => $orderId, 'amount_due' => 100, 'status' => 'collected']))->toThrow(QueryException::class);
    DB::table('payments')->insert(['order_id' => $orderId, 'amount_due' => 100, 'status' => 'pending']);
    expect(DB::table('payments')->where('order_id', $orderId)->value('method'))->toBe('cod');
});

it('keeps historical order snapshots intact when the product is deleted, and blocks hard-deleting stocked variants', function () {
    $variant = sellableVariant(3);
    $orderId = insertOrderFor(newCheckoutSession(), 100.0);
    DB::table('order_items')->insert([
        'order_id' => $orderId, 'product_id' => $variant->product_id, 'variant_id' => $variant->id,
        'product_name' => json_encode(['fr' => 'Bob', 'ar' => 'قبعة', 'en' => 'Bucket hat']), 'color_name' => json_encode(['fr' => 'Bleu']),
        'sku' => $variant->sku, 'unit_price' => 50, 'quantity' => 2, 'line_total' => 100,
    ]);

    $variant->product->delete();      // soft delete: the storefront stops showing it
    $variant->delete();

    $item = DB::table('order_items')->where('order_id', $orderId)->first();
    expect(json_decode($item->product_name, true)['en'])->toBe('Bucket hat')
        ->and($item->sku)->toBe($variant->sku);
    expect(fn () => $variant->forceDelete())->toThrow(QueryException::class);   // movement history protects it
});
