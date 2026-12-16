<?php

declare(strict_types=1);

namespace Drupal\neo_commerce\Plugin\ToolbarItem;

use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_price\CurrencyFormatter;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Transliteration\TransliterationInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\neo_toolbar\Attribute\ToolbarItem;
use Drupal\neo_toolbar\ToolbarItemBadgeTrait;
use Drupal\neo_toolbar\ToolbarItemCollection;
use Drupal\neo_toolbar\ToolbarItemElement;
use Drupal\neo_toolbar\ToolbarItemLinkTrait;
use Drupal\neo_toolbar\ToolbarItemPluginBase;
use Drupal\neo_toolbar\ToolbarItemRegionTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

/**
 * The store at a glance: where to go, what to add, what just came in.
 *
 * The panel lists the Commerce screens the user can open, an add action per
 * product type, the most recent orders, and then whatever a site places in
 * the item's own region.
 */
#[ToolbarItem(
  id: 'commerce',
  label: new TranslatableMarkup('Commerce'),
  description: new TranslatableMarkup(
    'Orders, products and recent orders in a panel.'
  ),
  region_create: TRUE,
  icon: 'store',
)]
final class Commerce extends ToolbarItemPluginBase {
  use ToolbarItemBadgeTrait;
  use ToolbarItemLinkTrait;
  use ToolbarItemRegionTrait;

  /**
   * The routes of the screens the panel links to, in order, by row ID.
   *
   * A screen whose module is not installed has no route and is left out.
   */
  protected const SCREENS = [
    'orders' => 'entity.commerce_order.collection',
    'products' => 'entity.commerce_product.collection',
    'promotions' => 'entity.commerce_promotion.collection',
    'stores' => 'entity.commerce_store.collection',
  ];

  /**
   * Creates a Commerce toolbar item.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    TransliterationInterface $transliteration,
    EntityTypeManagerInterface $entity_type_manager,
    protected RouteProviderInterface $routeProvider,
    protected DateFormatterInterface $dateFormatter,
    protected CurrencyFormatter $currencyFormatter,
    protected TimeInterface $time,
  ) {
    parent::__construct(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $transliteration
    );
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(
    ContainerInterface $container,
    array $configuration,
    $plugin_id,
    $plugin_definition,
  ) {
    return new self(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('transliteration'),
      $container->get('entity_type.manager'),
      $container->get('router.route_provider'),
      $container->get('date.formatter'),
      $container->get('commerce_price.currency_formatter'),
      $container->get('datetime.time'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return [
      'recent' => 5,
      'badge' => [
        'type' => 'commerce_order_count',
        'settings' => [],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   *
   * The recent orders age by the minute and the badge by its window, so the
   * item renders on its own rather than holding the region's cache to them.
   */
  public function createPlaceholder(): bool {
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  protected function itemAccess(AccountInterface $account) {
    $access = AccessResult::neutral();
    foreach (['orders', 'products'] as $id) {
      $access = $access->orIf($this->screenAccess($id, $account));
    }
    return $access;
  }

  /**
   * {@inheritdoc}
   */
  public function itemForm(
    array $form,
    FormStateInterface $form_state,
    array &$complete_form,
  ): array {
    $form = parent::itemForm($form, $form_state, $complete_form);
    if (empty($complete_form['label']['#default_value'])) {
      $complete_form['label']['#default_value'] = 'Commerce';
    }
    $form['recent'] = [
      '#type' => 'number',
      '#title' => $this->t('Recent orders'),
      '#description' => $this->t(
        'How many of the latest orders the panel lists. 0 lists none.'
      ),
      '#min' => 0,
      '#max' => 20,
      '#default_value' => $this->configuration['recent'],
    ];
    $form['badge'] = $this->badgeForm(
      [],
      $form_state,
      $this->configuration['badge']
    );
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  protected function getElement(): ToolbarItemElement {
    $element = parent::getElement();
    $this->linkProcessElement($element, 'internal:/admin/commerce');
    $this->badgeProcessElement($element);

    $build = [];
    $build['screens'] = $this->screens($element)->toRenderable();
    $add = $this->addActions($element);
    if (!$add->isEmpty()) {
      $build['add'] = $add->toRenderable();
    }
    if ($recent = $this->recentOrders($element)) {
      $build['recent'] = $recent;
    }
    foreach ($this->getRegionElementCollections() as $collection) {
      $build['region'][] = $collection->toRenderable();
    }
    $element->setModal($build, $this->getTitle());
    return $element;
  }

  /**
   * The rows linking to the Commerce screens, the orders with the badge.
   */
  protected function screens(
    ToolbarItemElement $element,
  ): ToolbarItemCollection {
    $collection = new ToolbarItemCollection('horizontal', 'modal');
    $screens = [
      'orders' => [$this->t('Orders'), 'receipt'],
      'products' => [$this->t('Products'), 'box'],
      'promotions' => [$this->t('Promotions'), 'percent'],
      'stores' => [$this->t('Stores'), 'store'],
    ];
    foreach (self::SCREENS as $id => $route) {
      if (!$this->routeExists($route)) {
        continue;
      }
      [$label, $icon] = $screens[$id];
      $row = new ToolbarItemElement($id, $label, 'horizontal');
      $row->setIcon($icon);
      $row->setAccess($this->screenAccess($id));
      $this->linkProcessElement($row, Url::fromRoute($route));
      if ($id === 'orders') {
        $this->badgeProcessElement($row);
      }
      $collection->add($row);
    }
    $element->addCacheableDependency($collection);
    return $collection;
  }

  /**
   * An add action per product type the user can create.
   *
   * With a single type the action is just "Add product".
   */
  protected function addActions(
    ToolbarItemElement $element,
  ): ToolbarItemCollection {
    $collection = new ToolbarItemCollection('horizontal', 'modal');
    $types = $this->entityTypeManager
      ->getStorage('commerce_product_type')
      ->loadMultiple();
    $element->addCacheTags(['config:commerce_product_type_list']);
    $handler = $this->entityTypeManager
      ->getAccessControlHandler('commerce_product');
    $rows = [];
    foreach ($types as $type) {
      $access = $handler->createAccess($type->id(), NULL, [], TRUE);
      $element->addCacheableDependency($access);
      if (!$access->isAllowed()) {
        continue;
      }
      $row = new ToolbarItemElement(
        'add_' . $type->id(),
        (string) $this->t('Add @type', ['@type' => $type->label()]),
        'horizontal'
      );
      $row->setIcon('plus');
      $this->linkProcessElement($row, Url::fromRoute(
        'entity.commerce_product.add_form',
        ['commerce_product_type' => $type->id()]
      ));
      $rows[] = $row;
    }
    if (count($rows) === 1) {
      $rows[0]->setTitle($this->t('Add product'));
    }
    foreach ($rows as $row) {
      $collection->add($row);
    }
    return $collection;
  }

  /**
   * The latest orders, newest first, with a link to them all.
   *
   * @return array
   *   A render array, or an empty array when there is nothing to list.
   */
  protected function recentOrders(ToolbarItemElement $element): array {
    $limit = (int) $this->configuration['recent'];
    $access = $this->screenAccess('orders');
    $element->addCacheableDependency($access);
    if ($limit < 1 || !$access->isAllowed()) {
      return [];
    }
    $element->addCacheTags(['commerce_order_list']);
    $storage = $this->entityTypeManager->getStorage('commerce_order');
    $ids = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('state', 'draft', '<>')
      ->exists('placed')
      ->sort('placed', 'DESC')
      ->sort('order_id', 'DESC')
      ->range(0, $limit)
      ->execute();
    $now = $this->time->getCurrentTime();
    $orders = [];
    foreach ($storage->loadMultiple($ids) as $order) {
      assert($order instanceof OrderInterface);
      $access = $order->access('view', NULL, TRUE);
      $element->addCacheableDependency($access);
      if (!$access->isAllowed()) {
        continue;
      }
      $placed = (int) $order->getPlacedTime();
      $orders[] = [
        'number' => $order->getOrderNumber() ?: $order->id(),
        'customer' => $this->customer($order),
        'total' => $this->total($order),
        'age' => $this->t('@time ago', [
          '@time' => $this->dateFormatter->formatDiff($placed, $now, [
            'granularity' => 1,
          ]),
        ]),
        'url' => $order->toUrl()->toString(),
      ];
      $element->mergeCacheMaxAge(self::ageMaxAge($now - $placed));
    }
    if (!$orders) {
      return [];
    }
    return [
      '#theme' => 'neo_commerce_toolbar_orders',
      '#title' => $this->t('Recent orders'),
      '#orders' => $orders,
      '#all_url' => Url::fromRoute('entity.commerce_order.collection')
        ->toString(),
      '#all_label' => $this->t('View all orders'),
    ];
  }

  /**
   * How long an age shown at one unit of granularity stays right.
   *
   * "5 minutes" is right until the sixth minute starts; anything under a
   * minute is held for a minute rather than counting seconds.
   *
   * @param int $age
   *   The age in seconds.
   *
   * @return int
   *   Seconds until the shown age changes.
   */
  public static function ageMaxAge(int $age): int {
    $unit = 60;
    foreach ([86400, 3600] as $candidate) {
      if ($age >= $candidate) {
        $unit = $candidate;
        break;
      }
    }
    if ($age < 60) {
      return 60;
    }
    return $unit - ($age % $unit);
  }

  /**
   * The customer's name from the billing address, else the order email.
   */
  protected function customer(OrderInterface $order): string {
    $profile = $order->getBillingProfile();
    if ($profile && $profile->hasField('address')) {
      $address = $profile->get('address')->first();
      if ($address) {
        $name = trim(implode(' ', [
          $address->getGivenName(),
          $address->getFamilyName(),
        ]));
        if ($name !== '') {
          return $name;
        }
      }
    }
    return (string) ($order->getEmail() ?: $this->t('Guest'));
  }

  /**
   * The order total, formatted in its currency.
   */
  protected function total(OrderInterface $order): string {
    $price = $order->getTotalPrice();
    if (!$price) {
      return '';
    }
    return $this->currencyFormatter->format(
      $price->getNumber(),
      $price->getCurrencyCode()
    );
  }

  /**
   * Whether the user can open one of the Commerce screens.
   *
   * @param string $id
   *   The screen's key in self::SCREENS.
   * @param \Drupal\Core\Session\AccountInterface|null $account
   *   The user, or NULL for the current user.
   */
  protected function screenAccess(
    string $id,
    ?AccountInterface $account = NULL,
  ): AccessResultInterface {
    $route = self::SCREENS[$id];
    if (!$this->routeExists($route)) {
      return AccessResult::neutral();
    }
    return Url::fromRoute($route)->access($account, TRUE);
  }

  /**
   * Whether a route is defined.
   */
  protected function routeExists(string $route): bool {
    try {
      $this->routeProvider->getRouteByName($route);
      return TRUE;
    }
    catch (RouteNotFoundException) {
      return FALSE;
    }
  }

}
