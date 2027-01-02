<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site\StringTranslation;

use Drupal\Component\Gettext\PoItem;
use Drupal\Core\StringTranslation\Translator\TranslatorInterface;

/**
 * Says a few of Drupal's own messages in the words of this site.
 */
final class PlainWords implements TranslatorInterface {

  private const WORDS = [
    'Site under maintenance' => 'We’re putting the site back together',
    'Login failed' => 'Too many tries',
    'The changes have been saved.' => 'Your changes are saved.',
    'Unrecognized username or password. <a href=":password">Forgot your password?</a>' => 'That username and password don’t match. Check both, or <a href=":password">reset your password</a>.',
    // The same words as for a wrong password, so nobody can find out which
    // accounts exist.
    'The username %name has not been activated or is blocked.' => 'That username and password don’t match. If you think your account is paused, ask whoever manages the website.',
    'You have tried to use a one-time login link that has expired. Request a new one using the form below.' => 'That link has expired or was already used. Ask for a new one below.',
    'You have tried to use a one-time login link that has either been used or is no longer valid. Request a new one using the form below.' => 'That link has expired or was already used. Ask for a new one below.',
    'Too many password recovery requests from your IP address. It is temporarily blocked. Try again later or contact the site administrator.' => 'We’ve had too many requests from your connection. Try again later, or ask whoever manages the website.',
    'The username or email address is invalid.' => 'Enter an email address, like name@example.com.',
    'The email address %mail is not valid. Use the format user@example.com.' => 'Enter an email address, like name@example.com.',
    'The email address %mail is not valid.' => 'Enter an email address, like name@example.com.',
    'Your current password is missing or incorrect; it\'s required to change the %name.' => 'Your current password is missing or doesn’t match. We need it to change this.',
  ];

  private const PLURALS = [
    ['1 error has been found: ', '@count errors have been found: ', 'We couldn’t send the form. One answer needs another look: ', 'We couldn’t send the form. @count answers need another look: '],
  ];

  /**
   * {@inheritdoc}
   */
  public function getStringTranslation($langcode, $string, $context): string|false {
    if ($context !== '') {
      return FALSE;
    }
    foreach (self::PLURALS as [$one, $many, $new_one, $new_many]) {
      if ($string === $one . PoItem::DELIMITER . $many) {
        return $new_one . PoItem::DELIMITER . $new_many;
      }
    }
    return self::WORDS[$string] ?? FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function reset(): void {}

}
