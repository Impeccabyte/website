<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\impeccabyte_site\Art;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shows every drawing with its name, as a reference for editors.
 */
final class DrawingsController extends ControllerBase {

  public function __construct(private readonly Art $art) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get(Art::class));
  }

  /**
   * Builds the page.
   */
  public function page(): array {
    $build = [
      '#attached' => ['library' => ['impeccabyte_site/drawings']],
      'intro' => ['#markup' => '<p>' . $this->t('These are the drawings you can pick in a section or a service. The names match the lists in the forms.') . '</p>'],
    ];
    foreach ($this->art->options() as $group => $drawings) {
      $items = [];
      foreach ($drawings as $name => $label) {
        $items[] = [
          '#type' => 'inline_template',
          '#template' => '<figure>{{ art }}<figcaption>{{ label }}</figcaption></figure>',
          '#context' => ['art' => $this->art->render($name), 'label' => $label],
        ];
      }
      $build[$group] = [
        '#theme' => 'item_list',
        '#title' => $group,
        '#items' => $items,
        '#attributes' => ['class' => ['impeccabyte-drawings']],
      ];
    }
    return $build;
  }

}
