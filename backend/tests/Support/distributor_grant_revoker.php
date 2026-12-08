<?php

if (getenv('APP_ENV') !== 'testing' || getenv('DENTAL_MYSQL_TEST') !== '1'
    || getenv('DENTAL_MYSQL_TEST_PORT') === false) {
    throw new RuntimeException('Grant revocation worker requires the isolated MySQL test profile.');
}

[$script, $assignmentId, $ownerId, $started] = $argv;
$marker = fopen($started, 'c');
if ($marker === false) {
    throw new RuntimeException('Unable to open the synthetic revocation marker.');
}
fwrite($marker, 'started');
fclose($marker);
$connection = new PDO('mysql:host=127.0.0.1;port='.(int) getenv('DENTAL_MYSQL_TEST_PORT').';dbname=dental_shop_test',
    'dental_test', 'synthetic-local-test', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$statement = $connection->prepare('UPDATE admin_role_assignments SET revoked_at = UTC_TIMESTAMP(6), revoked_by = ?, updated_at = UTC_TIMESTAMP(6) WHERE id = ? AND revoked_at IS NULL');
$statement->execute([$ownerId, $assignmentId]);
echo json_encode(['updated' => $statement->rowCount()], JSON_THROW_ON_ERROR);
