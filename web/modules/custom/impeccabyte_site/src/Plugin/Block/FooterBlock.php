<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site\Plugin\Block;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\impeccabyte_site\MenuData;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The link columns, the contact line and the disclosures.
 */
#[Block(
  id: 'impeccabyte_footer',
  admin_label: new TranslatableMarkup('Site footer'),
  category: new TranslatableMarkup('Impeccabyte'),
)]
final class FooterBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * The two texts in the footer, which editors change under Content, Blocks.
   */
  public const ABOUT = '5c0e7a52-3a0c-4a39-9d55-6f4b1b6a0a01';
  public const DISCLOSURES = '5c0e7a52-3a0c-4a39-9d55-6f4b1b6a0a02';

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    private readonly MenuData $menus,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EntityRepositoryInterface $entityRepository,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly TimeInterface $time,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get(MenuData::class),
      $container->get('config.factory'),
      $container->get('entity.repository'),
      $container->get('entity_type.manager'),
      $container->get('datetime.time'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $cache = new CacheableMetadata();
    $wording = $this->configFactory->get('impeccabyte_site.wording');
    $cache->addCacheableDependency($wording);
    $now = $this->time->getRequestTime();
    $year = (int) date('Y', $now);
    // The copyright year changes on January 1.
    $cache->setCacheMaxAge(min(86400, max(60, mktime(0, 0, 0, 1, 1, $year + 1) - $now)));
    $build = [
      '#type' => 'component',
      '#component' => 'impeccabyte:site-footer',
      '#props' => [
        'columns' => $this->menus->links('footer', $cache),
        'legal' => $this->menus->links('footer-legal', $cache),
        'year' => $year,
        'company' => $wording->get('company'),
        'about' => $this->text(self::ABOUT, $cache),
        'disclosures' => $this->text(self::DISCLOSURES, $cache),
      ],
    ];
    $cache->applyTo($build);
    return $build;
  }

  /**
   * The text of a content block, or nothing when it is missing or unpublished.
   */
  private function text(string $uuid, CacheableMetadata $cache): ?array {
    $cache->addCacheTags(['block_content_list']);
    $block = $this->entityRepository->loadEntityByUuid('block_content', $uuid);
    if (!$block || !$block->isPublished()) {
      return NULL;
    }
    $cache->addCacheableDependency($block);
    return $block->get('body')->view(['type' => 'text_default', 'label' => 'hidden']);
  }

}
