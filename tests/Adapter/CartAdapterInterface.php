<?php
namespace Starbug\Cart\Tests\Adapter;

interface CartAdapterInterface {
  public function open(): void;

  public function addItem(string $product, int $quantity, array $options): void;

  /** @return array{id: int, description: string, quantity: int} */
  public function assertItemAdded(): array;

  /** @return list<array{id: int, description: string, quantity: int}> */
  public function getItems(): array;

  /** @param array{quantity?: int, options?: array<string, string>} $changes */
  public function updateItem(int $lineId, array $changes): void;

  public function changeQuantity(int $lineId, int $quantity): void;

  /** @return array{id: int, description: string, quantity: int} */
  public function assertItemUpdated(): array;

  public function removeItem(int $lineId): void;

  public function assertItemRemoved(): void;
}
