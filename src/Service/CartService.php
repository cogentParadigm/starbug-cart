<?php
namespace Starbug\Cart\Service;

use DomainException;
use Starbug\Cart\Cart;
use Starbug\Cart\Repository\CartRepository;
use Starbug\Cart\Repository\ProductsRepository;
use Starbug\Products\Pricing\Calculator;

class CartService {
  public function __construct(
    protected Cart $cart,
    protected ProductsRepository $products,
    protected CartRepository $orders,
    protected Calculator $calculator
  ) {
  }

  public function findItem(int $lineId): ?array {
    $orderId = $this->cart->get("id");
    $line = $orderId ? $this->products->findLine($orderId, $lineId) : [];
    if (!$line) {
      return null;
    }

    $product = $this->products->getProductForLine($line);
    if (empty($product["id"])) {
      return null;
    }
    $options = $product["options"];
    unset($product["options"]);

    return ["id" => (int) $line["id"], "qty" => (int) $line["qty"], "product" => $product, "options" => $options];
  }

  public function addProduct(array $input): array {
    $product = $this->products->findProduct(array_merge(["deleted" => "0"], $input["id"]));
    if (empty($product)) {
      throw new DomainException("The product was not found.");
    }

    $lines = $this->products->getProducts(["product" => $product["id"]]);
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
          $this->products->updateLineQuantity($line["id"], $mergedQuantity);
          return $line;
        }
      }
    }

    return $this->products->insertLine([
      "orders_id" => $order["id"],
      "type" => "product_lines",
      "product" => $product["id"],
      "description" => $product["name"],
      "price" => $amounts["price"] ?? "NULL",
      "total" => $amounts["total"] ?? "NULL",
      "qty" => $quantity
    ], $optionsById);
  }

  public function updateProduct($lineId, int $quantity, array $options): void {
    if ($quantity < 1) {
      throw new DomainException("Invalid quantity.");
    }
    $orderId = $this->cart->get("id");
    if (!$orderId) {
      throw new DomainException("Item not found in cart");
    }

    $line = $this->products->findLine($orderId, $lineId);
    if (!$line) {
      throw new DomainException("Item not found in cart");
    }
    $product = $this->products->findProduct($line["product"]);
    if (!$product) {
      throw new DomainException("The product was not found.");
    }

    $optionsById = $this->mapOptions($product, $options);
    $product["options"] = $options;
    $amounts = $this->calculator->calculate($product, $quantity);
    $this->products->saveLineConfiguration($line, $quantity, $optionsById, $amounts);
    $this->invalidateShippingAndTax($orderId);
  }

  public function updateQuantity($lineId, int $quantity): void {
    $orderId = $this->cart->get("id");
    $line = $this->products->findLine($orderId, $lineId);
    if (!$line) {
      throw new DomainException("Item not found in cart");
    }

    $product = $this->products->getProductForLine($line);
    $amounts = $this->calculator->calculate($product, $quantity);
    $this->products->saveLinePricing($line["lines_id"], $quantity, $amounts);
    $this->invalidateShippingAndTax($orderId);
  }

  public function removeProduct($lineId): void {
    $orderId = $this->cart->get("id");
    $line = $this->products->findLine($orderId, $lineId);
    if (!$line) {
      throw new DomainException("Item not found in cart");
    }

    $this->products->deleteLine($line["lines_id"]);
    $this->invalidateShippingAndTax($orderId);
  }

  private function mapOptions(array $product, array $options): array {
    if ($options === []) {
      return [];
    }
    $optionIds = $this->products->findOptionIds($product["type"], array_keys($options));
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
