<?php

declare(strict_types=1);

namespace Drupal\neo_commerce\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hooks for the Commerce toolbar item.
 */
class ToolbarHooks {

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'neo_commerce_toolbar_orders' => [
        'variables' => [
          'title' => NULL,
          'orders' => [],
          'all_url' => NULL,
          'all_label' => NULL,
        ],
      ],
    ];
  }

}
