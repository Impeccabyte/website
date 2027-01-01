<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site\PageCache;

use Drupal\Core\PageCache\RequestPolicyInterface;
use Drupal\Core\State\StateInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Leaves saved pages alone in maintenance mode.
 *
 * Without this, visitors keep seeing every page that was saved before the site
 * closed, until someone clears the cache.
 */
final class SkipWhileClosed implements RequestPolicyInterface {

  public function __construct(private readonly StateInterface $state) {}

  /**
   * {@inheritdoc}
   */
  public function check(Request $request): ?string {
    return $this->state->get('system.maintenance_mode') ? self::DENY : NULL;
  }

}
