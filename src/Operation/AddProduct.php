<?php
namespace Starbug\Cart\Operation;

use DomainException;
use Starbug\Db\DatabaseInterface;
use Starbug\Bundle\BundleInterface;
use Starbug\Cart\Service\CartService;
use Starbug\Db\Operation\Save;

class AddProduct extends Save {
  protected $model = "products";
  protected $line;
  public function __construct(
    DatabaseInterface $db,
    protected CartService $cartService
  ) {
    parent::__construct($db);
  }
  public function handle(array $data, BundleInterface $state): BundleInterface {
    try {
      $this->line = $this->cartService->addProduct($data);
    } catch (DomainException $error) {
      $this->line = [];
      $this->db->error($error->getMessage(), "global", "products");
    }
    return $this->getErrorState($state);
  }
  public function getLine() {
    return $this->line;
  }
}
