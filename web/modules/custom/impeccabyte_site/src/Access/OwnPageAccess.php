<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Routing\Access\AccessInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\node\NodeInterface;

/**
 * Keeps questions, devices and series from being pages of their own.
 *
 * They only appear inside sections. Editors can still open them.
 */
final class OwnPageAccess implements AccessInterface {

  private const PARTS = ['question', 'device', 'series'];

  /**
   * Checks access to the page of a node.
   */
  public function access(NodeInterface $node, AccountInterface $account): AccessResultInterface {
    if (!in_array($node->bundle(), self::PARTS, TRUE)) {
      return AccessResult::allowed()->addCacheableDependency($node);
    }
    return $node->access('update', $account, TRUE);
  }

}
