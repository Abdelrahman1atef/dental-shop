<?php

namespace App\Catalog;

use Illuminate\Support\Carbon;

/**
 * F14-API-023: a catalog evidence document as a reader sees it.
 *
 * Moved out of `CatalogEvidenceController` for the read inventory: the controller keeps the check that the row is the
 * evidence type it serves, and this keeps the shape, so the exporter can pin the body without reaching into a
 * controller.
 */
final class CatalogEvidenceProjection
{
    /** @return array<string, mixed> */
    public static function detail(object $row): array
    {
        return [
            'id' => (string) $row->id,
            'mime_type' => $row->mime_type,
            'byte_size' => (string) $row->byte_size,
            'document_type' => $row->document_type,
            'original_name' => $row->original_name,
            'created_at' => Carbon::parse($row->created_at)->toISOString(),
        ];
    }
}
