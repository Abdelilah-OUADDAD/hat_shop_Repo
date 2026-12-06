<?php

namespace Database\Seeders;

use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Color;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductImage;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\InventoryLevel;
use App\Modules\Inventory\Services\StockAdjustmentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Demo hats for local/staging. Idempotent (keyed on slug/SKU). Text is in French, Arabic and English:
 * have a native speaker review the Arabic and French copy before launch.
 * Sizes are head circumferences in cm; null means "adjustable" (no size shown).
 */
class DemoCatalogSeeder extends Seeder
{
    /** hex => [3-letter SKU code] */
    private const COLORS = [
        '#1F1F1F' => 'BLK', '#F5F5F5' => 'WHT', '#D9C3A0' => 'BEI', '#2F5D9E' => 'BLU', '#B3262E' => 'RED',
        '#3E7C4F' => 'GRN', '#E6B800' => 'YEL', '#E8A0B4' => 'PNK', '#7A7A7A' => 'GRY', '#6B4A2F' => 'BRN',
    ];

    public function run(StockAdjustmentService $stock): void
    {
        foreach ($this->catalog() as $categorySlug => $products) {
            $category = Category::where('slug', $categorySlug)->firstOrFail();
            foreach ($products as $index => $data) {
                $product = $this->product($category, $categorySlug, $data);
                $this->variants($product, $categorySlug, $data, $stock, soldOutFirst: $categorySlug === 'women' && $index === 0);
                $this->images($product, $data);
            }
        }
    }

    private function product(Category $category, string $categorySlug, array $data): Product
    {
        $product = Product::withTrashed()->firstOrNew(['slug' => $data['slug']]);
        $product->fill([
            'category_id' => $category->id,
            'base_price' => $data['price'],
            'status' => ProductStatus::Published->value,
            'is_available' => true,
            'published_at' => $product->published_at ?? now(),
        ]);
        $product->setTranslations('name', $data['name']);
        $product->setTranslations('description', $data['desc']);
        $product->save();

        return $product;
    }

    private function variants(Product $product, string $categorySlug, array $data, StockAdjustmentService $stock, bool $soldOutFirst): void
    {
        $first = true;
        foreach ($data['sizes'] as $size) {
            foreach ($data['colors'] as $hex) {
                $sku = sprintf('%s-%s-%s-%s', strtoupper(substr($categorySlug, 0, 3)), $data['code'], $size === null ? 'ADJ' : (int) $size, self::COLORS[$hex]);
                $variant = ProductVariant::withTrashed()->firstOrNew(['sku' => $sku]);
                $variant->fill([
                    'product_id' => $product->id,
                    'color_id' => Color::where('hex_code', $hex)->firstOrFail()->id,
                    'head_circumference_cm' => $size,
                    'is_active' => true,
                ])->save();

                if (InventoryLevel::query()->find($variant->id) === null) {
                    // One variant is deliberately sold out so the "notify me when available" flow can be tried.
                    $quantity = ($soldOutFirst && $first) ? 0 : 4 + (crc32($sku) % 20);
                    $stock->initialStock($variant->id, $quantity);
                }
                $first = false;
            }
        }
    }

    private function images(Product $product, array $data): void
    {
        foreach (array_slice($data['colors'], 0, 2) as $position => $hex) {
            $path = "products/{$product->slug}/{$position}.png";
            $disk = Storage::disk('public');
            if (! $disk->exists($path)) {
                $disk->put($path, PlaceholderImage::png($hex, $data['code'].' #'.($position + 1)));
            }
            $image = ProductImage::firstOrNew(['product_id' => $product->id, 'position' => $position]);
            $image->fill([
                'disk' => 'public', 'path' => $path, 'mime' => 'image/png', 'size_bytes' => $disk->size($path),
                'width' => 800, 'height' => 800, 'is_primary' => $position === 0, 'processed_at' => now(),
            ]);
            $image->setTranslations('alt', $data['name']);
            $image->save();
        }
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function catalog(): array
    {
        return [
            'children' => [
                ['code' => 'BOB', 'slug' => 'bob-enfant-coton', 'price' => 89, 'sizes' => [48.0, 50.0, 52.0], 'colors' => ['#2F5D9E', '#E6B800', '#3E7C4F'],
                    'name' => ['fr' => 'Bob enfant en coton', 'ar' => 'قبعة بوب قطنية للأطفال', 'en' => "Kids' cotton bucket hat"],
                    'desc' => ['fr' => 'Bob léger en coton doux, parfait pour protéger les enfants du soleil.', 'ar' => 'قبعة بوب خفيفة من القطن الناعم، مثالية لحماية الأطفال من الشمس.', 'en' => 'Lightweight bucket hat in soft cotton, ideal for protecting kids from the sun.']],
                ['code' => 'CAP', 'slug' => 'casquette-enfant', 'price' => 79, 'sizes' => [null], 'colors' => ['#B3262E', '#2F5D9E'],
                    'name' => ['fr' => 'Casquette enfant', 'ar' => 'كاب للأطفال', 'en' => "Kids' baseball cap"],
                    'desc' => ['fr' => 'Casquette ajustable avec visière incurvée pour les petites têtes actives.', 'ar' => 'كاب بحافة منحنية للأطفال النشيطين.', 'en' => 'Baseball cap with a curved peak for active little heads.']],
                ['code' => 'BNT', 'slug' => 'bonnet-enfant-laine', 'price' => 69, 'sizes' => [48.0, 52.0], 'colors' => ['#E8A0B4', '#7A7A7A'],
                    'name' => ['fr' => 'Bonnet enfant en laine', 'ar' => 'قبعة صوفية للأطفال', 'en' => "Kids' wool beanie"],
                    'desc' => ['fr' => 'Bonnet chaud et doux pour les journées fraîches.', 'ar' => 'قبعة دافئة وناعمة للأيام الباردة.', 'en' => 'Warm, soft beanie for cool days.']],
            ],
            'women' => [
                ['code' => 'STR', 'slug' => 'chapeau-paille-femme', 'price' => 149, 'sizes' => [null], 'colors' => ['#D9C3A0', '#1F1F1F'],
                    'name' => ['fr' => 'Chapeau de paille', 'ar' => 'قبعة قش نسائية', 'en' => 'Straw sun hat'],
                    'desc' => ['fr' => "Chapeau de paille naturelle à large bord pour l'été.", 'ar' => 'قبعة من القش الطبيعي بحافة واسعة للصيف.', 'en' => 'Natural straw hat with a wide brim for summer.']],
                ['code' => 'CPL', 'slug' => 'capeline-elegante', 'price' => 219, 'sizes' => [55.0, 57.0], 'colors' => ['#F5F5F5', '#E8A0B4', '#1F1F1F'],
                    'name' => ['fr' => 'Capeline élégante', 'ar' => 'قبعة كابلين أنيقة', 'en' => 'Elegant wide-brim hat'],
                    'desc' => ['fr' => 'Capeline légère et élégante, idéale pour les occasions.', 'ar' => 'قبعة خفيفة وأنيقة تناسب المناسبات.', 'en' => 'Light, elegant wide-brim hat for special occasions.']],
                ['code' => 'BER', 'slug' => 'beret-laine-femme', 'price' => 119, 'sizes' => [null], 'colors' => ['#B3262E', '#1F1F1F', '#6B4A2F'],
                    'name' => ['fr' => 'Béret en laine', 'ar' => 'بيريه صوفي', 'en' => 'Wool beret'],
                    'desc' => ['fr' => 'Béret classique en laine, un style intemporel.', 'ar' => 'بيريه كلاسيكي من الصوف بأسلوب خالد.', 'en' => 'Classic wool beret with timeless style.']],
            ],
            'men' => [
                ['code' => 'CAP', 'slug' => 'casquette-baseball-homme', 'price' => 99, 'sizes' => [null], 'colors' => ['#1F1F1F', '#2F5D9E', '#7A7A7A'],
                    'name' => ['fr' => 'Casquette baseball', 'ar' => 'كاب بيسبول', 'en' => 'Baseball cap'],
                    'desc' => ['fr' => 'Casquette en coton avec fermeture réglable.', 'ar' => 'كاب قطني بإغلاق قابل للتعديل.', 'en' => 'Cotton cap with an adjustable closure.']],
                ['code' => 'FED', 'slug' => 'fedora-feutre', 'price' => 249, 'sizes' => [57.0, 59.0, 61.0], 'colors' => ['#6B4A2F', '#1F1F1F'],
                    'name' => ['fr' => 'Fedora en feutre', 'ar' => 'قبعة فيدورا من اللباد', 'en' => 'Felt fedora'],
                    'desc' => ['fr' => 'Fedora en feutre au style classique.', 'ar' => 'قبعة فيدورا من اللباد بطراز كلاسيكي.', 'en' => 'Felt fedora with a classic look.']],
                ['code' => 'BNT', 'slug' => 'bonnet-laine-homme', 'price' => 89, 'sizes' => [null], 'colors' => ['#7A7A7A', '#3E7C4F', '#1F1F1F'],
                    'name' => ['fr' => 'Bonnet en laine homme', 'ar' => 'قبعة صوفية للرجال', 'en' => "Men's wool beanie"],
                    'desc' => ['fr' => "Bonnet chaud en laine pour l'hiver.", 'ar' => 'قبعة صوفية دافئة لفصل الشتاء.', 'en' => 'Warm wool beanie for winter.']],
            ],
            'animals' => [
                ['code' => 'SUN', 'slug' => 'chapeau-soleil-chien', 'price' => 59, 'sizes' => [25.0, 32.0, 40.0], 'colors' => ['#E6B800', '#2F5D9E'],
                    'name' => ['fr' => 'Chapeau de soleil pour chien', 'ar' => 'قبعة شمسية للكلاب', 'en' => 'Dog sun hat'],
                    'desc' => ['fr' => 'Chapeau léger avec ouvertures pour les oreilles, protège du soleil.', 'ar' => 'قبعة خفيفة بفتحات للأذنين تحمي من الشمس.', 'en' => 'Lightweight hat with ear holes to shield from the sun.']],
                ['code' => 'BNT', 'slug' => 'bonnet-chat', 'price' => 49, 'sizes' => [22.0, 26.0], 'colors' => ['#E8A0B4', '#7A7A7A'],
                    'name' => ['fr' => 'Bonnet pour chat', 'ar' => 'قبعة صوفية للقطط', 'en' => 'Cat knit beanie'],
                    'desc' => ['fr' => 'Petit bonnet tricoté doux et confortable pour chat.', 'ar' => 'قبعة صغيرة محبوكة ناعمة ومريحة للقطط.', 'en' => 'Soft, comfortable knitted beanie for cats.']],
                ['code' => 'PRT', 'slug' => 'chapeau-fete-animaux', 'price' => 39, 'sizes' => [null], 'colors' => ['#B3262E', '#E6B800', '#3E7C4F'],
                    'name' => ['fr' => 'Chapeau de fête pour animaux', 'ar' => 'قبعة احتفالية للحيوانات الأليفة', 'en' => 'Pet party hat'],
                    'desc' => ['fr' => "Chapeau de fête festif pour l'anniversaire de votre compagnon.", 'ar' => 'قبعة احتفالية لعيد ميلاد حيوانك الأليف.', 'en' => "Festive party hat for your pet's birthday."]],
            ],
        ];
    }
}
