<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site\Controller;

use Drupal\Component\Utility\EmailValidatorInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\CacheableRedirectResponse;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Database\Connection;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The small actions on guides, and the list of guides that need a check.
 */
final class GuideController extends ControllerBase {

  use AutowireTrait;

  public function __construct(
    private readonly Connection $database,
    private readonly FloodInterface $flood,
    private readonly ClientInterface $http,
    private readonly EmailValidatorInterface $emails,
  ) {}

  /**
   * Counts one answer to "Did this help?".
   */
  public function feedback(NodeInterface $node, string $answer): JsonResponse {
    // Ten answers an hour from one connection is plenty.
    if ($node->bundle() === 'guide' && $node->isPublished() && $this->flood->isAllowed('impeccabyte_feedback', 10)) {
      $this->flood->register('impeccabyte_feedback');
      $this->database->merge('impeccabyte_feedback')
        ->keys(['nid' => $node->id(), 'answer' => $answer])
        ->fields(['total' => 1])
        ->expression('total', 'total + 1')
        ->execute();
    }
    return new JsonResponse(['ok' => TRUE]);
  }

  /**
   * Hands an email address to HubSpot.
   */
  public function signup(Request $request): Response {
    $wording = $this->config('impeccabyte_site.wording');
    $email = $request->request->all()['email'] ?? '';
    $email = is_string($email) ? trim($email) : '';
    [$portal, $form] = [(string) $wording->get('signup_portal'), (string) $wording->get('signup_form')];
    $trap = $request->request->all()['website'] ?? '';
    $ok = FALSE;
    if (!$this->emails->isValid($email)) {
      $text = $this->t('Enter an email address, like name@example.com.');
    }
    elseif ($portal === '' || $form === '') {
      $text = $wording->get('signup_closed');
    }
    elseif (!$this->flood->isAllowed('impeccabyte_signup', 5)) {
      $text = $this->t('That was a lot of tries. Please wait an hour and try again.');
    }
    else {
      $this->flood->register('impeccabyte_signup');
      $ok = TRUE;
      // Only programs fill in the hidden field.
      if ($trap === '') {
        try {
          $this->http->request('POST', 'https://api.hsforms.com/submissions/v3/integration/submit/' . rawurlencode($portal) . '/' . rawurlencode($form), [
            'json' => ['fields' => [['objectTypeId' => '0-1', 'name' => 'email', 'value' => $email]]],
            'timeout' => 8,
          ]);
        }
        catch (GuzzleException $error) {
          // The message can hold the address, so only the code is kept.
          $this->getLogger('impeccabyte_site')->error('HubSpot did not take a sign-up. Code: @code', ['@code' => $error->getCode()]);
          $ok = FALSE;
        }
      }
      $text = $ok ? $wording->get('signup_done') : $this->t('That didn’t go through. Please try again in a few minutes.');
    }
    if (str_contains((string) $request->headers->get('Accept'), 'application/json')) {
      return new JsonResponse(['ok' => $ok, 'text' => (string) $text]);
    }
    $ok ? $this->messenger()->addStatus($text) : $this->messenger()->addWarning($text);
    return new RedirectResponse(Url::fromUri('internal:/guides')->toString(), 303);
  }

  /**
   * Sends people to the dashboard, wherever that lives.
   */
  public function dashboard(): Response {
    $wording = $this->config('impeccabyte_site.wording');
    $url = (string) $wording->get('dashboard_url');
    $cache = CacheableMetadata::createFromObject($wording);
    $response = $url !== '' ? new TrustedRedirectResponse($url, 302) : new CacheableRedirectResponse(Url::fromRoute('<front>')->setAbsolute()->toString(TRUE)->getGeneratedUrl(), 302);
    return $response->addCacheableDependency($cache);
  }

  /**
   * Lists the guides, the ones due for a check first.
   */
  public function overview(): array {
    $storage = $this->entityTypeManager()->getStorage('node');
    $ids = $storage->getQuery()->accessCheck(TRUE)->condition('type', 'guide')->sort('created', 'DESC')->execute();
    $votes = [];
    foreach ($this->database->select('impeccabyte_feedback', 'f')->fields('f')->execute() as $row) {
      $votes[$row->nid][$row->answer] = (int) $row->total;
    }
    $today = date('Y-m-d', \Drupal::time()->getRequestTime());
    $rows = [];
    $states = \Drupal::service('content_moderation.moderation_information');
    foreach ($storage->loadMultiple($ids) as $node) {
      assert($node instanceof NodeInterface);
      // A newer draft may wait behind the published version.
      $latest = $storage->loadRevision($storage->getLatestRevisionId($node->id())) ?? $node;
      $due = $latest->get('field_review_due')->value;
      $workflow = $states->getWorkflowForEntity($latest);
      $notes = [];
      if ($latest->get('field_parts')->isEmpty()) {
        $notes[] = $this->t('No text yet');
      }
      if ($latest->get('field_needs_check')->value && $latest->get('field_checked_by')->isEmpty()) {
        $notes[] = $this->t('Not checked yet');
      }
      if ($due && $due <= $today) {
        $notes[] = $this->t('Due for a check');
      }
      $rows[] = [
        'sort' => [$due && $due <= $today ? 0 : ($notes ? 1 : 2), $due ?: '9999'],
        'data' => [
          ['data' => $node->access('update') ? $node->toLink(NULL, 'edit-form') : $node->toLink()],
          $workflow?->getTypePlugin()->getState($latest->get('moderation_state')->value)->label() ?? '',
          implode(', ', array_map('strval', $notes)),
          $latest->get('field_checked_on')->value ?? '',
          $due ?? '',
          $votes[$node->id()]['yes'] ?? 0,
          $votes[$node->id()]['no'] ?? 0,
        ],
      ];
    }
    usort($rows, static fn ($a, $b) => $a['sort'] <=> $b['sort']);
    return [
      '#type' => 'table',
      '#header' => [$this->t('Guide'), $this->t('State'), $this->t('To do'), $this->t('Checked on'), $this->t('Check again by'), $this->t('Helped'), $this->t('Did not help')],
      '#rows' => array_map(static fn ($row) => $row['data'], $rows),
      '#empty' => $this->t('No guides yet.'),
      '#cache' => ['max-age' => 0],
    ];
  }

}
