<?php
namespace Starbug\Cart\Repository;

use Starbug\Db\DatabaseInterface;
use Starbug\Db\Query\EntityInterface;

class TaxLinesRepository {
  public function __construct(protected EntityInterface $entity, protected DatabaseInterface $db) {
  }

  public function findMany($orderId, array $criteria = []): array {
    return $this->db->query("tax_lines")
      ->innerJoin("lines")->on("lines.id=tax_lines.lines_id")
      ->condition("lines.orders_id", $orderId)
      ->select("lines.*")
      ->select("tax_lines.*")
      ->conditions($criteria)
      ->all();
  }

  public function save(array $line): array {
    $this->entity->store("tax_lines", $line);
    if (empty($line["id"])) {
      $line["id"] = $this->db->getInsertId("tax_lines");
    }
    return $line;
  }
}
