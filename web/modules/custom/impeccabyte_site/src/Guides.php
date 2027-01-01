<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site;

use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Drupal\taxonomy\TermInterface;

/**
 * The lists and pages of the guides.
 */
final class Guides {

  /**
   * How many guides the front page of the guides holds at most.
   */
  private const LATEST = 60;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly Presenter $presenter,
  ) {}

  /**
   * The page of one guide.
   */
  public function guide(NodeInterface $node, CacheableMetadata $cache): array {
    $data = $this->presenter->entity($node, $cache);
    $wording = $this->wording($cache);
    $contents = [];
    foreach ($data['parts'] as &$part) {
      if ($part['bundle'] === 'part_text') {
        $part['note'] = $this->text((string) $part['note'], $contents);
      }
      elseif ($part['bundle'] === 'part_offer' && $part['service']) {
        $part['text'] = str_replace('[price]', $part['service']['price'], $part['text']);
      }
    }
    unset($part);
    $written = (bool) $data['parts'];
    if ($written && $data['questions']) {
      $contents['questions'] = $wording->get('questions_heading');
    }
    if ($written && $data['sources']) {
      $contents['sources'] = $wording->get('guide_sources');
    }
    $checked = $data['checked_on'] ? strtotime($data['checked_on'] . ' 12:00 UTC') : NULL;
    $related = $data['related'] ?: $this->newest($cache, $data['topic']['id'] ?? NULL, 3, (int) $node->id());
    return [
      'contents' => $contents,
      'written' => $written,
      'guides' => $this->frontLink($cache),
      'updated' => $node->getChangedTime(),
      'minutes' => $this->presenter->minutes($node),
      'checked_line' => $checked ? str_replace('[date]', \Drupal::service('date.formatter')->format($checked, 'custom', 'F j, Y', 'UTC'), (string) $wording->get('guide_checked')) : '',
      'related' => array_slice($related, 0, 3),
      'series' => $this->series($node, $cache),
      'signup' => $this->signup($cache),
      'feedback' => [
        'yes' => Url::fromRoute('impeccabyte_site.feedback', ['node' => $node->id(), 'answer' => 'yes'])->toString(),
        'no' => Url::fromRoute('impeccabyte_site.feedback', ['node' => $node->id(), 'answer' => 'no'])->toString(),
      ],
      'words' => $wording->get(),
    ] + $data;
  }

  /**
   * The page of a topic.
   */
  public function topic(TermInterface $term, CacheableMetadata $cache): array {
    $others = array_values(array_filter($this->usedTopics($cache), static fn ($topic) => $topic['id'] !== $term->id()));
    return [
      'guides' => $this->newest($cache, $term->id(), 6),
      'others' => $others,
      'inline' => $this->inline((string) $term->label()),
      'search' => $this->searchUrl($cache),
      'back' => $this->frontLink($cache),
      'signup' => $this->signup($cache),
    ] + $this->presenter->entity($term, $cache);
  }

  /**
   * The page of an author.
   */
  public function author(NodeInterface $node, CacheableMetadata $cache): array {
    $ids = $this->query($cache)->condition('field_author', $node->id())->range(0, 6)->execute();
    return [
      'guides' => array_slice($this->cards($ids, $cache), 0, 5),
      'search' => $this->searchUrl($cache),
      'back' => $this->frontLink($cache),
      'signup' => $this->signup($cache),
    ] + $this->presenter->entity($node, $cache);
  }

  /**
   * The newest guides, on one topic or on all of them.
   */
  public function newest(CacheableMetadata $cache, int|string|null $topic = NULL, int $limit = self::LATEST, ?int $not = NULL): array {
    $query = $this->query($cache)->range(0, $limit);
    if ($topic) {
      $query->condition('field_topic', $topic);
    }
    if ($not) {
      $query->condition('nid', $not, '<>');
    }
    return $this->cards($query->execute(), $cache);
  }

  /**
   * Cards for a list of guides.
   */
  public function cards(array $ids, CacheableMetadata $cache): array {
    $cards = [];
    foreach ($this->entityTypeManager->getStorage('node')->loadMultiple($ids) as $node) {
      $cache->addCacheableDependency($node);
      $cards[] = $this->presenter->guideCard($node, $cache);
    }
    return $cards;
  }

  /**
   * Every topic, in order.
   */
  public function topics(CacheableMetadata $cache): array {
    return array_map(fn (TermInterface $term) => $this->presenter->topicCard($term, $cache), $this->terms('guide_topic', $cache));
  }

  /**
   * The topics that have a published guide, in order.
   */
  public function usedTopics(CacheableMetadata $cache): array {
    return array_values(array_filter($this->topics($cache), fn (array $topic) => $this->query($cache)->condition('field_topic', $topic['id'])->range(0, 1)->execute()));
  }

  /**
   * Every kind of guide, in order.
   */
  public function kinds(CacheableMetadata $cache): array {
    return array_map(static fn (TermInterface $term) => ['id' => $term->id(), 'title' => $term->label()], $this->terms('guide_kind', $cache));
  }

  /**
   * Every word in the glossary, in order.
   */
  public function glossary(CacheableMetadata $cache): array {
    return array_map(fn (TermInterface $term) => $this->presenter->entity($term, $cache), $this->terms('glossary', $cache));
  }

  /**
   * What the sign-up band says.
   */
  public function signup(CacheableMetadata $cache): array {
    $wording = $this->wording($cache);
    return [
      'heading' => $wording->get('signup_heading'),
      'lead' => $wording->get('signup_lead'),
      'hubspot' => $this->presenter->hubspot((string) $wording->get('signup_form'), (string) $wording->get('signup_heading'), $cache),
      'closed' => $wording->get('signup_closed'),
    ];
  }

  /**
   * The link to the front page of the guides.
   */
  public function frontLink(CacheableMetadata $cache): array {
    return ['title' => t('Guides'), 'url' => $this->presenter->url(Url::fromUri('internal:/guides'), $cache)];
  }

  /**
   * The address of the guide search.
   */
  public function searchUrl(CacheableMetadata $cache): string {
    return $this->presenter->url(Url::fromUri('internal:/guides/search'), $cache);
  }

  /**
   * The series a guide belongs to, and the guide after it.
   */
  private function series(NodeInterface $node, CacheableMetadata $cache): ?array {
    $cache->addCacheTags(['node_list:series']);
    $storage = $this->entityTypeManager->getStorage('node');
    $ids = $storage->getQuery()->accessCheck(TRUE)
      ->condition('type', 'series')->condition('status', 1)
      ->condition('field_items.entity:paragraph.field_guide', $node->id())
      ->sort('nid')->range(0, 1)->execute();
    $series = $ids ? $storage->load(reset($ids)) : NULL;
    if (!$series) {
      return NULL;
    }
    $data = $this->presenter->entity($series, $cache);
    // A guide that is not published yet does not count.
    $items = array_values(array_filter($data['items'], static fn ($item) => $item['guide']));
    $at = array_search($node->id(), array_column(array_column($items, 'guide'), 'id'));
    return $at === FALSE || count($items) < 2 ? NULL : [
      'title' => $data['title'],
      'inline' => $this->inline($data['title']),
      'items' => $items,
      'current' => $at + 1,
      'next' => $items[$at + 1]['guide'] ?? NULL,
    ];
  }

  /**
   * A title inside a sentence: "Getting paid" becomes "getting paid".
   *
   * Names such as "IRS basics" stay as they are.
   */
  private function inline(string $title): string {
    return preg_match('/^\p{Lu}\p{Ll}/u', $title) ? mb_strtolower(mb_substr($title, 0, 1)) . mb_substr($title, 1) : $title;
  }

  /**
   * Text from the editor, ready for the page.
   *
   * Headings get an id and join the contents. Tables get a box that scrolls.
   */
  private function text(string $html, array &$contents): Markup {
    $dom = Html::load($html);
    $xpath = new \DOMXPath($dom);
    foreach ($xpath->query('//h2') as $heading) {
      $id = $heading->getAttribute('id') ?: Html::cleanCssIdentifier(mb_strtolower(trim($heading->textContent)));
      while (isset($contents[$id]) || in_array($id, ['questions', 'sources', 'main', ''], TRUE)) {
        $id .= '-2';
      }
      $heading->setAttribute('id', $id);
      if (!$contents) {
        $heading->setAttribute('class', 'first');
      }
      $contents[$id] = trim($heading->textContent);
    }
    foreach (iterator_to_array($xpath->query('//table')) as $table) {
      $caption = $xpath->query('.//caption', $table)->item(0);
      $box = $dom->createElement('div');
      $box->setAttribute('class', 'tw');
      $box->setAttribute('tabindex', '0');
      $box->setAttribute('role', 'region');
      $box->setAttribute('aria-label', $caption ? trim($caption->textContent) : (string) t('Table'));
      $caption?->parentNode->removeChild($caption);
      $table->setAttribute('class', 'ft');
      foreach ($xpath->query('.//thead//th', $table) as $cell) {
        $cell->setAttribute('scope', 'col');
      }
      foreach ($xpath->query('.//tbody//th', $table) as $cell) {
        $cell->setAttribute('scope', 'row');
      }
      // CKEditor wraps a table in a figure.
      $old = $table->parentNode->nodeName === 'figure' ? $table->parentNode : $table;
      $old->parentNode->replaceChild($box, $old);
      $box->appendChild($table);
    }
    // The text already went through its filter format.
    return Markup::create(Html::serialize($dom));
  }

  /**
   * A query for published guides, newest first.
   */
  private function query(CacheableMetadata $cache) {
    $cache->addCacheTags(['node_list:guide']);
    return $this->entityTypeManager->getStorage('node')->getQuery()->accessCheck(TRUE)
      ->condition('type', 'guide')->condition('status', 1)
      ->sort('created', 'DESC')->sort('nid', 'DESC');
  }

  /**
   * The published terms of a vocabulary, in order.
   */
  private function terms(string $vocabulary, CacheableMetadata $cache): array {
    $cache->addCacheTags(["taxonomy_term_list:$vocabulary"]);
    return array_values(array_filter(
      $this->entityTypeManager->getStorage('taxonomy_term')->loadTree($vocabulary, 0, 1, TRUE),
      static fn (TermInterface $term) => $term->isPublished(),
    ));
  }

  /**
   * The site wording.
   */
  private function wording(CacheableMetadata $cache): ImmutableConfig {
    $wording = $this->configFactory->get('impeccabyte_site.wording');
    $cache->addCacheableDependency($wording);
    return $wording;
  }

}
