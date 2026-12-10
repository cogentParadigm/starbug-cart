<?php
namespace Starbug\Cart\Operation;

use DomainException;
use Starbug\Db\DatabaseInterface;
use Starbug\Bundle\BundleInterface;
use Starbug\Cart\Cart;
use Starbug\Db\Operation\Save;
use Starbug\Products\Pricing\Calculator;

class UpdateQty extends Save {
  protected $model = "product_lines";
  protected $line;
  public function __construct(
    DatabaseInterface $db,
    protected Cart $cart,
    protected Calculator $calculator
  ) {
    parent::__construct($db);
  }
  public function handle(array $data, BundleInterface $state): BundleInterface {
    if (!is_numeric($data["qty"]) || $data["qty"] < 1) {
      $this->db->error("Invalid quantity", "global", "product_lines");
      return $this->getErrorState($state);
    }
    $line = $this->db->query("product_lines")
      ->innerJoin("lines")->on("lines.id=product_lines.lines_id")
      ->condition("product_lines.id", $data["id"])
      ->condition("lines.orders_id", $this->cart->get("id"))
      ->select("product_lines.*")
      ->one();
    if (!empty($line)) {
      $product = $this->db->query("products")->condition("id", $line["product"])->one();
      $options = $this->db->query("product_lines_options")
        ->select(["value", "options_id.slug"], "product_lines_options")
        ->condition("product_lines_id", $line["id"])->all();
      $product["options"] = array_column($options, "value", "slug");
      $quantity = (int) $data["qty"];
      try {
        $amounts = $this->calculator->calculate($product, $quantity);
      } catch (DomainException $error) {
        $this->db->error($error->getMessage(), "global", "product_lines");
        return $this->getErrorState($state);
      }
      $this->db->store("lines", [
        "id" => $line["lines_id"],
        "qty" => $quantity,
        "price" => $amounts["price"] ?? "NULL",
        "total" => $amounts["total"] ?? "NULL"
      ]);
      $this->db->query("lines")
        ->condition("lines.orders_id", $this->cart->get("id"))
        ->condition("lines.type", ["shipping_lines", "tax_lines"])
        ->delete();
      $this->db->store("orders", ["id" => $this->cart->get("id"), "shipping_address" => "NULL"]);
    } else {
      $this->db->error("Item not found in cart", "global", "product_lines");
    }
    return $this->getErrorState($state);
  }
}
