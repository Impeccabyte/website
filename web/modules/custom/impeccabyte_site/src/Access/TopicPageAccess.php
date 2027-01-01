<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\taxonomy\TermInterface;

/**
 * Of all the terms, only guide topics have a page. Editors can open the rest.
 */
final class TopicPageAccess {

  /**
   * Checks access to the page of a term.
   */
  public static function access(TermInterface $taxonomy_term, AccountInterface $account): AccessResultInterface {
    return $taxonomy_term->bundle() === 'guide_topic'
      ? AccessResult::allowed()->addCacheableDependency($taxonomy_term)
      : $taxonomy_term->access('update', $account, TRUE);
  }

}
