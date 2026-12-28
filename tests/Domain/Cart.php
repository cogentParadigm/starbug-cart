<?php
namespace Starbug\Cart\Tests\Domain;

use PHPUnit\Framework\Assert;
use Starbug\Cart\Tests\Adapter\CartAdapterInterface;

class Cart {
  public function __construct(private CartAdapterInterface $adapter) {
  }

  public function open(): void {
    $this->adapter->open();
  }

  public function addItem(string $product, int $quantity, array $options = []): array {
    $this->adapter->addItem($product, $quantity, $options);
    return $this->assertItemAdded();
  }

  public function addItemAndMatch(string $product, int $quantity, array $options, array $expected): array {
    $item = $this->addItem($product, $quantity, $options);
    foreach ($expected as $field => $value) {
      Assert::assertArrayHasKey($field, $item, "Cart item is missing $field.");
      Assert::assertSame($value, $item[$field], "Unexpected $field on the added cart item.");
    }
    return $item;
  }

  public function assertItemAdded(): array {
    return $this->adapter->assertItemAdded();
  }

  public function updateItem(int $lineId, array $changes): array {
    $this->adapter->updateItem($lineId, $changes);
    return $this->assertItemUpdated($lineId);
  }

  public function changeQuantity(int $lineId, int $quantity): array {
    $this->adapter->changeQuantity($lineId, $quantity);
    $item = $this->assertItemUpdated($lineId);
    Assert::assertSame($quantity, $item["quantity"], "Unexpected quantity for cart line $lineId.");
    return $item;
  }

  public function assertItemUpdated(int $lineId): array {
    $item = $this->adapter->assertItemUpdated();
    Assert::assertSame($lineId, $item["id"], "Expected cart line $lineId to be updated in place.");
    return $item;
  }

  public function removeItem(int $lineId): void {
    $this->adapter->removeItem($lineId);
    $this->assertItemRemoved();
  }

  public function assertItemRemoved(): void {
    $this->adapter->assertItemRemoved();
  }

  public function assertItemQuantity(int $lineId, int $quantity): void {
    $quantities = array_column($this->adapter->getItems(), "quantity", "id");
    Assert::assertArrayHasKey($lineId, $quantities, "Cart line $lineId was not found.");
    Assert::assertSame($quantity, $quantities[$lineId], "Unexpected quantity for cart line $lineId.");
  }

  public function assertEmpty(): void {
    Assert::assertSame([], $this->adapter->getItems(), "Expected an empty cart.");
  }
}
