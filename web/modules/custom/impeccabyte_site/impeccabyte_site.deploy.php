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
    ['node', 'field_band_lead', 'Filings can take up to 4 weeks, depending on the state. Expedited filing can bring that down to about 3 days. Our fee is $99, plus any rush fee your state charges.', 'We expedite our part of your filing at no charge. After that, timing varies by state.'],
    ['node', 'field_answer', $long, '<p>We expedite our part of every filing at no charge. After that, timing varies by state.</p>'],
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

/**
 * Adds every Simple fee, and the section that lists them, to the Simple page.
 */
function impeccabyte_site_deploy_0002_simple_fees(): string {
  $read = static fn (string $name): array => json_decode((string) file_get_contents(DRUPAL_ROOT . "/../scripts/content/$name.json"), TRUE, 512, JSON_THROW_ON_ERROR);
  $done = [];

  // Prices that are there already stay as they are.
  $terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
  $added = 0;
  foreach ($read('terms')['rates'] as $weight => $rate) {
    $term = $terms->loadByProperties(['vid' => 'rates', 'field_key' => $rate['key']]);
    if ($term = reset($term)) {
      // Keeps the Simple prices together in the list.
      $term->setWeight($weight)->save();
      continue;
    }
    if (str_starts_with($rate['key'], 'simple-')) {
      $terms->create([
        'vid' => 'rates',
        'name' => $rate['name'],
        'weight' => $weight,
        'field_key' => $rate['key'],
        'field_value' => $rate['value'],
      ])->save();
      $added++;
    }
  }
  $done[] = "Added $added prices.";

  $old = 'which comes back if you win. We pass that on at cost.';
  $new = 'which comes back if you win. We don’t charge you for these yet. When we do, it will be at cost.';
  $nodes = \Drupal::entityTypeManager()->getStorage('node');
  foreach ($nodes->loadByProperties(['type' => 'question', 'title' => 'Who pays for refunds and disputes?']) as $question) {
    $answer = $question->get('field_answer')->first();
    if (str_contains((string) $answer?->value, $old)) {
      $answer->value = str_replace($old, $new, $answer->value);
      $question->setNewRevision();
      $question->setRevisionCreationTime(\Drupal::time()->getRequestTime());
      $question->setRevisionLogMessage('Dispute fees are not charged yet.');
      $question->save();
      $done[0] .= ' Updated the question about disputes.';
    }
  }

  $path = \Drupal::service('path_alias.manager')->getPathByAlias('/payments/simple');
  $node = preg_match('~^/node/(\d+)$~', $path, $match) ? \Drupal::entityTypeManager()->getStorage('node')->load($match[1]) : NULL;
  if (!$node instanceof NodeInterface || !$node->hasField('field_sections')) {
    return $done[0] . ' There is no Simple page, so no section was added.';
  }
  $sections = $node->get('field_sections')->referencedEntities();
  $kinds = array_map(static fn ($section): string => $section->bundle(), $sections);
  $place = array_search('cost_breakdown', $kinds, TRUE);
  if (in_array('fee_list', $kinds, TRUE) || $place === FALSE) {
    return $done[0] . ' The Simple page was left alone.';
  }

  $make = static function (array $values) use (&$make): Paragraph {
    $paragraph = Paragraph::create(['type' => $values['type']]);
    unset($values['type']);
    foreach ($values as $name => $value) {
      $definition = $paragraph->getFieldDefinition("field_$name");
      $settings = $definition->getSettings();
      $paragraph->set("field_$name", match ($definition->getType()) {
        'text_long' => ['value' => $value, 'format' => reset($settings['allowed_formats'])],
        'entity_reference_revisions' => array_map(static fn (array $item): Paragraph => $make($item + ['type' => reset($settings['handler_settings']['target_bundles'])]), $value),
        default => $value,
      });
    }
    return $paragraph;
  };
  $pages = array_column($read('pages'), NULL, 'path');
  $source = array_column($pages['/payments/simple']['sections'], NULL, 'type');

  // The long list of extra costs becomes a link to the new section.
  $costs = $sections[$place];
  $old = 'Some sales cost more: cards from other countries (1.5%)';
  foreach ($costs->get('field_lines') as $line) {
    if (str_starts_with((string) $line->value, $old)) {
      $line->value = $source['cost_breakdown']['lines'][1];
      $costs->set('field_link', $source['cost_breakdown']['link'])->save();
      $done[] = 'Shortened the note about extra costs.';
    }
  }
  array_splice($sections, $place + 1, 0, [$make($source['fee_list'])]);
  $node->set('field_sections', $sections);
  $node->setNewRevision();
  $node->setRevisionCreationTime(\Drupal::time()->getRequestTime());
  $node->setRevisionLogMessage('Every Simple fee, with a calculator.');
  $node->save();
  $done[] = 'Added the list of fees to the Simple page.';
  return implode(' ', $done);
}

/**
 * Shows "Log in", and points it and "Get started" at the dashboard.
 */
function impeccabyte_site_deploy_0003_dashboard_links(): string {
  $links = \Drupal::entityTypeManager()->getStorage('menu_link_content');
  $swaps = [
    ['header-buttons', 'Log in', 'internal:/dashboard', 'https://dash.impeccabyte.com/login'],
    ['header-buttons', 'Get started', 'internal:/start', 'https://dash.impeccabyte.com/signup'],
    ['footer', 'Log in', 'internal:/dashboard', 'https://dash.impeccabyte.com/login'],
  ];
  $changed = 0;
  $missed = [];
  foreach ($swaps as [$menu, $title, $old, $new]) {
    $found = $links->loadByProperties(['menu_name' => $menu, 'title' => $title, 'link.uri' => $old]);
    foreach ($found as $link) {
      $link->get('link')->first()->set('uri', $new);
      $link->set('enabled', TRUE)->save();
      $changed++;
    }
    if (!$found) {
      $missed[] = "$title ($menu)";
    }
  }

  // The same button in the first section of the home page.
  $choices = \Drupal::entityTypeManager()->getStorage('paragraph')->loadByProperties(['type' => 'item_home_choice', 'field_button' => 'Get started']);
  foreach ($choices as $choice) {
    if ($choice->get('field_link')->isEmpty()) {
      $choice->set('field_link', ['uri' => 'https://dash.impeccabyte.com/signup', 'title' => ''])->save();
      $changed++;
    }
  }
  if (!$choices) {
    $missed[] = 'Get started (home page)';
  }
  return "Changed $changed links." . ($missed ? ' Not found, so left alone: ' . implode(', ', $missed) : '');
}
