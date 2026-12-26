<?php
namespace Starbug\Cart\Repository;

use Starbug\Db\DatabaseInterface;
use Starbug\Db\Query\EntityInterface;

class ShippingLinesRepository {
  public function __construct(protected EntityInterface $entity, protected DatabaseInterface $db) {
  }

  public function findMany($orderId, array $criteria = []): array {
    return $this->db->query("shipping_lines")
      ->innerJoin("lines")->on("lines.id=shipping_lines.lines_id")
      ->condition("lines.orders_id", $orderId)
      ->select("lines.*")
      ->select("shipping_lines.*")
      ->conditions($criteria)
      ->all();
  }

  public function save(array $line): array {
    $this->entity->store("shipping_lines", $line);
    if (empty($line["id"])) {
      $line["id"] = $this->db->getInsertId("shipping_lines");
    }
    return $line;
  }
}
