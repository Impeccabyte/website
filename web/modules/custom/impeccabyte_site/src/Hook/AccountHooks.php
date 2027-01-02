<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site\Hook;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\user\LoginFinalizer;
use Drupal\user\UserInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Gives Drupal's account forms the design and the words of this site.
 *
 * Drupal still checks the passwords, the links and the number of tries.
 */
final class AccountHooks {

  use StringTranslationTrait;

  /**
   * Where the session keeps the address that asked for a link.
   */
  public const SENT = 'impeccabyte_sent_to';

  /**
   * The shortest password we take.
   */
  private const LENGTH = 12;

  public function __construct(
    private readonly AccountInterface $currentUser,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly MessengerInterface $messenger,
    private readonly FloodInterface $flood,
    private readonly LoginFinalizer $loginFinalizer,
    private readonly RequestStack $requests,
  ) {}

  /**
   * The templates for account pages and emails.
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'impeccabyte_account' => ['render element' => 'form'],
      'impeccabyte_account_edit' => ['render element' => 'form'],
      'impeccabyte_account_page' => [
        'variables' => ['heading' => '', 'lead' => '', 'art' => '', 'background' => '', 'links' => [], 'lines' => [], 'after' => ''],
      ],
      'impeccabyte_email' => [
        'variables' => ['subject' => '', 'parts' => [], 'note' => [], 'address' => '', 'home' => '', 'logo' => ''],
      ],
    ];
  }

  /**
   * Log in.
   */
  #[Hook('form_user_login_form_alter')]
  public function login(array &$form): void {
    // The link waits until the dashboard has an address.
    $wording = \Drupal::config('impeccabyte_site.wording');
    CacheableMetadata::createFromRenderArray($form)->addCacheableDependency($wording)->applyTo($form);
    $this->page($form, [
      'heading' => $this->t('Welcome back'),
      'lead' => $this->t('This log-in is for the Impeccabyte team.'),
      'art' => 'account-login',
      'background' => 'slate',
      'after' => $wording->get('dashboard_url') ? $this->t('Looking for your business? <a href=":url" target="_blank" rel="noopener">Go to your dashboard <span class="visually-hidden">(opens in a new tab)</span></a>', [':url' => Url::fromRoute('impeccabyte_site.dashboard')->toString()]) : '',
    ]);
    $form['name']['#required_error'] = $this->t('Enter your username.');
    $form['pass']['#required_error'] = $this->t('Enter your password.');
    unset($form['name']['#attributes']['autofocus']);
    $form['forgot'] = [
      '#type' => 'link',
      '#title' => $this->t('Forgot your password?'),
      '#url' => Url::fromRoute('user.pass'),
      '#prefix' => '<div>',
      '#suffix' => '</div>',
      '#weight' => 50,
    ];
    $form['actions']['#weight'] = 60;
    $form['#validate'][] = [self::class, 'explainLogin'];
    $form['#submit'][] = [self::class, 'afterLogin'];
  }

  /**
   * Moves "these don't match" from the username to the top of the form.
   */
  public static function explainLogin(array &$form, FormStateInterface $form_state): void {
    $errors = $form_state->getErrors();
    $complete = !$form_state->isValueEmpty('name') && !$form_state->isValueEmpty('pass');
    if (!isset($errors['name']) || $form_state->isValueEmpty('name')) {
      return;
    }
    $message = $errors['name'];
    unset($errors['name']);
    $form_state->clearErrors();
    foreach ($errors as $name => $error) {
      $form_state->setErrorByName($name, $error);
    }
    if ($complete) {
      $form_state->setErrorByName('', $message);
    }
  }

  /**
   * Opens the content list for people who can edit, and the account otherwise.
   */
  public static function afterLogin(array &$form, FormStateInterface $form_state): void {
    if (\Drupal::request()->request->has('destination')) {
      return;
    }
    $user = \Drupal::currentUser();
    if ($user->hasPermission('access content overview')) {
      $form_state->setRedirect('system.admin_content');
    }
    else {
      $form_state->setRedirect('entity.user.edit_form', ['user' => $user->id()]);
    }
  }

  /**
   * Forgot your password?
   */
  #[Hook('form_user_pass_alter')]
  public function forgot(array &$form): void {
    $known = $this->currentUser->isAuthenticated();
    $this->page($form, [
      'heading' => $this->t('Forgot your password?'),
      'lead' => $known
        ? $this->t('It happens. We’ll send a link to @mail so you can set a new one.', ['@mail' => $this->currentUser->getEmail()])
        : $this->t('It happens. Tell us your email and we’ll send a link to set a new one.'),
      'art' => 'account-forgot',
      'background' => 'mist',
      'after' => $known
        ? $this->t('<a href=":url">Back to your account</a>', [':url' => Url::fromRoute('entity.user.edit_form', ['user' => $this->currentUser->id()])->toString()])
        : $this->t('<a href=":url">Back to log in</a>', [':url' => Url::fromRoute('user.login')->toString()]),
    ]);
    unset($form['mail']);
    if (!$known) {
      $form['name']['#type'] = 'email';
      $form['name']['#title'] = $this->t('Email address');
      $form['name']['#description'] = $this->t('Use the one you log in with.');
      $form['name']['#required_error'] = $this->t('Enter an email address, like name@example.com.');
      unset($form['name']['#attributes']['autofocus']);
    }
    $form['actions']['submit']['#value'] = $this->t('Send the link');
    $form['#submit'][] = [self::class, 'afterForgot'];
  }

  /**
   * Opens "Check your email".
   */
  public static function afterForgot(array &$form, FormStateInterface $form_state): void {
    \Drupal::messenger()->deleteByType(MessengerInterface::TYPE_STATUS);
    \Drupal::request()->getSession()->set(self::SENT, trim((string) $form_state->getValue('name')));
    $form_state->setRedirect('impeccabyte_site.password_sent');
  }

  /**
   * Set a new password, from the link in an email.
   */
  #[Hook('form_user_pass_reset_alter')]
  public function reset(array &$form, FormStateInterface $form_state): void {
    [$user, , $timestamp, $hash] = $form_state->getBuildInfo()['args'];
    $this->page($form, [
      'heading' => $this->t('Set a new password'),
      'lead' => $this->t('Pick something you don’t use anywhere else. A few random words work well.'),
      'art' => 'account-new-password',
      'background' => 'butter',
    ]);
    unset($form['message'], $form['help'], $form['#title']);
    $form['pass'] = [
      '#type' => 'password',
      '#title' => $this->t('New password'),
      '#description' => $this->t('At least @n characters.', ['@n' => self::LENGTH]),
      '#required' => TRUE,
      '#required_error' => $this->t('Enter a new password.'),
      '#maxlength' => 128,
      '#attributes' => ['autocomplete' => 'new-password'],
      '#element_validate' => [[self::class, 'checkLength']],
    ];
    $form['again'] = [
      '#type' => 'password',
      '#title' => $this->t('New password again'),
      '#required' => TRUE,
      '#required_error' => $this->t('Enter the new password again.'),
      '#maxlength' => 128,
      '#attributes' => ['autocomplete' => 'new-password'],
    ];
    $form['actions']['#weight'] = 50;
    $form['actions']['submit']['#value'] = $this->t('Save and log in');
    $form['#action'] = Url::fromRoute('impeccabyte_site.password_save', [
      'uid' => $user->id(),
      'timestamp' => $timestamp,
      'hash' => $hash,
    ])->toString();
    $form['#validate'][] = [self::class, 'checkAgain'];
    $form['#submit'] = [[self::class, 'savePassword']];
  }

  /**
   * Checks that both passwords are the same.
   */
  public static function checkAgain(array &$form, FormStateInterface $form_state): void {
    if (!$form_state->getErrors() && $form_state->getValue('pass') !== $form_state->getValue('again')) {
      $form_state->setErrorByName('again', t('The two passwords don’t match.'));
    }
  }

  /**
   * Checks the length of a new password.
   */
  public static function checkLength(array &$element, FormStateInterface $form_state): void {
    // Drupal drops spaces around a password when someone logs in.
    $password = trim((string) $element['#value']);
    $form_state->setValueForElement($element, $password);
    $length = mb_strlen($password);
    if ($length && $length < self::LENGTH) {
      $form_state->setError($element, t('Use at least @n characters. This one has @count.', ['@n' => self::LENGTH, '@count' => $length]));
    }
  }

  /**
   * Saves the password and logs the person in.
   */
  public static function savePassword(array &$form, FormStateInterface $form_state): void {
    \Drupal::service(self::class)->finishReset($form_state);
  }

  /**
   * Does what Drupal does after a one-time link, and saves the password too.
   */
  public function finishReset(FormStateInterface $form_state): void {
    // The link was checked against this same account when the form was built.
    $user = $this->entityTypeManager->getStorage('user')->load($form_state->getBuildInfo()['args'][0]->id());
    assert($user instanceof UserInterface);
    $user->setPassword(trim((string) $form_state->getValue('pass')));
    $user->save();
    $ip = $this->requests->getCurrentRequest()->getClientIp();
    foreach ([$user->id(), $user->id() . '-' . $ip] as $identifier) {
      $this->flood->clear('user.failed_login_user', $identifier);
      $this->flood->clear('user.http_login', $identifier);
    }
    $this->flood->clear('user.password_request_user', $user->id());
    $this->loginFinalizer->finalizeLogin($user);
    $form_state->setRedirect('impeccabyte_site.password_saved');
  }

  /**
   * Done for the day?
   */
  #[Hook('form_user_logout_confirm_alter')]
  public function logout(array &$form): void {
    $this->page($form, [
      'heading' => $this->t('Done for the day?'),
      'lead' => $this->t('Log out and we’ll lock up. You’ll need your username and password to get back in.'),
      'art' => 'account-closing',
      'background' => 'ink',
    ]);
    unset($form['#title'], $form['description']);
    $form['actions']['cancel'] = [
      '#type' => 'link',
      '#title' => $this->t('Stay logged in'),
      '#url' => Url::fromRoute('entity.user.edit_form', ['user' => $this->currentUser->id()]),
      '#attributes' => ['class' => ['ib-btn', 'ib-btn--lg', 'ib-btn--line']],
      '#weight' => 10,
    ];
    $form['#submit'][] = [self::class, 'afterLogout'];
  }

  /**
   * Goes back to the log-in page.
   */
  public static function afterLogout(array &$form, FormStateInterface $form_state): void {
    $form_state->setRedirect('user.login');
  }

  /**
   * Accounts: your own, and everyone else's in the admin panel.
   */
  #[Hook('form_user_form_alter')]
  public function account(array &$form, FormStateInterface $form_state): void {
    $user = $form_state->getFormObject()->getEntity();
    if ((int) $user->id() !== (int) $this->currentUser->id()) {
      if (isset($form['account']['pass'])) {
        $form['account']['pass']['#element_validate'][] = [self::class, 'checkPair'];
      }
      return;
    }
    $form['#theme'] = 'impeccabyte_account_edit';
    $form['#after_build'][] = [self::class, 'hidePath'];
    $form['#attributes']['novalidate'] = TRUE;
    if (isset($form['field_name']['widget'][0]['value'])) {
      $form['field_name']['widget'][0]['value']['#required'] = TRUE;
      $form['field_name']['widget'][0]['value']['#description'] = '';
      $form['field_name']['widget'][0]['value']['#required_error'] = $this->t('Enter your name.');
      $form['field_name']['widget'][0]['value']['#attributes']['autocomplete'] = 'name';
    }
    $account = &$form['account'];
    $account['mail']['#description'] = $this->t('To change this, enter your current password below too.');
    $account['mail']['#required_error'] = $this->t('Enter an email address, like name@example.com.');
    $account['mail']['#attributes']['autocomplete'] = 'email';
    $account['current_pass']['#description'] = '';
    $account['current_pass']['#attributes']['autocomplete'] = 'current-password';
    $account['pass'] = [
      '#type' => 'password',
      '#title' => $this->t('New password'),
      '#description' => $this->t('At least @n characters.', ['@n' => self::LENGTH]),
      '#maxlength' => 128,
      '#attributes' => ['autocomplete' => 'new-password'],
      '#element_validate' => [[self::class, 'checkLength']],
    ];
    $form['change'] = $form['actions']['submit'];
    $form['change']['#value'] = $this->t('Change password');
    $form['change']['#name'] = 'change';
    unset($form['change']['#button_type'], $form['actions']['submit']['#button_type']);
    // There is one language, and the site keeps the time in Texas.
    $form['language']['#access'] = FALSE;
    $form['timezone']['#access'] = FALSE;
    $form['actions']['delete']['#access'] = FALSE;
    // Only administrators get the last part.
    $form['#site_settings'] = $this->currentUser->hasPermission('administer users');
    $account['roles']['#access'] = $form['#site_settings'] && ($account['roles']['#access'] ?? FALSE);
    $account['name']['#access'] = $form['#site_settings'];
    $account['status']['#access'] = FALSE;
    $account['notify']['#access'] = FALSE;
  }

  /**
   * Leaves out the address of the profile, which nobody visits.
   */
  public static function hidePath(array $form): array {
    if (isset($form['path'])) {
      $form['path']['#access'] = FALSE;
    }
    return $form;
  }

  /**
   * Checks the length of a password that someone sets for another person.
   */
  public static function checkPair(array &$element, FormStateInterface $form_state): void {
    $value = $element['#value'];
    $length = mb_strlen(trim((string) (is_array($value) ? ($value['pass1'] ?? '') : $value)));
    if ($length && $length < self::LENGTH) {
      $form_state->setError($element, t('Use at least @n characters. This one has @count.', ['@n' => self::LENGTH, '@count' => $length]));
    }
  }

  /**
   * The same rule for new accounts.
   */
  #[Hook('form_user_register_form_alter')]
  public function register(array &$form): void {
    if (isset($form['account']['pass'])) {
      $form['account']['pass']['#element_validate'][] = [self::class, 'checkPair'];
    }
    // The welcome email has the link to choose a password.
    if (isset($form['account']['notify'])) {
      $form['account']['notify']['#default_value'] = TRUE;
    }
  }

  /**
   * Calls people by their name instead of their username.
   */
  #[Hook('user_format_name_alter')]
  public function displayName(mixed &$name, AccountInterface $account): void {
    if ($account->isAnonymous()) {
      return;
    }
    $user = $account instanceof UserInterface ? $account : $this->entityTypeManager->getStorage('user')->load($account->id());
    if ($user instanceof UserInterface && $user->hasField('field_name') && !$user->get('field_name')->isEmpty()) {
      $name = $user->get('field_name')->value;
    }
  }

  /**
   * Puts a form next to its drawing.
   */
  private function page(array &$form, array $page): void {
    $form['#theme'] = 'impeccabyte_account';
    $form['#page'] = $page;
    $form['#attributes']['novalidate'] = TRUE;
    $form['actions']['submit']['#button_type'] = 'primary';
  }

}
