<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\Url;
use Drupal\impeccabyte_site\Hook\AccountHooks;
use Drupal\user\Form\UserPasswordResetForm;
use Drupal\user\OneTimeAuthentication;
use Drupal\user\UserInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * The account pages that Drupal does not have.
 */
final class AccountController extends ControllerBase {

  use AutowireTrait;

  public function __construct(
    private readonly OneTimeAuthentication $oneTime,
  ) {}

  /**
   * "Check your email", after someone asks for a link.
   */
  public function sent(Request $request): array|RedirectResponse {
    $mail = $request->getSession()->get(AccountHooks::SENT);
    if (!$mail) {
      return $this->redirect('user.pass');
    }
    return [
      '#theme' => 'impeccabyte_account_page',
      '#heading' => $this->t('Check your email'),
      '#lead' => $this->t('If there’s an account for <strong>@mail</strong>, a link is on its way. It works once, and it expires in one day.', ['@mail' => $mail]),
      '#art' => 'account-mail',
      '#background' => 'sage',
      '#lines' => [
        $this->t('Nothing yet? Look in your spam folder.'),
        $this->t('<a href=":url">Try a different email address</a>', [':url' => Url::fromRoute('user.pass')->toString()]),
        $this->t('Still stuck? Ask whoever manages the website.'),
      ],
      '#after' => $this->t('<a href=":url">Back to log in</a>', [':url' => Url::fromRoute('user.login')->toString()]),
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * "You're all set", after someone sets a password.
   */
  public function saved(): array {
    return [
      '#theme' => 'impeccabyte_account_page',
      '#heading' => $this->t('You’re all set'),
      '#lead' => $this->t('Your new password is saved, and you’re logged in.'),
      '#art' => 'account-new-password',
      '#background' => 'butter',
      '#links' => [
        ['title' => $this->t('Go to your account'), 'url' => Url::fromRoute('entity.user.edit_form', ['user' => $this->currentUser()->id()])->toString()],
      ],
    ];
  }

  /**
   * Takes the new password.
   *
   * The link is checked again here, the same way Drupal checks it when it is
   * opened. It stops working as soon as the password changes.
   */
  public function save(int $uid, int $timestamp, string $hash): array|RedirectResponse {
    $user = $this->entityTypeManager()->getStorage('user')->load($uid);
    $timeout = (int) $this->config('user.settings')->get('password_reset_timeout');
    if (!$user instanceof UserInterface || !$user->isActive() || !$this->oneTime->verifyHmac($user, $timestamp, $hash, $timeout)) {
      $this->messenger()->addError($this->t('You have tried to use a one-time login link that has either been used or is no longer valid. Request a new one using the form below.'));
      return $this->redirect('user.pass');
    }
    $form = $this->formBuilder()->getForm(UserPasswordResetForm::class, $user, NULL, $timestamp, $hash);
    // The address holds the link, so it must not travel to other sites.
    $form['#attached']['http_header'][] = ['Referrer-Policy', 'no-referrer'];
    return $form;
  }

  /**
   * Sends people who open their own profile to their account.
   */
  public function profile(UserInterface $user): array|RedirectResponse {
    if ((int) $user->id() === (int) $this->currentUser()->id()) {
      return $this->redirect('entity.user.edit_form', ['user' => $user->id()]);
    }
    return $this->entityTypeManager()->getViewBuilder('user')->view($user, 'full') + ['#title' => $user->getDisplayName()];
  }

}
