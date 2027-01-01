<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site\Controller;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\CacheableRedirectResponse;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Database\Connection;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The small actions on guides, and the list of guides that need a check.
 */
final class GuideController extends ControllerBase {

  use AutowireTrait;

  public function __construct(
    private readonly Connection $database,
    private readonly FloodInterface $flood,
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
