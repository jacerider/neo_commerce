<?php

declare(strict_types=1);

namespace Drupal\neo_commerce\Checkout;

use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\neo_commerce\Form\AjaxFormErrors;

/**
 * Shows validation errors on the single-page checkout after a full submit.
 *
 * The ajax save answers its own errors (CheckoutResponseBuilder). Any
 * other button on the page, a gift card's Apply, Place order when there is
 * no card form, posts the whole page, and core would report the errors
 * only through the messenger, which this page does not print: the shopper
 * saw a red field and no reason. This puts the same inline messages and
 * summary on the page the ajax save would have produced.
 */
final class CheckoutFormErrors implements TrustedCallbackInterface {

  /**
   * {@inheritdoc}
   */
  public static function trustedCallbacks(): array {
    return ['preRender'];
  }

  /**
   * Pre-render callback for the single-page checkout form.
   *
   * @param array $form
   *   The form, as left by validation.
   *
   * @return array
   *   The form with errors wired inline and summarised.
   */
  public static function preRender(array $form): array {
    $errors = AjaxFormErrors::collect($form);
    if (!$errors) {
      return $form;
    }

    $idMap = [];
    AjaxFormErrors::wire($form, $errors, $idMap);

    $summary = array_intersect_key(
      $form['neo_error_summary'] ?? [],
      array_flip(['#type', '#weight', '#attributes'])
    );
    $summary['intro'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => t('Please complete the highlighted fields.'),
      '#attributes' => ['class' => ['form-error-summary__intro']],
      '#weight' => -10,
    ];
    $form['neo_error_summary'] = $summary + AjaxFormErrors::summary(
      $errors,
      $idMap,
      \Drupal::translation()
    );

    // Shown here now. Left queued, they would surface again on whatever
    // page the shopper sees next.
    \Drupal::messenger()->deleteByType(MessengerInterface::TYPE_ERROR);

    return $form;
  }

}
