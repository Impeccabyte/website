<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

/**
 * Decides which nodes, terms and people have pages of their own.
 */
final class RouteSubscriber extends RouteSubscriberBase {

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection): void {
    $collection->get('entity.node.canonical')?->setRequirement('_impeccabyte_own_page', 'TRUE');
    $collection->get('entity.user.canonical')?->setDefault('_controller', '\Drupal\impeccabyte_site\Controller\AccountController::profile')->setDefaults(array_diff_key($collection->get('entity.user.canonical')->getDefaults(), ['_entity_view' => 1]));
    $collection->get('entity.taxonomy_term.canonical')?->setRequirement('_custom_access', '\Drupal\impeccabyte_site\Access\TopicPageAccess::access');
  }

}
