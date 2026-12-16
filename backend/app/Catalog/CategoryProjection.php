<?php

namespace App\Catalog;

/**
 * F02-API-011 and F02-API-012: a category as a reader sees it.
 *
 * Moved out of `DraftCatalogController` so the read inventory can pin the body: `tests/Support/export_admin_read_inventory.php`
 * calls projections that are functions of a row, and the controller's private method was the only thing that knew this
 * shape.
 */
final class CategoryProjection
{
    /** @return array<string, mixed> */
    public static function detail(object $row): array
    {
        return [
            'id' => (string) $row->id,
            'parent_id' => $row->parent_id === null ? null : (string) $row->parent_id,
            'name_ar' => $row->name_ar,
            'name_en' => $row->name_en,
            'regulatory_class' => $row->regulatory_class,
            'active' => (bool) $row->active,
            'version' => (int) $row->version,
        ];
    }
}
