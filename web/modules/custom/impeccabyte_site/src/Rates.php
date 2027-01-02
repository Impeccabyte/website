<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site;

use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reads the "Rates and fees" vocabulary.
 *
 * Any text on the site can hold [rate:key], so a price changes in one place.
 */
final class Rates {

  public const CACHE_TAG = 'taxonomy_term_list:rates';

  private ?array $values = NULL;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    #[Autowire(service: 'cache.default')]
    private readonly CacheBackendInterface $cache,
  ) {}

  /**
   * Puts the current rates into a text.
   */
  public function replace(string $text, bool $html = FALSE): string {
    if (!str_contains($text, '[rate:')) {
      return $text;
    }
    return (string) preg_replace_callback('/\[rate:([a-z0-9-]+)\]/', function (array $match) use ($html) {
      $value = $this->all()[$match[1]] ?? $match[0];
      return $html ? Html::escape($value) : $value;
    }, $text);
  }

  /**
   * The numbers the rate calculator needs.
   */
  public function numbers(): array {
    $read = $this->read(...);
    return [
      'simple' => $read('simple-in-person') + ['monthly' => $read('simple-monthly')['each']],
      'pro' => $read('pro-in-person') + ['monthly' => $read('pro-monthly')['each']],
      'cash' => ['percent' => $read('cash-price')['percent'], 'monthly' => $read('cash-monthly')['each']],
    ];
  }

  /**
   * The numbers that work out the fee for one sale on Simple.
   *
   * Percentages are in hundredths of a percent and amounts are in cents.
   */
  public function simpleSale(): array {
    $read = function (string $key): array {
      $rate = $this->read("simple-$key");
      return ['percent' => (int) round($rate['percent'] * 10000), 'each' => (int) round($rate['each'] * 100)];
    };
    return [
      'person' => $read('in-person'),
      'online' => $read('online'),
      'bank' => ['maximum' => $read('bank-maximum')['each'], 'ours' => $read('bank-ours')['percent']] + $read('bank'),
      'later' => $read('pay-later'),
      'typed' => $read('typed'),
      'tap' => $read('tap'),
      'invoice' => $read('invoice'),
      'country' => $read('other-country'),
      'conversion' => $read('conversion'),
    ];
  }

  /**
   * The share and the fixed amount in a rate such as "3.20% + 5¢".
   */
  private function read(string $key): array {
    $value = $this->all()[$key] ?? '';
    $each = preg_match('/([\d.]+)\s*¢/u', $value, $m) ? (float) $m[1] / 100 : 0;
    if (!$each && preg_match('/\$\s*([\d,.]+)/', $value, $m)) {
      $each = (float) str_replace(',', '', $m[1]);
    }
    return [
      'percent' => preg_match('/([\d.]+)\s*%/', $value, $m) ? (float) $m[1] / 100 : 0,
      'each' => $each,
    ];
  }

  /**
   * All rates by key.
   */
  public function all(): array {
    if ($this->values !== NULL) {
      return $this->values;
    }
    if ($cached = $this->cache->get('impeccabyte_site:rates')) {
      return $this->values = $cached->data;
    }
    $this->values = [];
    $terms = $this->entityTypeManager->getStorage('taxonomy_term')->loadByProperties(['vid' => 'rates', 'status' => 1]);
    foreach ($terms as $term) {
      $this->values[$term->get('field_key')->value] = $term->get('field_value')->value;
    }
    $this->cache->set('impeccabyte_site:rates', $this->values, tags: [self::CACHE_TAG]);
    return $this->values;
  }

}
