<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * The headings and lines that repeat on many pages.
 */
final class WordingForm extends ConfigFormBase {

  private const NAME = 'impeccabyte_site.wording';

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'impeccabyte_site_wording';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return [self::NAME];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $target = static fn (string $key): string => self::NAME . ":$key";
    $form['service'] = [
      '#type' => 'details',
      '#title' => $this->t('Every service page'),
      '#open' => TRUE,
    ];
    foreach ([
      'receipt_heading' => $this->t('Heading of the receipt'),
      'price_label' => $this->t('Words before the price on the receipt'),
      'needs_heading' => $this->t('Heading of the checklist'),
      'questions_heading' => $this->t('Heading of the questions'),
      'related_heading' => $this->t('Heading of the related services'),
      'closing_heading' => $this->t('Heading at the end of the page'),
    ] as $key => $label) {
      $form['service'][$key] = [
        '#type' => 'textfield',
        '#title' => $label,
        '#required' => TRUE,
        '#config_target' => $target($key),
      ];
    }
    $form['service']['closing_heading']['#description'] = $this->t('A service can have its own heading and buttons instead.');
    $form['service']['closing_services'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Button to all services'),
      '#description' => $this->t('It goes to the page of the service category.'),
      '#required' => TRUE,
      '#config_target' => $target('closing_services'),
    ];
    $form['service']['closing_contact'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Contact button'),
      '#required' => TRUE,
      '#config_target' => $target('closing_contact'),
    ];
    $form['service']['closing_contact_url'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Where the contact button goes'),
      '#required' => TRUE,
      '#description' => $this->t('Start a page on this site with "internal:/", such as internal:/about. Other links start with https:// or mailto:.'),
      '#config_target' => $target('closing_contact_url'),
    ];
    $form['contact'] = [
      '#type' => 'textarea',
      '#rows' => 2,
      '#title' => $this->t('Line under every list of questions'),
      '#description' => $this->t('Links and bold text are allowed.'),
      '#config_target' => $target('contact'),
    ];
    $form['company'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Company name in the footer'),
      '#required' => TRUE,
      '#config_target' => $target('company'),
    ];
    $groups = [
      'guides' => [$this->t('Guides'), [
        'guide_contents' => [$this->t('Heading of the contents')],
        'guide_short' => [$this->t('Heading of the short version')],
        'guide_sources' => [$this->t('Heading of the sources')],
        'guide_checked' => [$this->t('Line above the sources'), $this->t('[date] becomes the date of the check.')],
        'guide_disclaimer' => [$this->t('Line under the sources of legal, tax and fee guides')],
        'guide_unwritten' => [$this->t('Line on a guide without text')],
        'guide_question' => [$this->t('Question at the end')],
        'guide_yes' => [$this->t('Answer to Yes')],
        'guide_no' => [$this->t('Answer to Not really')],
        'guide_related' => [$this->t('Heading of the related guides')],
      ]],
      'search' => [$this->t('Search'), [
        'search_heading' => [$this->t('Heading when the site search finds nothing')],
        'search_text' => [$this->t('Text when the site search finds nothing')],
        'guide_search_heading' => [$this->t('Heading when the guide search finds nothing')],
        'guide_search_text' => [$this->t('Text when the guide search finds nothing')],
      ]],
      'signup' => [$this->t('Email sign-up'), [
        'signup_heading' => [$this->t('Heading')],
        'signup_lead' => [$this->t('Introduction')],
        'signup_closed' => [$this->t('Message while sign-up is not connected')],
        'signup_form' => [$this->t('HubSpot form ID'), $this->t('In HubSpot, open the form and copy the long code in its address. Empty it to close the sign-up.'), FALSE],
      ]],
      'hubspot' => [$this->t('HubSpot'), [
        'signup_portal' => [$this->t('Account number'), $this->t('Every form on the site comes from this account. While it is empty, pages show an email address in place of a form.'), FALSE],
        'hubspot_region' => [$this->t('Region'), $this->t('The short code in the embed snippet of a form, such as na2.'), FALSE],
        'hubspot_scheduler' => [$this->t('Address of the meeting calendar'), $this->t('In HubSpot, open Meetings and copy the link of the calendar.'), FALSE],
      ]],
      'legal' => [$this->t('Legal pages'), [
        'legal_token' => [$this->t('GetTerms token'), $this->t('The long code in the embed snippet from GetTerms. While it is empty, the legal pages show their own text.'), FALSE],
        'cookie_banner' => [$this->t('GetTerms cookie banner ID'), $this->t('The long code in the addresses of the banner snippet. Empty it to take the banner off the site.'), FALSE],
        'legal_blocked' => [$this->t('Line under a policy'), $this->t('Links are allowed.')],
      ]],
      'other' => [$this->t('Dashboard and emails'), [
        'dashboard_url' => [$this->t('Address of the customer dashboard'), $this->t('Every "Go to your dashboard" link goes here. While it is empty, they go to the front page.'), FALSE],
        'mail_address' => [$this->t('Company name and address under every email'), NULL, FALSE],
      ]],
    ];
    foreach ($groups as $group => [$title, $fields]) {
      $form[$group] = ['#type' => 'details', '#title' => $title];
      foreach ($fields as $key => $field) {
        [$label, $help, $required] = $field + [NULL, NULL, TRUE];
        $form[$group][$key] = [
          '#type' => 'textfield',
          '#maxlength' => 400,
          '#title' => $label,
          '#description' => $help,
          '#required' => $required,
          '#config_target' => $target($key),
        ];
      }
    }
    $form['other']['dashboard_url']['#type'] = 'url';
    $form['hubspot']['hubspot_scheduler']['#type'] = 'url';
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);
    if (!preg_match('~^(internal:/|https?://|mailto:|tel:)~', (string) $form_state->getValue('closing_contact_url'))) {
      $form_state->setErrorByName('closing_contact_url', $this->t('Start the link with internal:/, https:// or mailto:.'));
    }
    if (!$form_state->isValueEmpty('signup_portal') && !ctype_digit((string) $form_state->getValue('signup_portal'))) {
      $form_state->setErrorByName('signup_portal', $this->t('The account number only has digits.'));
    }
    foreach (['signup_form' => '/^[0-9a-f-]{36}$/i', 'cookie_banner' => '/^[0-9a-f-]{36}$/i', 'legal_token' => '/^[\w-]+$/', 'hubspot_region' => '/^[a-z]+\d*$/'] as $key => $pattern) {
      if (!$form_state->isValueEmpty($key) && !preg_match($pattern, (string) $form_state->getValue($key))) {
        $form_state->setErrorByName($key, $this->t('That does not look like the right code. Copy it again, without spaces or quotes.'));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    parent::submitForm($form, $form_state);
    // The address of HubSpot's script holds the account number.
    \Drupal::service('library.discovery')->clear();
  }

}
