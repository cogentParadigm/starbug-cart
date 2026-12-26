<?php
namespace Starbug\Cart\Operation;

use DomainException;
use Starbug\Db\DatabaseInterface;
use Starbug\Bundle\BundleInterface;
use Starbug\Cart\Service\CartService;
use Starbug\Db\Operation\Save;

class UpdateQty extends Save {
  protected $model = "product_lines";
  protected $line;
  public function __construct(
    DatabaseInterface $db,
    protected CartService $cartService
  ) {
    parent::__construct($db);
  }
  public function handle(array $data, BundleInterface $state): BundleInterface {
    if (!is_numeric($data["qty"]) || $data["qty"] < 1) {
      $this->db->error("Invalid quantity", "global", "product_lines");
      return $this->getErrorState($state);
    }
    try {
      $this->cartService->updateItemQuantity($data["id"], (int) $data["qty"]);
    } catch (DomainException $error) {
      $this->db->error($error->getMessage(), "global", "product_lines");
    }
    return $this->getErrorState($state);
  }
}
