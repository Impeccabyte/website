<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site\Hook;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\impeccabyte_site\Rates;

/**
 * Small changes to the forms editors use, and to what search engines read.
 */
final class SiteHooks {

  use StringTranslationTrait;

  /**
   * The parts of the service form, in the order of the page.
   */
  private const SERVICE = [
    'top' => ['Top of the page', ['heading', 'lead', 'link', 'layout', 'background', 'art', 'caption']],
    'pricing' => ['Price', ['price', 'price_note', 'price_details', 'price_full', 'extras', 'receipt_note']],
    'receipt' => ['What they get and what to have ready', ['includes', 'needs']],
    'band' => ['Color band', ['band_background', 'band_heading', 'band_lead', 'band_points']],
    'more' => ['Questions and related services', ['questions', 'services']],
    'lists' => ['How other pages show this service', ['summary', 'art_small', 'art_wide']],
    'closing' => ['End of the page, when it differs from the usual', ['closing_heading', 'links']],
  ];

  /**
   * The parts of the guide form.
   */
  private const GUIDE = [
    'top' => ['Top of the page', ['summary', 'topic', 'kind', 'author', 'art', 'background', 'photo', 'scene']],
    'text' => ['The guide', ['takeaways', 'parts', 'questions', 'minutes']],
    'check' => ['Sources and check', ['needs_check', 'sources', 'checked_by', 'checked_on', 'review_due']],
    'more' => ['End of the page', ['related']],
  ];

  public function __construct(
    private readonly Rates $rates,
  ) {}

  /**
   * Groups the many fields of a service or a guide.
   */
  #[Hook('form_node_form_alter')]
  public function groupFields(array &$form, FormStateInterface $form_state): void {
    $object = $form_state->getFormObject();
    $bundle = method_exists($object, 'getEntity') ? $object->getEntity()->bundle() : '';
    $groups = ['service' => self::SERVICE, 'guide' => self::GUIDE][$bundle] ?? [];
    $weight = 1;
    foreach ($groups as $key => [$label, $fields]) {
      $group = "{$bundle}_$key";
      $form[$group] = [
        '#type' => 'details',
        // phpcs:ignore Drupal.Semantics.FunctionT.NotLiteralString
        '#title' => $this->t($label),
        '#open' => in_array($key, ['top', 'text'], TRUE),
        '#weight' => $weight++,
      ];
      foreach ($fields as $field) {
        if (isset($form["field_$field"])) {
          $form["field_$field"]['#group'] = $group;
        }
      }
    }
  }

  /**
   * Puts the current rates into the descriptions search engines show.
   */
  #[Hook('metatags_attachments_alter')]
  public function describeRates(array &$metatag_attachments): void {
    foreach ($metatag_attachments['#attached']['html_head'] ?? [] as $key => $tag) {
      $content = $tag[0]['#attributes']['content'] ?? NULL;
      if (is_string($content) && str_contains($content, '[rate:')) {
        $metatag_attachments['#attached']['html_head'][$key][0]['#attributes']['content'] = $this->rates->replace($content);
        $metatag_attachments['#cache']['tags'][] = Rates::CACHE_TAG;
      }
    }
  }

}
