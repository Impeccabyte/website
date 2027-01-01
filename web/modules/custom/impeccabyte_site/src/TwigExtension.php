<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Adds art() and bg() to templates.
 */
final class TwigExtension extends AbstractExtension {

  public function __construct(private readonly Art $art) {}

  /**
   * {@inheritdoc}
   */
  public function getFunctions(): array {
    return [
      new TwigFunction('art', $this->art->render(...)),
      new TwigFunction('bg', $this->art->background(...)),
    ];
  }

}
