<?php
namespace Starbug\Cart\Repository;

use DomainException;
use Starbug\Cart\Cart;
use Starbug\Files\ImagesInterface;
use Starbug\Db\DatabaseInterface;
use Starbug\Db\Query\EntityInterface;
use Starbug\Price\FormatterInterface;
use Throwable;

class ProductsRepository {
  public function __construct(
    protected Cart $cart,
    protected EntityInterface $entity,
    protected DatabaseInterface $db,
    protected FormatterInterface $price,
    protected ImagesInterface $images
  ) {
  }
  public function getProducts($conditions = []) {
    $order = $this->cart->getOrder();
    if (empty($order)) {
      return [];
    }
    $lines = $this->db->query("product_lines")
      ->innerJoin("lines")->on("lines.id=product_lines.lines_id")
      ->condition("lines.orders_id", $order["id"])
      ->select("lines.*")
      ->select("product_lines.*");
    $lines->innerJoin("products")->on("products.id=product_lines.product");
    $lines->select(["sku", "width", "length", "height", "weight"], "products");
    if (!empty($conditions)) {
      $lines->conditions($conditions);
    }
    $photos = $lines->query("products_photos")
      ->innerJoin("files")->on("files.id=products_photos.photos_id")
      ->where("products_id=product_lines.product")
      ->select("GROUP_CONCAT(CONCAT(files.location, '://', files.id,'_',files.filename))");
    $lines->addSelection($photos->getQuery(), "photos");
    $lines = $lines->all();
    foreach ($lines as &$line) {
      $options = $this->getLineOptions($line["id"]);
      if ($options !== []) {
        $line["options"] = $options;
      }
      $line["total"] = $line["total"] ?? $line["price"] * $line["qty"];
      $line["total_formatted"] = $this->price->format($line["total"]);
      $line["price_formatted"] = $line["price"] === null ? null : $this->price->format($line["price"]);
      $line["photos"] = empty($line["photos"]) ? [] : explode(",", $line["photos"]);
      foreach ($line["photos"] as $idx => $photo) {
        $line["photos"][$idx] = (string) $this->images->thumb($photo, ["w" => 200, "h" => 200]);
      }
    }
    return $lines;
  }
  public function findOptionIds($typeId, array $slugs): array {
    $definitions = $this->db->query("product_options")
      ->select(["id", "slug"], "product_options")
      ->condition("product_types_id", $typeId)
      ->condition("slug", $slugs)->all();
    return array_column($definitions, "id", "slug");
  }

  public function updateLineQuantity($lineId, $qty): void {
    $this->entity->store("product_lines", ["id" => $lineId, "qty" => $qty]);
  }

  public function insertLine(array $line, array $optionsById): array {
    $this->entity->store("product_lines", $line);
    $line['id'] = $this->db->getInsertId("product_lines");
    foreach ($optionsById as $id => $value) {
      $conditions = ["product_lines_id" => $line["id"], "options_id" => $id];
      $exists = $this->db->query("product_lines_options")->conditions($conditions)->one();
      if ($exists) {
        $this->db->store("product_lines_options", ["id" => $exists["id"], "value" => $value]);
      } else {
        $this->db->store("product_lines_options", $conditions + ["value" => $value]);
      }
    }
    return $line;
  }

  public function saveLineConfiguration(array $line, int $quantity, array $optionsById, array $amounts): void {
    $connection = method_exists($this->db, "getConnection") ? $this->db->getConnection() : $this->db;
    $connection->beginTransaction();
    try {
      $this->db->remove("product_lines_options", ["product_lines_id" => $line["id"]]);
      foreach ($optionsById as $optionId => $value) {
        $this->db->store("product_lines_options", [
          "product_lines_id" => $line["id"],
          "options_id" => $optionId,
          "value" => $value
        ]);
      }
      $this->saveLinePricing($line["lines_id"], $quantity, $amounts);
      if ($this->db->errors()) {
        throw new DomainException("Could not save the cart item.");
      }
      $connection->commit();
    } catch (Throwable $error) {
      $connection->rollBack();
      throw $error;
    }
  }

  public function findLine($orderId, $lineId): array {
    return $this->db->query("product_lines")
      ->innerJoin("lines")->on("lines.id=product_lines.lines_id")
      ->condition("product_lines.id", $lineId)
      ->condition("lines.orders_id", $orderId)
      ->select("product_lines.*")
      ->select(["qty"], "lines")
      ->one() ?: [];
  }

  public function getProductForLine(array $line): array {
    $product = $this->findProduct($line["product"]);
    $product["options"] = $this->getLineOptions($line["id"]);
    return $product;
  }

  public function saveLinePricing($linesId, int $quantity, array $amounts): void {
    $this->db->store("lines", [
      "id" => $linesId,
      "qty" => $quantity,
      "price" => $amounts["price"] ?? "NULL",
      "total" => $amounts["total"] ?? "NULL"
    ]);
  }

  public function deleteLine($linesId): void {
    $this->db->remove("lines", ["id" => $linesId]);
  }

  private function getLineOptions($lineId): array {
    $options = $this->db->query("product_lines_options")
      ->select(["value", "options_id.slug"], "product_lines_options")
      ->condition("product_lines_id", $lineId)->all();
    return array_column($options, "value", "slug");
  }

  public function findProduct($conditions) {
    if (empty($conditions)) {
      return [];
    } elseif (!is_array($conditions)) {
      $conditions = ["id" => $conditions];
    }
    $query = $this->db->query('products')->conditions($conditions);
    return $query->one();
  }
}
