<?php

/**
 * Writes the session inventory the admin web decoder is tested against.
 *
 *     php tests/Support/export_session_inventory.php > ../admin-web/src/test/adminSessionInventory.json
 *
 * The frontend test feeds every id in that file through the session decoder, so an operation the API can
 * put in a session is never a surprise to the panel. `AdminSessionInventoryTest` fails when the committed
 * file and `AdminIdentity::sessionInventory()` disagree, which is what makes regenerating it part of
 * adding an operation rather than something to remember.
 */
use App\Identity\AdminIdentity;

require __DIR__.'/../../vendor/autoload.php';

echo json_encode(AdminIdentity::sessionInventory(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
