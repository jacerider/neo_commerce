<?php

declare(strict_types=1);

namespace Drupal\Tests\neo_commerce\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\neo_commerce\Plugin\ToolbarBadge\OrderCount;
use Drupal\neo_toolbar\ToolbarItemElement;
use PHPUnit\Framework\Attributes\Group;

/**
 * The order count badge.
 */
#[Group('neo_commerce')]
final class OrderCountBadgeTest extends ToolbarTestBase {

  /**
   * By default: every placed state but canceled, in the last 24 hours.
   */
  public function testDefaultCountsRecentPlacedOrders(): void {
    $this->createOrder('completed', 3600);
    $this->createOrder('completed', 30 * 3600);
    $this->createOrder('canceled', 3600);
    $this->createOrder('draft', NULL);

    $this->assertSame(1, $this->badge()->getBadge($this->element()));
  }

  /**
   * A window of 0 counts every order, however old.
   */
  public function testNoWindowCountsEveryOrder(): void {
    $this->createOrder('completed', 3600);
    $this->createOrder('completed', 300 * 86400);

    $badge = $this->badge(['window' => 0]);

    $this->assertSame(2, $badge->getBadge($this->element()));
    $this->assertSame(-1, $badge->getCacheMaxAge());
  }

  /**
   * Chosen states replace the default set.
   */
  public function testChosenStates(): void {
    $this->createOrder('completed', 3600);
    $this->createOrder('canceled', 3600);

    $badge = $this->badge(['states' => ['canceled']]);

    $this->assertSame(1, $badge->getBadge($this->element()));
  }

  /**
   * No orders is no badge, rather than a 0.
   */
  public function testNothingCountedIsNoBadge(): void {
    $this->createOrder('completed', 30 * 3600);

    $badge = $this->badge();

    $this->assertNull($badge->getBadge($this->element()));
    $this->assertContains('commerce_order_list', $badge->getCacheTags());
  }

  /**
   * The badge lasts until its oldest order leaves the window.
   */
  public function testCachedUntilTheOldestOrderLeaves(): void {
    $this->createOrder('completed', 3600);
    $this->createOrder('completed', 5 * 3600);

    $badge = $this->badge();
    $badge->getBadge($this->element());

    $this->assertEqualsWithDelta(19 * 3600, $badge->getCacheMaxAge(), 5);
  }

  /**
   * The form's checkboxes and number are stored as a list and an integer.
   *
   * The toolbar item saves badge values as validation leaves them.
   */
  public function testFormValuesAreCleanedOnValidate(): void {
    $form = [];
    $formState = (new FormState())->setValues([
      'states' => ['draft' => 0, 'completed' => 'completed', 'canceled' => 0],
      'window' => '12',
    ]);

    $this->badge()->validateConfigurationForm($form, $formState);

    $this->assertSame(['completed'], $formState->getValue('states'));
    $this->assertSame(12, $formState->getValue('window'));
  }

  /**
   * Creates the badge.
   */
  protected function badge(array $settings = []): OrderCount {
    return $this->container->get('plugin.manager.neo_toolbar_badge')
      ->createInstance('commerce_order_count', $settings);
  }

  /**
   * An element for the badge to sit on.
   */
  protected function element(): ToolbarItemElement {
    return new ToolbarItemElement('test', 'Test', 'horizontal');
  }

}
