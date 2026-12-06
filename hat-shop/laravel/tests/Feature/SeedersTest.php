<?php

use App\Models\User;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductImage;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Services\InventoryReconciler;
use App\Modules\Shipping\Models\City;
use App\Modules\Shipping\Models\ShippingZone;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Storage;

it('seeds realistic multilingual data and is repeatable', function () {
    Storage::fake('public');
    config(['shop.admin.email' => 'owner@example.test', 'shop.admin.password' => 'a-long-test-password-123']);

    $this->seed(DatabaseSeeder::class);
    $counts = fn () => [Category::count(), Product::count(), ProductVariant::count(), ProductImage::count(), ShippingZone::count(), City::count(), User::count()];
    $first = $counts();
    $this->seed(DatabaseSeeder::class);                                   // second run must not duplicate anything

    expect($counts())->toBe($first);
    expect(Category::pluck('slug')->sort()->values()->all())->toBe(['animals', 'children', 'men', 'women']);
    expect(Product::count())->toBe(12)->and(ShippingZone::count())->toBe(12);

    $product = Product::where('slug', 'fedora-feutre')->firstOrFail();
    expect($product->getTranslation('name', 'ar'))->toBe('قبعة فيدورا من اللباد')
        ->and($product->getTranslation('name', 'fr'))->toBe('Fedora en feutre');

    expect(ProductVariant::whereNull('head_circumference_cm')->exists())->toBeTrue();   // adjustable hats exist
    expect(Product::all()->every(fn ($p) => $p->images()->where('is_primary', true)->count() === 1))->toBeTrue();
    expect(app(InventoryReconciler::class)->findDiscrepancies())->toBeEmpty();
});

it('creates the admin from the environment with a hashed password and the admin role', function () {
    Storage::fake('public');
    config(['shop.admin.email' => 'owner@example.test', 'shop.admin.password' => 'a-long-test-password-123']);

    $this->seed(DatabaseSeeder::class);

    $admin = User::where('email', 'owner@example.test')->firstOrFail();
    expect($admin->isAdmin())->toBeTrue()
        ->and($admin->password)->not->toBe('a-long-test-password-123')
        ->and(Hash::check('a-long-test-password-123', $admin->password))->toBeTrue();
});

it('refuses to seed an admin in production without credentials', function () {
    $this->app['env'] = 'production';
    config(['shop.admin.email' => null, 'shop.admin.password' => null]);

    expect(fn () => $this->seed(Database\Seeders\AdminUserSeeder::class))->toThrow(RuntimeException::class);
});
