<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\FieldItemInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\ParagraphInterface;
use Drupal\taxonomy\TermInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

/**
 * Turns entities into plain data for components.
 *
 * A field named field_lead becomes the variable "lead". Fields that hold one
 * value give that value, and fields that hold many give a list. Everything that
 * was read is added to the cacheable metadata.
 */
final class Presenter {

  private const DEPTH = 4;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityRepositoryInterface $entityRepository,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly Rates $rates,
    #[AutowireServiceClosure(Guides::class)]
    private readonly \Closure $guides,
    #[AutowireServiceClosure(SiteSearch::class)]
    private readonly \Closure $search,
  ) {}

  /**
   * The variables for a page section.
   */
  public function section(ParagraphInterface $paragraph, CacheableMetadata $cache): array {
    $data = $this->entity($paragraph, $cache);
    switch ($paragraph->bundle()) {
      case 'faq':
        $data['contact'] = $this->contact($cache);
        break;

      case 'rate_calculator':
        $data['rates'] = $this->rates->numbers();
        $cache->addCacheTags([Rates::CACHE_TAG]);
        break;

      case 'fee_list':
        $data['rates'] = $this->rates->simpleSale();
        $cache->addCacheTags([Rates::CACHE_TAG]);
        break;

      case 'device_catalog':
        $data += $this->devices($cache);
        break;

      case 'guides_hero':
        $data['search'] = ($this->guides)()->searchUrl($cache);
        break;

      case 'guide_topics':
        $data['topics'] = ($this->guides)()->usedTopics($cache);
        break;

      case 'guide_latest':
        $data['guides'] = ($this->guides)()->newest($cache);
        $data['topics'] = ($this->guides)()->usedTopics($cache);
        $data['search'] = ($this->guides)()->searchUrl($cache);
        break;

      case 'glossary':
        $data['words'] = ($this->guides)()->glossary($cache);
        break;

      case 'guide_signup':
        $data += ($this->guides)()->signup($cache);
        break;

      case 'guide_search':
        $data = ($this->search)()->guides($cache) + $data + ['wording' => $this->wording($cache)];
        break;

      case 'site_search':
        $data = ($this->search)()->site($cache) + $data + ['wording' => $this->wording($cache)];
        break;

      case 'request_form':
        $data['hubspot'] = $this->hubspot((string) $data['form_id'], $data['heading'], $cache);
        break;

      case 'meeting_scheduler':
        $address = (string) ($this->wording($cache)['hubspot_scheduler'] ?? '');
        $data['address'] = str_starts_with($address, 'https://') ? strtok($address, '?#') . '?embed=true' : '';
        break;

      case 'message_hero':
        $data['search_url'] = $this->url(Url::fromUri('internal:/search'), $cache);
        break;

      case 'legal_page':
        $data['wording'] = $this->wording($cache);
        $cache->addCacheContexts(['url.path']);
        $data['here'] = Url::fromRoute('<current>')->toString();
        break;
    }
    return $data;
  }

  /**
   * What the theme needs to show a form from HubSpot, or NULL without one.
   */
  public function hubspot(string $form, string $title, CacheableMetadata $cache): ?array {
    $wording = $this->wording($cache);
    $portal = (string) ($wording['signup_portal'] ?? '');
    $region = (string) ($wording['hubspot_region'] ?? '');
    return $portal && $region && $form ? ['portal' => $portal, 'region' => $region, 'form' => trim($form), 'title' => $title] : NULL;
  }

  /**
   * The variables for a service page, one list for each component.
   */
  public function service(NodeInterface $node, CacheableMetadata $cache): array {
    $data = $this->entity($node, $cache);
    $wording = $this->configFactory->get('impeccabyte_site.wording');
    $cache->addCacheableDependency($wording);
    $back = $data['category'] ? ['title' => $data['category']['title'], 'url' => $data['category']['link']['url'] ?? ''] : NULL;
    $layout = $data['layout'] ?: 'wide';
    $price = ['label' => $wording->get('price_label'), 'value' => $data['price_full'] ?: $data['price']];
    $closing = [];
    if ($back) {
      $closing[] = ['title' => $wording->get('closing_services'), 'url' => $back['url']];
    }
    $closing[] = [
      'title' => $wording->get('closing_contact'),
      'url' => $this->url(Url::fromUri($wording->get('closing_contact_url')), $cache),
    ];
    return [
      'layout' => $layout,
      'hero' => [
        'back' => $back,
        'heading' => $data['heading'] ?: $data['title'],
        'price_note' => $data['price_details'] ?: $data['price_note'],
      ] + $data,
      'receipt' => [
        'receipt_heading' => $wording->get('receipt_heading'),
        'title' => $data['title'],
        'includes' => $data['includes'],
        'totals' => array_merge([$price], $data['extras']),
        'receipt_note' => $data['receipt_note'],
        'needs_heading' => $wording->get('needs_heading'),
        'needs' => $data['needs'],
      ],
      'band' => [
        'background' => $data['band_background'] ?: 'ink',
        'heading' => $data['band_heading'],
        'lead' => $data['band_lead'],
        'items' => $data['band_points'],
      ],
      'faq' => [
        'heading' => $wording->get('questions_heading'),
        'questions' => $data['questions'],
        'contact' => $this->contact($cache),
      ],
      'related' => [
        'heading' => $wording->get('related_heading'),
        'services' => $data['services'],
      ],
      'closing' => [
        'heading' => $data['closing_heading'] ?: $wording->get('closing_heading'),
        'links' => $data['links'] ?: $closing,
        'background' => 'sunken',
        'art' => 'street-night-plain',
      ],
    ];
  }

  /**
   * The values of an entity by field name, without "field_".
   */
  public function entity(ContentEntityInterface $entity, CacheableMetadata $cache, int $depth = 0): array {
    $entity = $this->entityRepository->getTranslationFromContext($entity);
    $cache->addCacheableDependency($entity);
    $data = [
      'id' => $entity->id(),
      'title' => $entity->label(),
      'bundle' => $entity->bundle(),
    ];
    if ($entity instanceof NodeInterface && !$entity->isNew()) {
      $data['url'] = $this->url($entity->toUrl(), $cache);
    }
    if ($entity instanceof ParagraphInterface) {
      unset($data['title']);
    }
    foreach ($entity->getFields(FALSE) as $name => $items) {
      if (str_starts_with($name, 'field_')) {
        $data[substr($name, 6)] = $this->field($items, $cache, $depth);
      }
    }
    return $data;
  }

  /**
   * The value of one field.
   */
  private function field(FieldItemListInterface $items, CacheableMetadata $cache, int $depth): mixed {
    $multiple = $items->getFieldDefinition()->getFieldStorageDefinition()->isMultiple();
    $values = [];
    foreach ($items as $item) {
      if ($item->isEmpty()) {
        continue;
      }
      $value = $this->value($item, $cache, $depth);
      if ($value !== NULL) {
        $values[] = $value;
      }
    }
    return $multiple ? $values : ($values[0] ?? NULL);
  }

  /**
   * The value of one field item.
   */
  private function value(FieldItemInterface $item, CacheableMetadata $cache, int $depth): mixed {
    $type = $item->getFieldDefinition()->getType();
    switch ($type) {
      case 'boolean':
        return (bool) $item->value;

      case 'integer':
        return (int) $item->value;

      case 'link':
        return [
          'title' => $this->text((string) $item->title, $cache),
          'url' => $this->url($item->getUrl(), $cache),
          'new_tab' => $item->isExternal(),
        ];

      case 'text_long':
      case 'text_with_summary':
        $html = $item->processed;
        $cache->addCacheableDependency($item->getFieldDefinition())
          ->addCacheTags(['config:filter.format.' . $item->format]);
        return Markup::create($this->text((string) $html, $cache, TRUE));

      case 'image':
        return $this->image($item, $cache);

      case 'entity_reference':
      case 'entity_reference_revisions':
        $entity = $item->entity;
        if (!$entity instanceof ContentEntityInterface || $depth >= self::DEPTH) {
          return NULL;
        }
        $cache->addCacheableDependency($entity);
        $access = $entity->access('view', NULL, TRUE);
        assert($access instanceof AccessResultInterface);
        $cache->addCacheableDependency($access);
        if (!$access->isAllowed()) {
          return NULL;
        }
        if ($entity->getEntityTypeId() === 'media') {
          $source = $entity->getSource()->getSourceFieldDefinition($entity->get('bundle')->entity)->getName();
          $image = $entity->get($source)->first();
          return $image ? $this->image($image, $cache, $item->getEntity()->bundle() === 'device' ? 'device' : 'wide') : NULL;
        }
        // Pages that link to each other would go round in circles.
        return $this->cardFor($entity, $cache) ?? $this->entity($entity, $cache, $depth + 1);

      default:
        return $this->text((string) $item->value, $cache);
    }
  }

  /**
   * The short form of something that has a page of its own.
   */
  public function cardFor(ContentEntityInterface $entity, CacheableMetadata $cache): ?array {
    return match ($entity->bundle()) {
      'service' => $this->card($entity, $cache),
      'guide' => $this->guideCard($entity, $cache),
      'guide_topic' => $this->topicCard($entity, $cache),
      default => NULL,
    };
  }

  /**
   * What lists of guides show about one guide.
   */
  public function guideCard(NodeInterface $node, CacheableMetadata $cache): array {
    $cache->addCacheableDependency($node);
    $data = ['id' => $node->id(), 'title' => $node->label(), 'url' => $this->url($node->toUrl(), $cache), 'minutes' => $this->minutes($node)];
    foreach (['summary', 'art', 'background', 'photo', 'topic', 'kind'] as $name) {
      $data[$name] = $this->field($node->get("field_$name"), $cache, 0);
    }
    return $data;
  }

  /**
   * What lists of topics show about one topic.
   */
  public function topicCard(TermInterface $term, CacheableMetadata $cache): array {
    $cache->addCacheableDependency($term);
    return [
      'id' => $term->id(),
      'title' => $term->label(),
      'url' => $this->url($term->toUrl(), $cache),
      'background' => $term->get('field_background')->value,
      'art' => $term->get('field_art')->value,
    ];
  }

  /**
   * How long a guide takes to read: 200 words a minute.
   */
  public function minutes(NodeInterface $node): int {
    $text = '';
    foreach ($node->get('field_parts')->referencedEntities() as $part) {
      foreach (['note', 'heading', 'text', 'lines'] as $name) {
        foreach ($part->hasField("field_$name") ? $part->get("field_$name") : [] as $item) {
          $text .= ' ' . $item->value;
        }
      }
    }
    if ($text === '') {
      return (int) $node->get('field_minutes')->value;
    }
    foreach ($node->get('field_questions')->referencedEntities() as $question) {
      $text .= ' ' . $question->label() . ' ' . $question->get('field_answer')->value;
    }
    foreach ($node->get('field_takeaways') as $item) {
      $text .= ' ' . $item->value;
    }
    return max(1, (int) round(count(preg_split('/\s+/u', trim(strip_tags(str_replace('<', ' <', $text))))) / 200));
  }

  /**
   * What lists of services show about one service.
   */
  private function card(NodeInterface $node, CacheableMetadata $cache): array {
    $data = ['title' => $node->label(), 'url' => $this->url($node->toUrl(), $cache)];
    foreach (['summary', 'price', 'price_note', 'art_small', 'art_wide'] as $name) {
      $data[$name] = $this->field($node->get("field_$name"), $cache, self::DEPTH);
    }
    return $data;
  }

  /**
   * Every published device, with the types and brands in use.
   */
  private function devices(CacheableMetadata $cache): array {
    $cache->addCacheTags(['node_list:device', 'taxonomy_term_list:device_type', 'taxonomy_term_list:device_brand']);
    $storage = $this->entityTypeManager->getStorage('node');
    $ids = $storage->getQuery()->accessCheck(TRUE)
      ->condition('type', 'device')
      ->condition('status', 1)
      ->sort('field_weight')
      ->sort('title')
      ->execute();
    $devices = [];
    foreach ($storage->loadMultiple($ids) as $node) {
      $devices[] = $this->entity($node, $cache);
    }
    $used = static fn (string $key): array => array_filter(array_column(array_column($devices, $key), 'id'));
    return [
      'devices' => $devices,
      'types' => $this->terms('device_type', $used('type'), $cache),
      'brands' => $this->terms('device_brand', $used('brand'), $cache),
    ];
  }

  /**
   * The terms of a vocabulary that are in use, in order.
   */
  private function terms(string $vocabulary, array $used, CacheableMetadata $cache): array {
    $terms = $this->entityTypeManager->getStorage('taxonomy_term')->loadTree($vocabulary, 0, 1, TRUE);
    $terms = array_filter($terms, static fn ($term) => in_array($term->id(), $used));
    return array_values(array_map(fn ($term) => $this->entity($term, $cache), $terms));
  }

  /**
   * An image at a size that suits the page.
   */
  private function image(FieldItemInterface $item, CacheableMetadata $cache, string $size_name = 'wide'): ?array {
    $file = $item->entity;
    if (!$file) {
      return NULL;
    }
    $cache->addCacheableDependency($file);
    $uri = $file->getFileUri();
    $size = ['width' => (int) $item->width, 'height' => (int) $item->height];
    $style = $this->entityTypeManager->getStorage('image_style')->load($size_name);
    if ($style && $style->supportsUri($uri)) {
      $cache->addCacheableDependency($style);
      $style->transformDimensions($size, $uri);
      $url = $style->buildUrl($uri);
    }
    else {
      $url = $file->createFileUrl(FALSE);
    }
    return $size + ['url' => \Drupal::service('file_url_generator')->transformRelative($url), 'alt' => (string) $item->alt];
  }

  /**
   * The headings and lines that repeat on many pages.
   */
  private function wording(CacheableMetadata $cache): array {
    $wording = $this->configFactory->get('impeccabyte_site.wording');
    $cache->addCacheableDependency($wording);
    return $wording->get();
  }

  /**
   * The line under every list of questions.
   */
  private function contact(CacheableMetadata $cache): MarkupInterface {
    $wording = $this->configFactory->get('impeccabyte_site.wording');
    $cache->addCacheableDependency($wording);
    return Markup::create('<p>' . \Drupal\Component\Utility\Xss::filter((string) $wording->get('contact')) . '</p>');
  }

  /**
   * A link as text, with its cacheable metadata.
   */
  public function url(Url $url, CacheableMetadata $cache): string {
    $generated = $url->toString(TRUE);
    $cache->addCacheableDependency($generated);
    return $generated->getGeneratedUrl();
  }

  /**
   * A text with the current rates in it.
   */
  public function text(string $text, CacheableMetadata $cache, bool $html = FALSE): string {
    if (str_contains($text, '[rate:')) {
      $cache->addCacheTags([Rates::CACHE_TAG]);
    }
    return $this->rates->replace($text, $html);
  }

}
