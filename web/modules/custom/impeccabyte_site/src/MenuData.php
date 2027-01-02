<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site;

use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Menu\MenuLinkTreeInterface;
use Drupal\Core\Menu\MenuTreeParameters;

/**
 * Reads menus as plain data for the header and the footer.
 */
final class MenuData {

  public function __construct(private readonly MenuLinkTreeInterface $tree) {}

  /**
   * The links of a menu, each with its own links under "links".
   */
  public function links(string $menu, CacheableMetadata $cache): array {
    $cache->addCacheTags(["config:system.menu.$menu"]);
    $tree = $this->tree->load($menu, (new MenuTreeParameters())->onlyEnabledLinks());
    $tree = $this->tree->transform($tree, [
      ['callable' => 'menu.default_tree_manipulators:checkAccess'],
      ['callable' => 'menu.default_tree_manipulators:generateIndexAndSort'],
    ]);
    return $this->build($tree, $cache);
  }

  /**
   * The large menus: a link, its two groups and the columns in each group.
   *
   * A top link without links below it is a plain link.
   */
  public function header(CacheableMetadata $cache): array {
    $notes = [];
    foreach ($this->links('header-strip', $cache) as $item) {
      $notes[$item['title']] = $item['links'];
    }
    $menus = [];
    foreach ($this->links('main', $cache) as $item) {
      $id = Html::getClass($item['title']);
      $menus[] = [
        'title' => $item['title'],
        'id' => $id,
        'url' => $item['url'],
        'art' => "menu-$id",
        'notes' => $notes[$item['title']] ?? [],
        'groups' => array_map($this->group(...), $item['links']),
      ];
    }
    return $menus;
  }

  /**
   * A group with its links in columns.
   */
  private function group(array $group): array {
    $columns = [];
    $loose = [];
    foreach ($group['links'] as $item) {
      if ($item['links']) {
        $columns[] = ['title' => $item['title'], 'links' => $item['links']];
      }
      else {
        $loose[] = $item;
      }
    }
    // Links without a column heading fill two columns from the top.
    if ($loose) {
      foreach (array_chunk($loose, (int) ceil(count($loose) / 2)) as $links) {
        $columns[] = ['title' => '', 'links' => $links];
      }
    }
    return ['title' => $group['title'], 'url' => $group['url'], 'columns' => $columns];
  }

  /**
   * Turns a menu tree into lists.
   */
  private function build(array $tree, CacheableMetadata $cache): array {
    $links = [];
    foreach ($tree as $element) {
      if ($element->access) {
        $cache->addCacheableDependency($element->access);
        if (!$element->access->isAllowed()) {
          continue;
        }
      }
      $url = $element->link->getUrlObject();
      $generated = $url->toString(TRUE);
      $cache->addCacheableDependency($generated);
      $links[] = [
        'title' => $element->link->getTitle(),
        'description' => (string) $element->link->getDescription(),
        'url' => $url->isRouted() && $url->getRouteName() === '<nolink>' ? '' : $generated->getGeneratedUrl(),
        // Links to another site, such as the dashboard, open in a new tab.
        'new_tab' => $url->isExternal(),
        'links' => $element->subtree ? $this->build($element->subtree, $cache) : [],
      ];
    }
    return $links;
  }

}
