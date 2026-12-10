<?php
namespace Starbug\Cart\Repository;

use Starbug\Db\DatabaseInterface;

class CartRepository {
  public function __construct(protected DatabaseInterface $db) {
  }

  public function deleteLinesByType($orderId, array $types): void {
    $this->db->query("lines")
      ->condition("lines.orders_id", $orderId)
      ->condition("lines.type", $types)
      ->delete();
  }

  public function setShippingAddress($orderId, ?int $addressId): void {
    $this->db->store("orders", ["id" => $orderId, "shipping_address" => $addressId ?? "NULL"]);
  }
}
