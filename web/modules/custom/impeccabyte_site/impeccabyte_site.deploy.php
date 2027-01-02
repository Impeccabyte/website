<?php

/**
 * @file
 * Changes to the site's content that "drush deploy" makes once.
 *
 * Each one only touches wording that still reads the way it was first written,
 * so it never replaces something a person changed in the admin panel.
 */

declare(strict_types=1);

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\Entity\Paragraph;

/**
 * Makes expedited filing free and brings in the new headings.
 */
function impeccabyte_site_deploy_0001_free_expedited_filing(): string {
  $manager = \Drupal::entityTypeManager();
  $changed = 0;
  $missed = [];

  // Entity type, bundle, field, old wording, new wording.
  $included = ['Tax ID and first year of registered agent included.', 'Tax ID, expedited filing and first year of registered agent included.'];
  $long = '<p>Up to 4 weeks, depending on the state. Expedited filing can bring that down to about 3 days. Our fee for that is [rate:expedited], and any rush fee your state charges is added at cost.</p>';
  $swaps = [
    ['paragraph', 'field_value', '[rate:expedited] + any rush fee', 'No charge'],
    ['paragraph', 'field_label', 'Expedited filing, optional', 'Expedited filing'],
    ['paragraph', 'field_text', '$249 plus the [state] filing fee. ' . $included[0] . ' You’ll see the total before you pay.', '$249 plus the [state] filing fee. ' . $included[1] . ' You’ll see the total before you pay.'],
    ['paragraph', 'field_text', 'Your LLC, corporation or nonprofit, filed for you.', 'Your business entity’s documents, filed for you.'],
    ['paragraph', 'field_text', 'Use yours, or open one with Mercury. New accounts can earn $250.', 'Use your own bank, or open an account with Mercury.'],
    ['paragraph', 'field_heading', 'Park anywhere. Get paid there.', 'Park anywhere. Take payments there.'],
    ['paragraph', 'field_heading', 'Get paid, and know what it costs', 'Payments, and what they cost'],
    ['paragraph', 'field_heading', 'Get paid without standing there', 'Payments without standing there'],
    ['node', 'field_price_details', '+ state fee. ' . $included[0], '+ state fee. ' . $included[1]],
    ['node', 'field_band_lead', 'Filings can take up to 4 weeks, depending on the state. Expedited filing can bring that down to about 3 days. Our fee is $99, plus any rush fee your state charges.', 'We expedite our part of your filing at no charge. After that, it’s up to your state, and some states can take up to 4 weeks.'],
    ['node', 'field_answer', $long, '<p>We expedite our part of every filing at no charge. After that, your state sets the pace, and some states can take up to 4 weeks.</p>'],
    ['menu_link_content', 'title', 'Ways to get paid', 'Ways to take payments'],
  ];

  $save = static function (ContentEntityInterface $entity) use (&$changed): void {
    if ($entity instanceof NodeInterface) {
      $entity->setNewRevision();
      $entity->setRevisionCreationTime(\Drupal::time()->getRequestTime());
      $entity->setRevisionLogMessage('Expedited filing is free.');
    }
    $entity->save();
    $changed++;
  };

  foreach ($swaps as [$type, $field, $old, $new]) {
    $found = $manager->getStorage($type)->loadByProperties([$field => $old]);
    foreach ($found as $entity) {
      $main = $entity->getFieldDefinition($field)->getFieldStorageDefinition()->getMainPropertyName();
      $entity->get($field)->first()->set($main, $new);
      $save($entity);
    }
    if (!$found) {
      $missed[] = $old;
    }
  }

  // The four squares on the home page, by the page each one opens.
  $squares = [
    'Start' => ['Your business entity’s documents, filed for you.', 'Formation'],
    'Stay compliant' => ['Reports and reminders, in one place.', 'Compliance'],
    'Get paid' => ['Cards at the counter, online or on the road.', 'Payments'],
    'Bank' => ['Use your own bank, or open an account with Mercury.', 'Money'],
  ];
  foreach ($squares as $old => [$text, $new]) {
    $found = $manager->getStorage('paragraph')->loadByProperties(['field_heading' => $old, 'field_text' => $text]);
    foreach ($found as $entity) {
      $save($entity->set('field_heading', $new));
    }
    if (!$found) {
      $missed[] = $old;
    }
  }

  // Two services did not say anything about expedited filing before.
  $paths = \Drupal::service('path_alias.manager');
  foreach (['/services/business-name', '/services/reinstatement'] as $path) {
    $node = preg_match('~^/node/(\d+)$~', $paths->getPathByAlias($path), $match) ? $manager->getStorage('node')->load($match[1]) : NULL;
    if (!$node instanceof NodeInterface || $node->bundle() !== 'service') {
      $missed[] = $path;
      continue;
    }
    $labels = array_map(static fn ($item): string => (string) $item->entity?->get('field_label')->value, iterator_to_array($node->get('field_extras')));
    $dirty = FALSE;
    if (!in_array('Expedited filing', $labels, TRUE)) {
      $node->get('field_extras')->appendItem(Paragraph::create([
        'type' => 'item_amount',
        'field_label' => 'Expedited filing',
        'field_value' => 'No charge',
      ]));
      $dirty = TRUE;
    }
    if ($path === '/services/reinstatement' && $node->get('field_price_note')->value === '+ state fee') {
      $node->set('field_price_note', '+ state fee and anything owed');
      $dirty = TRUE;
    }
    if ($dirty) {
      $save($node);
    }
  }

  return "Changed $changed items." . ($missed ? ' Not found, so left alone: ' . implode(' | ', $missed) : '');
}
