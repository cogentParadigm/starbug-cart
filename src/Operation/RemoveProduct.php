<?php
namespace Starbug\Cart\Operation;

use DomainException;
use Starbug\Db\DatabaseInterface;
use Starbug\Bundle\BundleInterface;
use Starbug\Cart\Service\CartService;
use Starbug\Db\Operation\Save;

class RemoveProduct extends Save {
  protected $model = "product_lines";
  protected $line;
  public function __construct(
    DatabaseInterface $db,
    protected CartService $cartService
  ) {
    parent::__construct($db);
  }
  public function handle(array $data, BundleInterface $state): BundleInterface {
    try {
      $this->cartService->removeProduct($data["id"]);
    } catch (DomainException $error) {
      $this->db->error($error->getMessage(), "global", "product_lines");
    }
    return $this->getErrorState($state);
  }
}
