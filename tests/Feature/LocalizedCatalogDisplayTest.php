<?php

use App\Models\Attribute;
use App\Models\Category;
use App\Models\Item;
use App\Models\Translation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;

afterEach(function () {
    URL::forceRootUrl(null);
    Cache::flush();
});

it('serves catalog content translated on a prefixed locale', function () {
    Translation::create(['source_text' => 'ფერი', 'en' => 'Colour']);
    Category::forceCreate(['code' => 'ZZ00', 'name' => 'ტესტ კატეგორია', 'name_en' => 'Test category', 'slug' => 'zz-test', 'parent_id' => null, 'level' => 1, 'sort_order' => 0]);
    Category::forceCreate(['code' => 'ZZ01', 'name' => 'ქვე კატეგორია', 'name_en' => 'Test subcategory', 'slug' => 'zz-sub', 'parent_id' => 'ZZ00', 'level' => 2, 'sort_order' => 0]);
    foreach ([['ZZSKU', 'შავი'], ['ZZSKU2', 'თეთრი']] as [$no, $colour]) {
        $item = Item::create(['no' => $no, 'category_code' => 'ZZ01', 'name' => 'ტესტ ნივთი', 'name_en' => 'Test widget', 'slug' => 'zz-'.$no, 'inventory' => 2, 'unit_price' => 9]);
        Attribute::create(['item_id' => $item->id, 'bc_attribute_id' => 999, 'name' => 'ფერი', 'value' => $colour]);
    }

    $content = $this->get('/en/zz-test')->assertOk()->getContent();

    expect($content)->toContain('Test subcategory')   // localized category name (accessor)
        ->and($content)->toContain('Colour');          // dictionary-translated attribute label
});

it('labels attribute filter values in the active locale but keeps the raw value for filtering', function () {
    Translation::create(['source_text' => 'შავი', 'en' => 'Black']);
    Category::forceCreate(['code' => 'ZZ10', 'name' => 'ტესტ კატეგორია', 'slug' => 'zz-filter', 'parent_id' => null, 'level' => 1, 'sort_order' => 0]);
    Category::forceCreate(['code' => 'ZZ11', 'name' => 'ქვე კატეგორია', 'slug' => 'zz-filter-sub', 'parent_id' => 'ZZ10', 'level' => 2, 'sort_order' => 0]);
    foreach ([['ZZF1', 'შავი'], ['ZZF2', '20 კგ (არარეკომენდირებული)']] as [$no, $value]) {
        $item = Item::create(['no' => $no, 'category_code' => 'ZZ11', 'name' => 'ტესტ ნივთი', 'slug' => 'zz-'.$no, 'inventory' => 2, 'unit_price' => 9]);
        Attribute::create(['item_id' => $item->id, 'bc_attribute_id' => 998, 'name' => 'ფერი', 'value' => $value]);
    }

    $attribute = $this->getJson('/en/zz-filter')->assertOk()->json('attributes.0');

    expect($attribute['values'])->toContain('შავი', '20 კგ (არარეკომენდირებული)')
        ->and($attribute['labels']['შავი'])->toBe('Black')
        ->and($attribute['labels']['20 კგ (არარეკომენდირებული)'])->toBe('20 kg (არარეკომენდირებული)');

    URL::forceRootUrl(null);
    $ka = $this->getJson('/zz-filter')->assertOk()->json('attributes.0.labels');

    expect($ka['შავი'])->toBe('შავი');
});
