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

  private function invalidateShippingAndTax($orderId): void {
    $this->orders->deleteLinesByType($orderId, ["shipping_lines", "tax_lines"]);
    $this->orders->setShippingAddress($orderId, null);
  }
}
