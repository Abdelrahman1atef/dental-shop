<?php

namespace App\Catalog;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

/** All writes run inside the authenticated caller's transaction. Submissions are immutable. */
final class SupplierIntake
{
    public const FIELDS = ['sku_code' => 80, 'name_ar' => 255, 'name_en' => 255, 'brand' => 120, 'pack_variant' => 180];

    public static function account(stdClass $row): array
    {
        return ['id' => (string) $row->id, 'name' => $row->name, 'active' => $row->revoked_at === null];
    }

    public static function inbox(stdClass $row): array
    {
        return self::product($row) + ['supplier' => $row->supplier];
    }

    public static function product(stdClass $row): array
    {
        return ['id' => (string) $row->id, 'status' => $row->status] + array_intersect_key((array) $row, self::FIELDS);
    }

    public function submit(stdClass $supplier, array $input, string $key): stdClass
    {
        if (array_diff_key($input, self::FIELDS)) {
            throw ValidationException::withMessages(['request' => [__('api.VALIDATION_ERROR')]]);
        }
        $values = [];
        foreach (self::FIELDS as $field => $max) {
            $value = $input[$field] ?? null;
            if (! is_string($value) || trim($value) === '' || mb_strlen(trim($value)) > $max) {
                throw ValidationException::withMessages([$field => [__('api.VALIDATION_ERROR')]]);
            }
            $values[$field] = trim($value);
        }
        $identity = ['supplier_id' => $supplier->id, 'request_key' => $key];
        $prior = DB::table('supplier_submissions')->where($identity)->lockForUpdate()->first();
        if ($prior) {
            foreach ($values as $field => $value) {
                abort_unless($value === $prior->$field, 409);
            }

            return $prior;
        }
        DB::table('supplier_submissions')->insert($identity + $values + ['created_at' => now(), 'updated_at' => now()]);

        return DB::table('supplier_submissions')->where($identity)->first();
    }

    public function review(string $id, stdClass $user, ?string $skuId): bool
    {
        $row = DB::table('supplier_submissions')->where('id', $id)->lockForUpdate()->first();
        abort_unless($row, 404);
        if ($skuId === null && $row->status === 'declined') {
            return false;
        }
        abort_unless($row->status === 'pending', 409);
        DB::table('supplier_submissions')->where('id', $id)->update([
            'status' => $skuId === null ? 'declined' : 'accepted', 'sku_id' => $skuId, 'reviewed_by' => $user->id, 'updated_at' => now(),
        ]);

        return true;
    }
}
