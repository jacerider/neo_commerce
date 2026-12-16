<?php

declare(strict_types=1);

namespace Drupal\neo_commerce\Plugin\ToolbarBadge;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Query\QueryAggregateInterface;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\neo_toolbar\Attribute\ToolbarBadge;
use Drupal\neo_toolbar\ToolbarBadgePluginBase;
use Drupal\neo_toolbar\ToolbarItemElement;
use Drupal\state_machine\WorkflowManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Counts the orders placed recently, in chosen states.
 *
 * The count is not access checked: it is a number, and the item it sits on
 * decides who sees it.
 */
#[ToolbarBadge(
  id: 'commerce_order_count',
  label: new TranslatableMarkup('Commerce orders'),
  description: new TranslatableMarkup(
    'Counts the orders placed recently, in chosen states.'
  ),
)]
final class OrderCount extends ToolbarBadgePluginBase implements ContainerFactoryPluginInterface {

  /**
   * The states counted when none are chosen are all but these.
   */
  public const UNCOUNTED_STATES = ['draft', 'canceled'];

  /**
   * Creates an order count badge.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected TimeInterface $time,
    protected WorkflowManagerInterface $workflowManager,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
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
      $container->get('entity_type.manager'),
      $container->get('datetime.time'),
      $container->get('plugin.manager.workflow'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return [
      'states' => [],
      'window' => 24,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getBadge(ToolbarItemElement $element): string|int|null {
    $this->addCacheTags(['commerce_order_list']);
    $count = (int) $this->query()->count()->execute();
    if (!$count) {
      return NULL;
    }
    // The count drops when its oldest order leaves the window, with no order
    // saved to clear the cache, so the badge lasts until then.
    if ($window = $this->windowSeconds()) {
      $oldest = $this->query(TRUE)
        ->aggregate('placed', 'MIN')
        ->execute();
      $leaves = (int) $oldest[0]['placed_min'] + $window;
      $this->mergeCacheMaxAge(
        max(1, $leaves - $this->time->getCurrentTime())
      );
    }
    return $count;
  }

  /**
   * Builds the query for the counted orders.
   *
   * @param bool $aggregate
   *   Whether to build an aggregate query.
   */
  protected function query(
    bool $aggregate = FALSE,
  ): QueryInterface|QueryAggregateInterface {
    $storage = $this->entityTypeManager->getStorage('commerce_order');
    $query = $aggregate ? $storage->getAggregateQuery() : $storage->getQuery();
    $query->accessCheck(FALSE);
    $states = array_values(array_filter($this->configuration['states']));
    if ($states) {
      $query->condition('state', $states, 'IN');
    }
    else {
      $query->condition('state', self::UNCOUNTED_STATES, 'NOT IN');
    }
    if ($window = $this->windowSeconds()) {
      $since = $this->time->getCurrentTime() - $window;
      $query->condition('placed', $since, '>=');
    }
    return $query;
  }

  /**
   * The window in seconds, or 0 to count every order.
   */
  protected function windowSeconds(): int {
    return max(0, (int) $this->configuration['window']) * 3600;
  }

  /**
   * {@inheritdoc}
   */
  protected function badgeForm(
    array $form,
    FormStateInterface $form_state,
    array &$complete_form,
  ): array {
    $form['states'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('States'),
      '#description' => $this->t(
        'Count orders in these states. With none chosen, every state but draft and canceled.'
      ),
      '#options' => $this->stateOptions(),
      '#default_value' => $this->configuration['states'],
    ];
    $form['window'] = [
      '#type' => 'number',
      '#title' => $this->t('Placed within'),
      '#description' => $this->t(
        'Only count orders placed in the last this many hours. 0 counts every order.'
      ),
      '#field_suffix' => $this->t('hours'),
      '#min' => 0,
      '#default_value' => $this->configuration['window'],
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * A toolbar item saves its badge's form values as they stand after
   * validation and never submits the badge, so they are cleaned here.
   */
  protected function badgeValidate(
    array $form,
    FormStateInterface $form_state,
  ): void {
    $states = array_filter((array) $form_state->getValue('states'));
    $form_state->setValue('states', array_values($states));
    $form_state->setValue('window', (int) $form_state->getValue('window'));
  }

  /**
   * The states of every order type's workflow.
   *
   * @return array<string, string>
   *   State labels keyed by state ID.
   */
  protected function stateOptions(): array {
    $options = [];
    /** @var \Drupal\commerce_order\Entity\OrderTypeInterface[] $types */
    $types = $this->entityTypeManager->getStorage('commerce_order_type')
      ->loadMultiple();
    foreach ($types as $type) {
      $workflow = $this->workflowManager
        ->createInstance($type->getWorkflowId());
      foreach ($workflow->getStates() as $id => $state) {
        $options[$id] = (string) $state->getLabel();
      }
    }
    return $options;
  }

}
