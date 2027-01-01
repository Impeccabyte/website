<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site\Theme;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Theme\ThemeNegotiatorInterface;
use Drupal\user\UserInterface;

/**
 * Shows people their own account in the theme of the website.
 *
 * Everyone else's account stays in the admin theme.
 */
final class AccountThemeNegotiator implements ThemeNegotiatorInterface {

  public function __construct(
    private readonly AccountInterface $currentUser,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function applies(RouteMatchInterface $route_match): bool {
    $user = $route_match->getParameter('user');
    return $route_match->getRouteName() === 'entity.user.edit_form'
      && $user instanceof UserInterface
      && (int) $user->id() === (int) $this->currentUser->id();
  }

  /**
   * {@inheritdoc}
   */
  public function determineActiveTheme(RouteMatchInterface $route_match): string {
    return $this->configFactory->get('system.theme')->get('default');
  }

}
