<?php

namespace Database\Seeders;

use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Color;
use App\Modules\Shipping\Models\City;
use App\Modules\Shipping\Models\ShippingZone;
use Illuminate\Database\Seeder;

/**
 * Reference data needed in EVERY environment. Idempotent: safe to run repeatedly.
 * Moroccan regions become shipping zones; shipping fees are placeholders until you set real ones in the admin.
 */
class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->categories();
        $this->colors();
        $this->shipping();
    }

    private function categories(): void
    {
        $rows = [
            'children' => ['fr' => 'Enfants', 'ar' => 'أطفال', 'en' => 'Children'],
            'women' => ['fr' => 'Femmes', 'ar' => 'نساء', 'en' => 'Women'],
            'men' => ['fr' => 'Hommes', 'ar' => 'رجال', 'en' => 'Men'],
            'animals' => ['fr' => 'Animaux', 'ar' => 'حيوانات أليفة', 'en' => 'Animals'],
        ];
        $position = 0;
        foreach ($rows as $slug => $names) {
            $category = Category::firstOrNew(['slug' => $slug]);
            $category->fill(['position' => ++$position, 'is_active' => true]);
            $category->setTranslations('name', $names);
            $category->save();
        }
    }

    private function colors(): void
    {
        $rows = [
            '#1F1F1F' => ['fr' => 'Noir', 'ar' => 'أسود', 'en' => 'Black'],
            '#F5F5F5' => ['fr' => 'Blanc', 'ar' => 'أبيض', 'en' => 'White'],
            '#D9C3A0' => ['fr' => 'Beige', 'ar' => 'بيج', 'en' => 'Beige'],
            '#2F5D9E' => ['fr' => 'Bleu', 'ar' => 'أزرق', 'en' => 'Blue'],
            '#B3262E' => ['fr' => 'Rouge', 'ar' => 'أحمر', 'en' => 'Red'],
            '#3E7C4F' => ['fr' => 'Vert', 'ar' => 'أخضر', 'en' => 'Green'],
            '#E6B800' => ['fr' => 'Jaune', 'ar' => 'أصفر', 'en' => 'Yellow'],
            '#E8A0B4' => ['fr' => 'Rose', 'ar' => 'وردي', 'en' => 'Pink'],
            '#7A7A7A' => ['fr' => 'Gris', 'ar' => 'رمادي', 'en' => 'Grey'],
            '#6B4A2F' => ['fr' => 'Marron', 'ar' => 'بني', 'en' => 'Brown'],
        ];
        foreach ($rows as $hex => $names) {
            $color = Color::firstOrNew(['hex_code' => $hex]);
            $color->is_active = true;
            $color->setTranslations('name', $names);
            $color->save();
        }
    }

    private function shipping(): void
    {
        // Starter list of the 12 regions and their main cities. Admins add every other city in the dashboard.
        $regions = [
            [['Tanger-Tétouan-Al Hoceïma', 'طنجة-تطوان-الحسيمة', 'Tangier-Tetouan-Al Hoceima'], [
                ['Tanger', 'طنجة', 'Tangier'], ['Tétouan', 'تطوان', 'Tetouan'], ['Al Hoceïma', 'الحسيمة', 'Al Hoceima'],
                ['Larache', 'العرائش', 'Larache'], ['Chefchaouen', 'شفشاون', 'Chefchaouen']]],
            [["L'Oriental", 'الشرق', 'Oriental'], [
                ['Oujda', 'وجدة', 'Oujda'], ['Nador', 'الناظور', 'Nador'], ['Berkane', 'بركان', 'Berkane'], ['Taourirt', 'تاوريرت', 'Taourirt']]],
            [['Fès-Meknès', 'فاس-مكناس', 'Fez-Meknes'], [
                ['Fès', 'فاس', 'Fez'], ['Meknès', 'مكناس', 'Meknes'], ['Ifrane', 'إفران', 'Ifrane'], ['Taza', 'تازة', 'Taza']]],
            [['Rabat-Salé-Kénitra', 'الرباط-سلا-القنيطرة', 'Rabat-Sale-Kenitra'], [
                ['Rabat', 'الرباط', 'Rabat'], ['Salé', 'سلا', 'Sale'], ['Kénitra', 'القنيطرة', 'Kenitra'], ['Témara', 'تمارة', 'Temara']]],
            [['Béni Mellal-Khénifra', 'بني ملال-خنيفرة', 'Beni Mellal-Khenifra'], [
                ['Béni Mellal', 'بني ملال', 'Beni Mellal'], ['Khouribga', 'خريبكة', 'Khouribga'], ['Khénifra', 'خنيفرة', 'Khenifra']]],
            [['Casablanca-Settat', 'الدار البيضاء-سطات', 'Casablanca-Settat'], [
                ['Casablanca', 'الدار البيضاء', 'Casablanca'], ['Mohammedia', 'المحمدية', 'Mohammedia'], ['El Jadida', 'الجديدة', 'El Jadida'], ['Settat', 'سطات', 'Settat']]],
            [['Marrakech-Safi', 'مراكش-آسفي', 'Marrakech-Safi'], [
                ['Marrakech', 'مراكش', 'Marrakesh'], ['Safi', 'آسفي', 'Safi'], ['Essaouira', 'الصويرة', 'Essaouira']]],
            [['Drâa-Tafilalet', 'درعة-تافيلالت', 'Draa-Tafilalet'], [
                ['Errachidia', 'الراشيدية', 'Errachidia'], ['Ouarzazate', 'ورزازات', 'Ouarzazate']]],
            [['Souss-Massa', 'سوس-ماسة', 'Souss-Massa'], [
                ['Agadir', 'أكادير', 'Agadir'], ['Taroudant', 'تارودانت', 'Taroudant'], ['Inezgane', 'إنزكان', 'Inezgane']]],
            [['Guelmim-Oued Noun', 'كلميم-واد نون', 'Guelmim-Oued Noun'], [
                ['Guelmim', 'كلميم', 'Guelmim'], ['Tan-Tan', 'طانطان', 'Tan-Tan']]],
            [['Laâyoune-Sakia El Hamra', 'العيون-الساقية الحمراء', 'Laayoune-Sakia El Hamra'], [
                ['Laâyoune', 'العيون', 'Laayoune']]],
            [['Dakhla-Oued Ed-Dahab', 'الداخلة-وادي الذهب', 'Dakhla-Oued Ed-Dahab'], [
                ['Dakhla', 'الداخلة', 'Dakhla']]],
        ];

        $position = 0;
        foreach ($regions as [$zoneNames, $cities]) {
            $zone = ShippingZone::query()->whereRaw("name->>'fr' = ?", [$zoneNames[0]])->first() ?? new ShippingZone;
            if (! $zone->exists) {
                $zone->fee = config('shop.shipping.placeholder_fee');
                // In production, zones start DISABLED until a real fee is set (nobody is charged a placeholder).
                $zone->is_active = ! app()->isProduction();
            }
            $zone->position = ++$position;
            $zone->setTranslations('name', ['fr' => $zoneNames[0], 'ar' => $zoneNames[1], 'en' => $zoneNames[2]]);
            $zone->save();

            foreach ($cities as $names) {
                $city = City::query()->where('zone_id', $zone->id)->whereRaw("name->>'fr' = ?", [$names[0]])->first() ?? new City;
                $city->zone_id = $zone->id;
                $city->is_active = true;
                $city->setTranslations('name', ['fr' => $names[0], 'ar' => $names[1], 'en' => $names[2]]);
                $city->save();
            }
        }
    }
}
