<?php

declare(strict_types=1);

namespace Drupal\Tests\neo_commerce\Kernel;

use Drupal\commerce_product\Entity\ProductType;
use Drupal\neo_commerce\Plugin\ToolbarItem\Commerce;
use Drupal\neo_toolbar\ToolbarItemElement;
use Drupal\profile\Entity\Profile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * The Commerce toolbar item and its panel.
 */
#[Group('neo_commerce')]
final class CommerceToolbarItemTest extends ToolbarTestBase {

  /**
   * The permissions of a store manager.
   */
  protected const MANAGER = [
    'access commerce_order overview',
    'administer commerce_order',
    'access commerce_product overview',
    'create default commerce_product',
  ];

  /**
   * The item shows to whoever can open the orders or the products.
   */
  public function testAccess(): void {
    $item = $this->item();

    $this->assertFalse($item->access($this->createUser()));
    $this->assertTrue($item->access(
      $this->createUser(['access commerce_order overview'])
    ));
    $this->assertTrue($item->access(
      $this->createUser(['access commerce_product overview'])
    ));
  }

  /**
   * The item links to the Commerce admin and carries the badge.
   */
  public function testItemLinksAndCountsOrders(): void {
    $this->createOrder('completed', 60);
    $this->actAs(self::MANAGER);

    $element = $this->element();

    $this->assertSame(1, $element->getBadge());
    $this->assertNotNull($element->getModal());
  }

  /**
   * Rows for the screens the user can open; Orders has the badge too.
   */
  public function testScreenRows(): void {
    $this->createOrder('completed', 60);
    $this->actAs(['access commerce_order overview']);

    $rows = $this->rows('screens');

    $this->assertSame(['orders'], array_keys($rows));
    $this->assertSame(1, $rows['orders']['#badge']);
  }

  /**
   * One add action per product type the user may create.
   */
  public function testAddActionPerType(): void {
    ProductType::create([
      'id' => 'gift',
      'label' => 'Gift card',
      'variationType' => 'default',
    ])->save();
    $this->actAs([
      ...self::MANAGER,
      'create gift commerce_product',
    ]);

    $titles = array_map(
      fn (array $row) => (string) $row['#title'],
      $this->rows('add')
    );

    $this->assertSame([
      'add_default' => 'Add Default',
      'add_gift' => 'Add Gift card',
    ], $titles);
  }

  /**
   * A single creatable type is just "Add product".
   */
  public function testSingleTypeIsAddProduct(): void {
    $this->actAs(self::MANAGER);

    $rows = $this->rows('add');

    $this->assertSame('Add product', (string) $rows['add_default']['#title']);
  }

  /**
   * The latest placed orders, newest first; drafts are not orders yet.
   */
  public function testRecentOrders(): void {
    $profile = Profile::create([
      'type' => 'customer',
      'address' => [
        'country_code' => 'US',
        'given_name' => 'Jane',
        'family_name' => 'Doe',
      ],
    ]);
    $profile->save();
    $old = $this->createOrder('completed', 7200);
    $new = $this->createOrder('completed', 120, [
      'billing_profile' => $profile,
    ]);
    $this->createOrder('canceled', 30);
    $this->createOrder('draft', NULL);
    $this->actAs(self::MANAGER);

    $recent = $this->panel()['recent'];
    $orders = $recent['#orders'];

    $this->assertSame('neo_commerce_toolbar_orders', $recent['#theme']);
    $this->assertCount(3, $orders);
    $this->assertSame((string) $new->id(), (string) $orders[1]['number']);
    $this->assertSame((string) $old->id(), (string) $orders[2]['number']);
    $this->assertSame('Jane Doe', $orders[1]['customer']);
    $this->assertSame('shopper@example.com', $orders[2]['customer']);
    $this->assertSame('2 minutes ago', (string) $orders[1]['age']);
  }

  /**
   * The list length is the item's to set; 0 drops the list.
   */
  public function testRecentLimit(): void {
    foreach ([300, 200, 100] as $ago) {
      $this->createOrder('completed', $ago);
    }
    $this->actAs(self::MANAGER);

    $this->assertCount(2, $this->panel(['recent' => 2])['recent']['#orders']);
    $this->assertArrayNotHasKey('recent', $this->panel(['recent' => 0]));
  }

  /**
   * No orders, no list.
   */
  public function testNoOrdersNoList(): void {
    $this->actAs(self::MANAGER);

    $this->assertArrayNotHasKey('recent', $this->panel());
  }

  /**
   * An age stays right until its one unit ticks over.
   */
  #[DataProvider('providerAgeMaxAge')]
  public function testAgeMaxAge(int $age, int $expected): void {
    $this->assertSame($expected, Commerce::ageMaxAge($age));
  }

  /**
   * Ages and how long each is shown unchanged.
   */
  public static function providerAgeMaxAge(): array {
    return [
      'seconds hold a minute' => [30, 60],
      'minutes' => [90, 30],
      'hours' => [3700, 3500],
      'days' => [90000, 82800],
    ];
  }

  /**
   * Makes the current user one with these permissions.
   */
  protected function actAs(array $permissions): void {
    $this->container->get('current_user')
      ->setAccount($this->createUser($permissions));
  }

  /**
   * Creates the item.
   */
  protected function item(array $configuration = []): Commerce {
    return $this->container->get('plugin.manager.neo_toolbar_item')
      ->createInstance('commerce', $configuration + [
        'id' => 'commerce',
        'title' => 'Commerce',
        'alignment' => 'vertical',
      ]);
  }

  /**
   * The item's element.
   */
  protected function element(array $configuration = []): ToolbarItemElement {
    return $this->item($configuration)->getElements()[0];
  }

  /**
   * The panel's content.
   */
  protected function panel(array $configuration = []): array {
    return $this->element($configuration)
      ->getModal()
      ->getContent()['#content'];
  }

  /**
   * The rendered rows of one panel section, keyed by row ID.
   */
  protected function rows(string $section): array {
    $rows = [];
    foreach ($this->panel()[$section]['#elements'] ?? [] as $row) {
      $rows[$row['#id']] = $row;
    }
    return $rows;
  }

}
