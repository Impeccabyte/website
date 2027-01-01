<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site\Hook;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Markup;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Drupal\taxonomy\TermInterface;

/**
 * What search engines see, and what a guide needs before it goes live.
 */
final class PublishHooks {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly RouteMatchInterface $route,
    private readonly Connection $database,
  ) {}

  /**
   * Checks guides on save.
   */
  #[Hook('entity_type_alter')]
  public function entityTypes(array &$types): void {
    $types['node']->addConstraint('GuideCheck');
  }

  /**
   * Drops the answers that belong to a deleted guide.
   */
  #[Hook('node_delete')]
  public function nodeDelete(NodeInterface $node): void {
    if ($node->bundle() === 'guide') {
      $this->database->delete('impeccabyte_feedback')->condition('nid', $node->id())->execute();
    }
  }

  /**
   * Keeps some pages out of search engines, and describes guides to them.
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    $node = $this->route->getParameter('node');
    $name = (string) $this->route->getRouteName();
    if (!$node instanceof NodeInterface || $name !== 'entity.node.canonical') {
      $term = $name === 'entity.taxonomy_term.canonical' ? $this->route->getParameter('taxonomy_term') : NULL;
      if ($term instanceof TermInterface) {
        CacheableMetadata::createFromRenderArray($attachments)->addCacheTags(['node_list:guide'])->applyTo($attachments);
      }
      if ($term instanceof TermInterface && $this->isEmpty($term->id())) {
        $this->hide($attachments);
      }
      if (str_starts_with($name, 'user.') || str_starts_with($name, 'impeccabyte_site.password')) {
        $this->hide($attachments);
      }
      return;
    }
    $cache = CacheableMetadata::createFromRenderArray($attachments)->addCacheableDependency($node);
    if ($this->isHidden($node)) {
      $this->hide($attachments);
    }
    elseif ($node->bundle() === 'guide') {
      $author = $node->get('field_author')->entity;
      $cache->addCacheableDependency($author);
      $data = [
        '@context' => 'https://schema.org',
        '@type' => 'Article',
        'headline' => $node->label(),
        'description' => $node->get('field_summary')->value,
        'datePublished' => gmdate('c', (int) $node->getCreatedTime()),
        'dateModified' => gmdate('c', (int) $node->getChangedTime()),
        'mainEntityOfPage' => $node->toUrl('canonical', ['absolute' => TRUE])->toString(TRUE)->getGeneratedUrl(),
        'publisher' => ['@type' => 'Organization', 'name' => 'Impeccabyte', 'url' => Url::fromRoute('<front>', [], ['absolute' => TRUE])->toString(TRUE)->getGeneratedUrl()],
      ];
      if ($author) {
        $data['author'] = ['@type' => 'Person', 'name' => $author->label(), 'url' => $author->toUrl('canonical', ['absolute' => TRUE])->toString(TRUE)->getGeneratedUrl()];
      }
      $attachments['#attached']['html_head'][] = [
        [
          '#type' => 'html_tag',
          '#tag' => 'script',
          '#attributes' => ['type' => 'application/ld+json'],
          // Json::encode() escapes < and >, so the text cannot end the script.
          '#value' => Markup::create(Json::encode($data)),
        ],
        'impeccabyte_article',
      ];
    }
    $cache->applyTo($attachments);
  }

  /**
   * Keeps the same pages out of the site map.
   */
  #[Hook('simple_sitemap_links_alter')]
  public function sitemapLinks(array &$links): void {
    $storage = $this->entityTypeManager->getStorage('node');
    foreach ($links as $key => $link) {
      $info = $link['meta']['entity_info'] ?? [];
      if (($info['entity_type'] ?? '') === 'node' && ($node = $storage->load($info['id'])) && $this->isHidden($node)) {
        unset($links[$key]);
      }
      elseif (($info['entity_type'] ?? '') === 'taxonomy_term' && $this->isEmpty($info['id'])) {
        unset($links[$key]);
      }
    }
  }

  /**
   * Whether a page should stay out of search engines.
   */
  private function isHidden(NodeInterface $node): bool {
    return match ($node->bundle()) {
      'page' => $node->get('field_search_group')->value === 'hidden',
      // A guide without text has nothing to find yet.
      'guide' => $node->get('field_parts')->isEmpty(),
      default => FALSE,
    };
  }

  /**
   * Whether a topic has no published guide yet.
   */
  private function isEmpty(int|string $topic): bool {
    return !$this->entityTypeManager->getStorage('node')->getQuery()->accessCheck(FALSE)
      ->condition('type', 'guide')->condition('status', 1)->condition('field_topic', $topic)
      ->range(0, 1)->execute();
  }

  /**
   * Asks search engines to skip a page.
   */
  private function hide(array &$attachments): void {
    $attachments['#attached']['html_head'][] = [
      ['#tag' => 'meta', '#attributes' => ['name' => 'robots', 'content' => 'noindex']],
      'impeccabyte_noindex',
    ];
  }

}
