<?php

namespace App\Settings;

use Illuminate\Support\Facades\DB;

/**
 * The customer-facing storefront text: the payment options he filled in, and
 * the refund policy.
 *
 * An option that needs a destination and has none is absent rather than shown
 * broken, and a disabled option is absent too. Nothing here is computed: the
 * customer reads his words back.
 */
final class StorefrontTextProjection
{
    public static function admin(): array
    {
        return [
            'payment_options' => DB::table('payment_options')->orderBy('sort_order')->orderBy('id')->get()
                ->map(static fn (object $row): array => self::option($row, true))->all(),
            'refund_policy' => self::refund(),
        ];
    }

    public static function customer(): array
    {
        $options = DB::table('payment_options')->where('is_enabled', true)->orderBy('sort_order')->orderBy('id')->get();

        return [
            'payment_options' => $options->filter(static fn (object $row): bool => ! $row->requires_destination
                    || ($row->destination !== null && $row->destination !== ''))
                ->map(static fn (object $row): array => self::option($row, false))->values()->all(),
            'refund_policy' => self::refund()['body'],
        ];
    }

    public static function etag(): string
    {
        return '"sf-'.substr(hash('sha256', json_encode(self::admin(), JSON_THROW_ON_ERROR)), 0, 16).'"';
    }

    private static function option(object $row, bool $admin): array
    {
        $out = ['code' => $row->code, 'name_ar' => $row->name_ar, 'name_en' => $row->name_en,
            'destination' => $row->destination, 'instructions' => $row->instructions];
        if ($admin) {
            $out += ['requires_destination' => (bool) $row->requires_destination, 'is_enabled' => (bool) $row->is_enabled,
                'sort_order' => (int) $row->sort_order, 'version' => (int) $row->version];
        }

        return $out;
    }

    private static function refund(): array
    {
        $row = DB::table('storefront_texts')->where('key', 'refund_policy')->first();

        return ['body' => $row === null ? '' : (string) $row->body, 'version' => $row === null ? 0 : (int) $row->version];
    }
}
