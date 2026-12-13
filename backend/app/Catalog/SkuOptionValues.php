<?php

namespace App\Catalog;

use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The option axes a SKU carries. The replace sequence lives here rather than in
 * the HTTP controller, which delegates the command instead of owning it.
 */
final class SkuOptionValues
{
    /**
     * Replace every axis on the SKU. An empty list clears them.
     *
     * @param  list<array<string,mixed>>  $options
     */
    public function replace(string $skuId, array $options, mixed $now): void
    {
        DB::table('sku_option_values')->where('sku_id', $skuId)->delete();
        foreach ($options as $option) {
            DB::table('sku_option_values')->insert(['sku_id' => $skuId, 'option_code' => $option['option_code'],
                'option_name_ar' => $option['option_name_ar'], 'option_name_en' => $option['option_name_en'],
                'value_ar' => $option['value_ar'], 'value_en' => $option['value_en'],
                'sort_order' => (int) ($option['sort_order'] ?? 0), 'version' => 1,
                'created_at' => $now, 'updated_at' => $now]);
        }
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function stored(string $skuId): array
    {
        return DB::table('sku_option_values')->where('sku_id', $skuId)->orderBy('sort_order')->orderBy('option_code')->orderBy('id')
            ->get(['option_code', 'option_name_ar', 'option_name_en', 'value_ar', 'value_en', 'sort_order'])
            ->map(static fn (stdClass $option): array => ['option_code' => $option->option_code,
                'option_name_ar' => $option->option_name_ar, 'option_name_en' => $option->option_name_en,
                'value_ar' => $option->value_ar, 'value_en' => $option->value_en,
                'sort_order' => (int) $option->sort_order])->all();
    }
}
