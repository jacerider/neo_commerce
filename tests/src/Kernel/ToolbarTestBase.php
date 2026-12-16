<?php

declare(strict_types=1);

namespace Drupal\Tests\neo_commerce\Kernel;

use Drupal\commerce_order\Entity\Order;
use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\Tests\commerce_cart\Kernel\CartKernelTestBase;

/**
 * Sets up Commerce orders alongside neo_toolbar.
 */
abstract class ToolbarTestBase extends CartKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'token',
    'linkit',
    'neo',
    'neo_build',
    'neo_color',
    'neo_icon',
    'neo_settings',
    'neo_modal',
    'neo_tooltip',
    'neo_alchemist',
    'file',
    'image',
    'neo_image',
    'neo_toolbar',
    'neo_commerce',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['neo_modal']);
    // The first user is the super user; take that ID out of play.
    $this->createUser();
  }

  /**
   * Creates an order placed some time ago.
   *
   * @param string $state
   *   The order state.
   * @param int|null $ago
   *   Seconds since the order was placed, or NULL for an unplaced order.
   * @param array $values
   *   More values for the order.
   */
  protected function createOrder(
    string $state,
    ?int $ago,
    array $values = [],
  ): OrderInterface {
    $now = $this->container->get('datetime.time')->getCurrentTime();
    $order = Order::create($values + [
      'type' => 'default',
      'store_id' => $this->store->id(),
      'state' => $state,
      'mail' => 'shopper@example.com',
      'placed' => $ago === NULL ? NULL : $now - $ago,
    ]);
    $order->save();
    return $order;
  }

}
