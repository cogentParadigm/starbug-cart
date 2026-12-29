<?php
namespace Starbug\Cart\Tests\Adapter;

interface CartAdapterInterface {
  public function open(): void;

  public function addItem(string $product, int $quantity, array $options): void;

  /**
   * Verify the last add and return the affected line.
   *
   * @return array{id: int, description: string, quantity: int}
   */
  public function assertItemAdded(): array;

  /**
   * Return the visible cart items.
   *
   * @return list<array{id: int, description: string, quantity: int}>
   */
  public function getItems(): array;

  /**
   * Update the quantity or options on an existing line.
   *
   * @param array{quantity?: int, options?: array<string, string>} $changes
   */
  public function updateItem(int $lineId, array $changes): void;

  public function changeQuantity(int $lineId, int $quantity): void;

  /**
   * Verify the last update and return the affected line.
   *
   * @return array{id: int, description: string, quantity: int}
   */
  public function assertItemUpdated(): array;

  public function removeItem(int $lineId): void;

  public function assertItemRemoved(): void;
}
