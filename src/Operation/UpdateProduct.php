<?php
namespace Starbug\Cart\Operation;

use DomainException;
use Starbug\Bundle\BundleInterface;
use Starbug\Cart\Service\CartService;
use Starbug\Operation\Operation;

class UpdateProduct extends Operation {
  private int $lineId;

  public function __construct(private CartService $cart) {
  }

  public function configure($options = []) {
    $this->lineId = (int) $options["lineId"];
  }

  public function handle(array $data, BundleInterface $state): BundleInterface {
    $quantity = filter_var($data["qty"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
    $options = $data["options"] ?? [];
    try {
      if ($quantity === false) {
        throw new DomainException("Enter a valid quantity.");
      }
      if (!is_array($options) || array_filter($options, static fn ($value) => !is_string($value))) {
        throw new DomainException("Invalid product options.");
      }
      $this->cart->updateProduct($this->lineId, $quantity, $options);
    } catch (DomainException $error) {
      $state->set("global", "cart", $error->getMessage());
    }
    return $state;
  }
}
