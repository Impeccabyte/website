<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Pager\PagerManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\node\NodeInterface;
use Drupal\search_api\Query\QueryInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Runs the two search pages on one index.
 */
final class SiteSearch {

  use StringTranslationTrait;

  private const PER_PAGE = 20;

  /**
   * The groups on the search page, with their colors.
   */
  private const GROUPS = [
    'services' => ['Services', 'sun'],
    'payments' => ['Payments', 'sage'],
    'guides' => ['Guides', 'mist'],
    'company' => ['Company', 'coral'],
  ];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly RequestStack $requests,
    private readonly PagerManagerInterface $pagers,
    private readonly Guides $guides,
    private readonly Presenter $presenter,
    #[Autowire(service: 'logger.channel.impeccabyte_site')]
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * The guide search: words, topics and kinds.
   */
  public function guides(CacheableMetadata $cache): array {
    $cache->addCacheContexts(['url.query_args:q', 'url.query_args:topic', 'url.query_args:kind', 'url.query_args:page', 'url.path']);
    $words = $this->words();
    $picked = ['topic' => $this->numbers('topic'), 'kind' => $this->numbers('kind')];
    [$nodes, $count] = $this->run($cache, $words, static function (QueryInterface $query) use ($picked): void {
      $query->addCondition('type', 'guide');
      foreach ($picked as $field => $ids) {
        if ($ids) {
          $query->addCondition($field, $ids, 'IN');
        }
      }
    });
    $mark = static fn (array $options, string $name) => array_map(static fn ($option) => $option + ['on' => in_array((int) $option['id'], $picked[$name], TRUE)], $options);
    return [
      'q' => $words,
      'topics' => $mark($this->guides->topics($cache), 'topic'),
      'kinds' => $mark($this->guides->kinds($cache), 'kind'),
      'dirty' => $words !== '' || $picked['topic'] || $picked['kind'],
      'count' => $words === ''
        ? $this->formatPlural($count, '1 guide', '@count guides')
        : $this->formatPlural($count, '1 guide for “@words”', '@count guides for “@words”', ['@words' => $words]),
      'guides' => array_map(fn (NodeInterface $node) => $this->presenter->guideCard($node, $cache), $nodes),
      'pager' => ['#type' => 'pager'],
      'signup' => $this->guides->signup($cache),
      'back' => $this->guides->frontLink($cache),
      'action' => $this->guides->searchUrl($cache),
    ];
  }

  /**
   * The site search: words, and one group or all of them.
   */
  public function site(CacheableMetadata $cache): array {
    $cache->addCacheContexts(['url.query_args:q', 'url.query_args:in', 'url.query_args:page', 'url.path']);
    $words = $this->words();
    $in = $this->requests->getCurrentRequest()->query->all()['in'] ?? '';
    $in = is_string($in) && isset(self::GROUPS[$in]) ? $in : '';
    $count = 0;
    $nodes = [];
    if ($words !== '' || $in) {
      [$nodes, $count] = $this->run($cache, $words, static function (QueryInterface $query) use ($in): void {
        $query->addCondition('search_group', 'hidden', '<>');
        if ($in === 'guides') {
          $query->addCondition('type', 'guide');
        }
        elseif ($in === 'services') {
          $any = $query->createConditionGroup('OR');
          $any->addCondition('type', 'service')->addCondition('search_group', 'services');
          $query->addConditionGroup($any);
        }
        elseif ($in) {
          $query->addCondition('search_group', $in);
        }
      });
    }
    $results = [];
    foreach ($nodes as $node) {
      $cache->addCacheableDependency($node);
      $group = match ($node->bundle()) {
        'guide' => 'guides',
        'service' => 'services',
        default => $node->get('field_search_group')->value ?: 'company',
      };
      [$label, $color] = self::GROUPS[$group] ?? self::GROUPS['company'];
      $card = $node->bundle() === 'page' ? NULL : $this->presenter->cardFor($node, $cache);
      $text = ($card['summary'] ?? NULL) ?: $node->get('field_summary')->value ?: ($node->hasField('field_lead') ? $node->get('field_lead')->value : '');
      $text = $this->presenter->text((string) $text, $cache);
      if ($node->bundle() === 'service' && $card['price']) {
        $text = rtrim((string) $text, '.') . '. ' . trim($card['price'] . ' ' . $card['price_note']) . '.';
      }
      $results[] = [
        // phpcs:ignore Drupal.Semantics.FunctionT.NotLiteralString
        'group' => $this->t($label),
        'background' => $color,
        'title' => $node->label(),
        'url' => $this->presenter->url($node->toUrl(), $cache),
        'text' => $text,
      ];
    }
    $groups = [['title' => $this->t('Everything'), 'id' => '', 'on' => $in === '']];
    foreach (self::GROUPS as $id => [$label]) {
      // phpcs:ignore Drupal.Semantics.FunctionT.NotLiteralString
      $groups[] = ['title' => $this->t($label), 'id' => $id, 'on' => $in === $id];
    }
    return [
      'q' => $words,
      'in' => $in,
      'searched' => $words !== '' || $in !== '',
      'groups' => $groups,
      'count' => match (TRUE) {
        $words !== '' => $this->formatPlural($count, '1 result for “@words”', '@count results for “@words”', ['@words' => $words]),
        $in !== '' => $this->formatPlural($count, '1 result', '@count results'),
        default => '',
      },
      'results' => $results,
      'pager' => ['#type' => 'pager'],
      'action' => $this->requests->getCurrentRequest()->getBaseUrl() . '/search',
    ];
  }

  /**
   * Asks the index, and sets up the page numbers.
   *
   * @return array{\Drupal\node\NodeInterface[], int}
   *   The nodes on this page, and how many there are in all.
   */
  private function run(CacheableMetadata $cache, string $words, callable $narrow): array {
    $cache->addCacheTags(['node_list', 'search_api_list:site']);
    $index = $this->entityTypeManager->getStorage('search_api_index')->load('site');
    if (!$index || !$index->status()) {
      return [[], 0];
    }
    $page = $this->pagers->findPage();
    try {
      $query = $index->query(['limit' => self::PER_PAGE, 'offset' => $page * self::PER_PAGE]);
      $query->setParseMode(\Drupal::service('plugin.manager.search_api.parse_mode')->createInstance('terms'));
      if ($words !== '') {
        $query->keys($words)->sort('search_api_relevance', 'DESC');
      }
      $query->sort('created', 'DESC');
      $narrow($query);
      $found = $query->execute();
    }
    catch (\Exception $error) {
      $this->logger->error('The search did not run: @message', ['@message' => $error->getMessage()]);
      $cache->setCacheMaxAge(0);
      return [[], 0];
    }
    $nodes = [];
    foreach ($found->getResultItems() as $item) {
      $node = $item->getOriginalObject()?->getValue();
      if ($node instanceof NodeInterface && $node->access('view')) {
        $nodes[] = $node;
      }
    }
    $count = (int) $found->getResultCount();
    $this->pagers->createPager($count, self::PER_PAGE);
    return [$nodes, $count];
  }

  /**
   * What the visitor typed.
   */
  private function words(): string {
    $words = $this->requests->getCurrentRequest()->query->all()['q'] ?? '';
    return is_string($words) ? trim(mb_substr($words, 0, 100)) : '';
  }

  /**
   * The ids the visitor ticked.
   */
  private function numbers(string $name): array {
    $values = $this->requests->getCurrentRequest()->query->all()[$name] ?? [];
    return array_values(array_filter(array_map('intval', array_filter((array) $values, 'is_scalar'))));
  }

}
