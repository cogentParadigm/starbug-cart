<?php
namespace Starbug\Cart\Service;

use DomainException;
use Starbug\Cart\Cart;
use Starbug\Cart\Repository\CartRepository;
use Starbug\Cart\Repository\ProductLinesRepository;
use Starbug\Cart\Repository\ShippingLinesRepository;
use Starbug\Cart\Repository\TaxLinesRepository;
use Starbug\Files\ImagesInterface;
use Starbug\Price\FormatterInterface;
use Starbug\Products\Pricing\Calculator;
use Starbug\Products\Service\ProductsService;

class CartService {
  public function __construct(
    protected Cart $cart,
    protected ProductLinesRepository $productLines,
    protected CartRepository $orders,
    protected Calculator $calculator,
    protected ProductsService $products,
    protected FormatterInterface $price,
    protected ImagesInterface $images,
    protected ShippingLinesRepository $shippingLines,
    protected TaxLinesRepository $taxLines
  ) {
  }

  public function getItems(bool $withPhotos = false): array {
    $orderId = $this->cart->get("id");
    $lines = $orderId ? $this->productLines->findMany($orderId) : [];
    if ($lines === []) {
      return [];
    }

    $ids = array_values(array_unique(array_column($lines, "product")));
    $products = $this->products->findMany(["id" => $ids], $withPhotos ? ["include" => ["photos"]] : []);
    $fields = array_flip(["sku", "width", "length", "height", "weight"]);
    $details = [];
    foreach ($products as $product) {
      $data = array_intersect_key($product, $fields);
      if ($withPhotos) {
        $data["photos"] = [];
        foreach ($product["photos"] as $photo) {
          $path = $photo["location"]."://".$photo["id"]."_".$photo["filename"];
          $data["photos"][] = (string) $this->images->thumb($path, ["w" => 200, "h" => 200]);
        }
      }
      $details[$product["id"]] = $data;
    }

    $items = [];
    foreach ($lines as $line) {
      if (!isset($details[$line["product"]])) {
        continue;
      }
      $line = array_replace($line, $details[$line["product"]]);
      $line["total"] = $line["total"] ?? $line["price"] * $line["qty"];
      $items[] = $this->formatLine($line);
    }
    return $items;
  }

  public function findItem(int $lineId): ?array {
    $orderId = $this->cart->get("id");
    $line = $orderId ? $this->productLines->findOne($orderId, $lineId) : null;
    if (!$line) {
      return null;
    }

    $product = $this->products->findOne(["id" => $line["product"]]);
    if (!$product) {
      return null;
    }
    $options = $this->productLines->findOptions($line["id"]);

    return ["id" => (int) $line["id"], "qty" => (int) $line["qty"], "product" => $product, "options" => $options];
  }

  public function addItem(array $input): array {
    $product = $this->products->findOne(array_merge(["deleted" => "0"], $input["id"]));
    if (empty($product)) {
      throw new DomainException("The product was not found.");
    }

    $orderId = $this->cart->get("id");
    $lines = $orderId ? $this->productLines->findMany($orderId, ["product" => $product["id"]]) : [];
    $this->cart->init();
    $order = $this->cart->getOrder();
    $quantity = empty($input["qty"]) ? 1 : $input["qty"];
    $options = $input["options"] ?? [];
    $optionsById = $this->mapOptions($product, $options);

    $product["options"] = $options;
    $amounts = $this->calculator->calculate($product, (int) $quantity);
    foreach ($lines as $line) {
      if ($amounts["price"] !== null && $line["price"] !== null && empty($line["options"]) && $options === []) {
        $mergedQuantity = $line["qty"] + $quantity;
        try {
          $merged = $this->calculator->calculate($product, (int) $mergedQuantity);
        } catch (DomainException $error) {
          continue;
        }
        if ($merged["price"] === (int) $line["price"] && $merged["total"] === null) {
          $this->productLines->updateQuantity($line["id"], $mergedQuantity);
          return $line;
        }
      }
    }

    return $this->productLines->insert([
      "orders_id" => $order["id"],
      "type" => "product_lines",
      "product" => $product["id"],
      "description" => $product["name"],
      "price" => $amounts["price"] ?? "NULL",
      "total" => $amounts["total"] ?? "NULL",
      "qty" => $quantity
    ], $optionsById);
  }

  public function updateItem($lineId, int $quantity, array $options): void {
    if ($quantity < 1) {
      throw new DomainException("Invalid quantity.");
    }
    $orderId = $this->cart->get("id");
    if (!$orderId) {
      throw new DomainException("Item not found in cart");
    }

    $line = $this->productLines->findOne($orderId, $lineId);
    if (!$line) {
      throw new DomainException("Item not found in cart");
    }
    $product = $this->products->findOne(["id" => $line["product"]]);
    if (!$product) {
      throw new DomainException("The product was not found.");
    }

    $optionsById = $this->mapOptions($product, $options);
    $product["options"] = $options;
    $amounts = $this->calculator->calculate($product, $quantity);
    $this->productLines->saveConfiguration($line, $quantity, $optionsById, $amounts);
    $this->invalidateShippingAndTax($orderId);
  }

  public function updateItemQuantity($lineId, int $quantity): void {
    $orderId = $this->cart->get("id");
    $line = $this->productLines->findOne($orderId, $lineId);
    if (!$line) {
      throw new DomainException("Item not found in cart");
    }

    $product = $this->products->findOne(["id" => $line["product"]]);
    $product["options"] = $this->productLines->findOptions($line["id"]);
    $amounts = $this->calculator->calculate($product, $quantity);
    $this->productLines->savePricing($line["lines_id"], $quantity, $amounts);
    $this->invalidateShippingAndTax($orderId);
  }

  public function removeItem($lineId): void {
    $orderId = $this->cart->get("id");
    $line = $this->productLines->findOne($orderId, $lineId);
    if (!$line) {
      throw new DomainException("Item not found in cart");
    }

    $this->productLines->delete($line["lines_id"]);
    $this->invalidateShippingAndTax($orderId);
  }

  public function getShipments(): array {
    $orderId = $this->cart->get("id");
    return $orderId ? array_map(fn (array $line) => $this->formatCharge($line), $this->shippingLines->findMany($orderId)) : [];
  }

  public function getTaxes(): array {
    $orderId = $this->cart->get("id");
    return $orderId ? array_map(fn (array $line) => $this->formatCharge($line), $this->taxLines->findMany($orderId)) : [];
  }

  public function saveShipment(array $method, bool $replace = true): array {
    $this->cart->init();
    $orderId = $this->cart->get("id");
    $lines = $replace ? $this->shippingLines->findMany($orderId) : [];
    $line = [
      "orders_id" => $orderId,
      "type" => "shipping_lines",
      "method" => $method["id"],
      "description" => $method["name"],
      "price" => (string) $method["price"],
      "taxable" => $method["taxable"] ?? "0",
      "qty" => 1
    ];
    if ($lines) {
      $line["id"] = $lines[0]["id"];
    }
    return $this->shippingLines->save($line);
  }

  public function saveTax(array $tax): array {
    $this->cart->init();
    $orderId = $this->cart->get("id");
    $lines = $this->taxLines->findMany($orderId);
    $line = [
      "orders_id" => $orderId,
      "type" => "tax_lines",
      "description" => $tax["description"] ?? "Sales Tax",
      "price" => $tax["price"],
      "taxable" => "0",
      "qty" => 1
    ] + $tax;
    if ($lines) {
      $line["id"] = $lines[0]["id"];
    }
    return $this->taxLines->save($line);
  }

  private function formatCharge(array $line): array {
    $line["total"] = $line["price"] * $line["qty"];
    return $this->formatLine($line);
  }

  private function formatLine(array $line): array {
    $line["total_formatted"] = $this->price->format($line["total"]);
    $line["price_formatted"] = $line["price"] === null ? null : $this->price->format($line["price"]);
    return $line;
  }

  private function mapOptions(array $product, array $options): array {
    if ($options === []) {
      return [];
    }
    $definitions = $this->products->findOptions([
      "product_types_id" => $product["type"],
      "slug" => array_keys($options)
    ]);
    $optionIds = array_column($definitions, "id", "slug");
    if (array_diff_key($options, $optionIds)) {
      throw new DomainException("Invalid product options.");
    }
    $mapped = [];
    foreach ($options as $slug => $value) {
      $mapped[$optionIds[$slug]] = $value;
    }
    return $mapped;
  }

  private function invalidateShippingAndTax($orderId): void {
    $this->orders->deleteLinesByType($orderId, ["shipping_lines", "tax_lines"]);
    $this->orders->setShippingAddress($orderId, null);
  }
}
