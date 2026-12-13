<?php

namespace App\Orders;

/**
 * The approved `Order` DTO is `AdminOrder` without `customer_id`: the buyer is
 * the customer, so telling them their own id adds nothing, and the admin row is
 * the one place the shape is defined.
 */
final class CustomerOrderProjection
{
    public static function order(object $row): array
    {
        $order = AdminOrderProjection::order($row);
        unset($order['customer_id']);

        return $order;
    }

    public static function etag(object $row): string
    {
        return AdminOrderProjection::etag($row);
    }
}
