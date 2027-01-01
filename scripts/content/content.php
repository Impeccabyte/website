<?php

/**
 * @file
 * Adds the first content of the site from the JSON files in this folder.
 *
 * Run it after scripts/setup/structure.php, with:
 *   docker compose exec drupal vendor/bin/drush php:script scripts/content/content.php
 *
 * It only adds what is missing. Anything that exists already, it leaves as it
 * is, so it never overwrites work done in the admin panel.
 */

declare(strict_types=1);

use Drupal\block_content\Entity\BlockContent;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\File\FileExists;
use Drupal\file\Entity\File;
use Drupal\impeccabyte_site\Plugin\Block\FooterBlock;
use Drupal\media\Entity\Media;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\node\Entity\Node;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\redirect\Entity\Redirect;
use Drupal\taxonomy\Entity\Term;

$read = static fn (string $name): array => json_decode((string) file_get_contents(__DIR__ . "/$name.json"), TRUE, 512, JSON_THROW_ON_ERROR);
$made = [];

/**
 * Finds one entity by its values.
 */
function find(string $type, array $values): ?ContentEntityInterface {
  $found = \Drupal::entityTypeManager()->getStorage($type)->loadByProperties($values);
  return $found ? reset($found) : NULL;
}

/**
 * Finds a service by the last part of its address.
 */
function service(string $name): ?ContentEntityInterface {
  $path = \Drupal::service('path_alias.manager')->getPathByAlias("/services/$name");
  return preg_match('~^/node/(\d+)$~', $path, $match) ? Node::load($match[1]) : NULL;
}

/**
 * Puts plain values on an entity, field by field.
 */
function fill(ContentEntityInterface $entity, array $values): void {
  static $questions = NULL;
  foreach ($values as $name => $value) {
    $field = "field_$name";
    if (!$entity->hasField($field)) {
      throw new \RuntimeException("{$entity->bundle()} has no $field.");
    }
    $definition = $entity->getFieldDefinition($field);
    $settings = $definition->getSettings();
    $value = match ($definition->getType()) {
      'text_long' => ['value' => $value, 'format' => reset($settings['allowed_formats']) ?: 'basic_html'],
      'entity_reference_revisions' => array_map(static function (array $item) use ($settings) {
        $type = $item['type'] ?? reset($settings['handler_settings']['target_bundles']);
        // "hidden" keeps something in the admin panel and off the site.
        $paragraph = Paragraph::create(['type' => $type, 'status' => empty($item['hidden'])]);
        unset($item['type'], $item['hidden']);
        fill($paragraph, $item);
        return $paragraph;
      }, $value),
      'entity_reference' => array_map(static function (mixed $item) use ($settings, &$questions) {
        if (!is_string($item)) {
          return $item;
        }
        $bundle = reset($settings['handler_settings']['target_bundles']);
        $entity = match (TRUE) {
          $settings['target_type'] === 'taxonomy_term' => find('taxonomy_term', ['vid' => $bundle, 'name' => $item]),
          $bundle === 'service' => service($item),
          $bundle === 'question' => Node::load(($questions ??= \Drupal::state()->get('impeccabyte_content.questions', []))[$item] ?? 0),
          default => find('node', ['type' => $bundle, 'title' => $item]),
        };
        return $entity ?? throw new \RuntimeException("Nothing found for $field: $item");
      }, is_array($value) ? $value : [$value]),
      default => $value,
    };
    $entity->set($field, $value);
  }
}

/**
 * Adds links and the links below them.
 */
function add_links(string $menu, array $links, string $parent = ''): int {
  $count = 0;
  foreach ($links as $weight => $item) {
    $link = MenuLinkContent::create([
      'menu_name' => $menu,
      'title' => $item['title'],
      'description' => $item['description'] ?? '',
      'link' => ['uri' => $item['uri']],
      'parent' => $parent,
      'weight' => $weight,
      'expanded' => TRUE,
      'enabled' => empty($item['hidden']),
    ]);
    $link->save();
    $count += 1 + add_links($menu, $item['links'] ?? [], $link->getPluginId());
  }
  return $count;
}

// Categories, device types, rates and the like.
foreach ($read('terms') as $vocabulary => $terms) {
  foreach ($terms as $weight => $values) {
    $name = $values['name'];
    unset($values['name']);
    if (!find('taxonomy_term', ['vid' => $vocabulary, 'name' => $name])) {
      $term = Term::create(['vid' => $vocabulary, 'name' => $name, 'weight' => $weight]);
      fill($term, $values);
      $term->save();
      $made['terms'] = ($made['terms'] ?? 0) + 1;
    }
  }
}

// Questions. Two can share a title, so they are remembered by key.
$known = \Drupal::state()->get('impeccabyte_content.questions', []);
foreach ($read('questions') as $item) {
  if (isset($known[$item['key']]) && Node::load($known[$item['key']])) {
    continue;
  }
  $node = Node::create(['type' => 'question', 'title' => $item['title'], 'uid' => 1, 'status' => 1]);
  fill($node, ['answer' => $item['answer'], 'topic' => $item['topic']]);
  $node->save();
  $known[$item['key']] = $node->id();
  $made['questions'] = ($made['questions'] ?? 0) + 1;
}
\Drupal::state()->set('impeccabyte_content.questions', $known);

// Devices and their photos.
$folder = 'public://devices';
\Drupal::service('file_system')->prepareDirectory($folder, 3);
foreach ($read('devices') as $weight => $item) {
  if (find('node', ['type' => 'device', 'title' => $item['title']])) {
    continue;
  }
  $file = \Drupal::service('file.repository')->writeData(file_get_contents(__DIR__ . "/photos/{$item['photo']}"), "$folder/{$item['photo']}", FileExists::Replace);
  $file->setPermanent();
  $file->save();
  $media = Media::create(['bundle' => 'image', 'name' => $item['title'], 'uid' => 1, 'status' => 1, 'field_media_image' => ['target_id' => $file->id(), 'alt' => $item['title']]]);
  $media->save();
  $node = Node::create(['type' => 'device', 'title' => $item['title'], 'uid' => 1, 'status' => 1]);
  fill($node, ['text' => $item['text'], 'brand' => $item['brand'], 'type' => $item['type'], 'weight' => $weight, 'photo' => $media]);
  $node->save();
  $made['devices'] = ($made['devices'] ?? 0) + 1;
}

// Services. They point at each other, so the related ones come second.
$related = [];
foreach ($read('services') as $item) {
  $alias = $item['path'];
  if (service(basename($alias))) {
    continue;
  }
  $node = Node::create(['type' => 'service', 'title' => $item['title'], 'uid' => 1, 'status' => 1, 'path' => ['alias' => $alias, 'pathauto' => 0]]);
  $related[$alias] = $item['services'] ?? [];
  fill($node, array_diff_key($item, ['path' => 1, 'title' => 1, 'services' => 1]));
  $node->save();
  $made['services'] = ($made['services'] ?? 0) + 1;
}
foreach ($related as $alias => $names) {
  $node = service(basename($alias));
  fill($node, ['services' => $names]);
  $node->setNewRevision(FALSE);
  $node->save();
}

// Guides: who writes them, the guides, and the series they belong to. The list
// starts with the newest one.
$guides = $read('guides');
foreach ($guides['authors'] as $item) {
  if (!find('node', ['type' => 'author', 'title' => $item['title']])) {
    $node = Node::create(['type' => 'author', 'title' => $item['title'], 'uid' => 1, 'status' => 1]);
    fill($node, array_diff_key($item, ['title' => 1]));
    $node->save();
    $made['authors'] = ($made['authors'] ?? 0) + 1;
  }
}
$new = [];
foreach ($guides['guides'] as $age => $item) {
  if (find('node', ['type' => 'guide', 'title' => $item['title']])) {
    continue;
  }
  $node = Node::create(['type' => 'guide', 'title' => $item['title'], 'uid' => 1, 'created' => \Drupal::time()->getRequestTime() - 60 * $age, 'moderation_state' => empty($item['hidden']) ? 'published' : 'archived']);
  fill($node, array_diff_key($item, ['title' => 1, 'related' => 1, 'hidden' => 1]));
  $node->save();
  $new[] = [$node, $item['related'] ?? []];
  $made['guides'] = ($made['guides'] ?? 0) + 1;
}
// Guides point at each other, so the related ones come second.
foreach ($new as [$node, $names]) {
  if ($names) {
    fill($node, ['related' => $names]);
    $node->setNewRevision(FALSE);
    $node->save();
  }
}
foreach ($guides['series'] as $item) {
  if (!find('node', ['type' => 'series', 'title' => $item['title']])) {
    $node = Node::create(['type' => 'series', 'title' => $item['title'], 'uid' => 1, 'status' => 1]);
    fill($node, ['items' => $item['items']]);
    $node->save();
    $made['series'] = ($made['series'] ?? 0) + 1;
  }
}
foreach ($guides['topics'] as $name => $values) {
  $term = find('taxonomy_term', ['vid' => 'guide_topic', 'name' => $name]);
  if ($term && $term->get('field_start')->isEmpty() && $term->get('field_groups')->isEmpty()) {
    fill($term, $values);
    $term->save();
  }
}

// Pages.
foreach ($read('pages') as $item) {
  if (str_starts_with(\Drupal::service('path_alias.manager')->getPathByAlias($item['path']), '/node/')) {
    continue;
  }
  $node = Node::create(['type' => 'page', 'title' => $item['title'], 'uid' => 1, 'status' => empty($item['hidden']), 'path' => ['alias' => $item['path'], 'pathauto' => 0]]);
  fill($node, array_intersect_key($item, ['sections' => 1, 'summary' => 1, 'search_group' => 1]));
  $node->save();
  $made['pages'] = ($made['pages'] ?? 0) + 1;
}

// Menus, only while they are empty.
foreach ($read('menus') as $menu => $links) {
  if (!find('menu_link_content', ['menu_name' => $menu])) {
    $made['menu links'] = ($made['menu links'] ?? 0) + add_links($menu, $links);
  }
}

// The two texts in the footer.
$texts = [
  FooterBlock::ABOUT => ['Footer: contact line', file_get_contents(__DIR__ . '/footer.html')],
  FooterBlock::DISCLOSURES => ['Footer: disclosures', @file_get_contents(__DIR__ . '/disclosures.local.html')],
];
foreach ($texts as $uuid => [$label, $html]) {
  if (!find('block_content', ['uuid' => $uuid])) {
    if (!$html) {
      echo "Missing: $label. Add it under Content, Blocks before the site goes live.\n";
      continue;
    }
    BlockContent::create(['type' => 'basic', 'uuid' => $uuid, 'info' => $label, 'body' => ['value' => $html, 'format' => 'basic_html']])->save();
    $made['footer texts'] = ($made['footer texts'] ?? 0) + 1;
  }
}

drupal_flush_all_caches();
// The sitemap lists the front page as "/" already.
if (\Drupal::hasService('simple_sitemap.entity_manager') && ($page = find('node', ['type' => 'page', 'title' => 'Home']))) {
  \Drupal::service('simple_sitemap.entity_manager')->setEntityInstanceSettings('node', $page->id(), ['index' => FALSE]);
}

echo $made ? 'Added: ' . implode(', ', array_map(fn ($count, $name) => "$count $name", $made, array_keys($made))) . ".\n" : "Nothing to add.\n";

// Addresses from the earlier site. The temporary ones lead to pages that may
// come back, so search engines keep the old address.
foreach ($read('redirects') as $kind => $redirects) {
  foreach ($redirects as $from => $to) {
    if (!\Drupal::service('redirect.repository')->findBySourcePath($from)) {
      Redirect::create(['redirect_source' => ['path' => $from], 'redirect_redirect' => "internal:$to", 'status_code' => $kind === 'permanent' ? 301 : 302])->save();
    }
  }
}
