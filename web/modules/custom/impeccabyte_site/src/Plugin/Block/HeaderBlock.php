<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\impeccabyte_site\MenuData;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The logo, the large menus and the buttons.
 */
#[Block(
  id: 'impeccabyte_header',
  admin_label: new TranslatableMarkup('Site header'),
  category: new TranslatableMarkup('Impeccabyte'),
)]
final class HeaderBlock extends BlockBase implements ContainerFactoryPluginInterface {

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    private readonly MenuData $menus,
    private readonly ConfigFactoryInterface $configFactory,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static($configuration, $plugin_id, $plugin_definition, $container->get(MenuData::class), $container->get('config.factory'));
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $cache = new CacheableMetadata();
    $site = $this->configFactory->get('system.site');
    $cache->addCacheableDependency($site);
    $build = [
      '#type' => 'component',
      '#component' => 'impeccabyte:site-header',
      '#props' => [
        'home' => Url::fromRoute('<front>')->toString(TRUE)->getGeneratedUrl(),
        'site_name' => $site->get('name'),
        'menus' => $this->menus->header($cache),
        'buttons' => $this->menus->links('header-buttons', $cache),
      ],
    ];
    $cache->applyTo($build);
    return $build;
  }

}
