<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site;

use Drupal\Component\Serialization\Yaml;
use Drupal\Component\Utility\Html;
use Drupal\Core\Extension\ThemeExtensionList;
use Drupal\Core\Render\Markup;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Finds the drawings in the theme and prints them inline.
 */
final class Art {

  public const BACKGROUNDS = [
    'white' => 'White',
    'sunken' => 'Off white',
    'fog' => 'Fog',
    'silver' => 'Silver',
    'sky' => 'Sky blue',
    'mist' => 'Mist blue',
    'dew' => 'Dew green',
    'mint' => 'Mint green',
    'sage' => 'Sage green',
    'butter' => 'Butter yellow',
    'sun' => 'Sun yellow',
    'gold' => 'Gold',
    'shell' => 'Shell',
    'peach' => 'Peach',
    'blush' => 'Blush',
    'coral' => 'Coral',
    'tan' => 'Tan',
    'green' => 'Deep green',
    'clay' => 'Clay',
    'rust' => 'Rust',
    'brown' => 'Brown',
    'slate' => 'Slate',
    'ink' => 'Ink',
  ];

  /**
   * Backgrounds that need light text.
   */
  private const DARK = ['green', 'clay', 'rust', 'brown', 'slate', 'ink'];

  /**
   * Counts how often a drawing was printed, to keep its inner ids unique.
   */
  private array $printed = [];

  public function __construct(
    private readonly ThemeExtensionList $themes,
    #[Autowire('%app.root%')]
    private readonly string $root,
  ) {}

  /**
   * The drawings an editor can pick, in groups.
   */
  public function options(): array {
    return Yaml::decode((string) file_get_contents($this->folder() . '/art.yml'));
  }

  /**
   * Prints a drawing.
   */
  public function render(?string $name, string $class = ''): Markup|string {
    if (!$name || !preg_match('/^[a-z0-9-]+$/', $name)) {
      return '';
    }
    $file = $this->folder() . "/$name.svg";
    if (!is_file($file)) {
      return '';
    }
    $svg = trim((string) file_get_contents($file));
    $n = $this->printed[$name] = ($this->printed[$name] ?? 0) + 1;
    if ($n > 1) {
      $svg = preg_replace('/\bid="([^"]+)"/', 'id="$1-' . $n . '"', $svg);
      $svg = preg_replace('/url\(#([^)]+)\)/', 'url(#$1-' . $n . ')', $svg);
      $svg = preg_replace('/href="#([^"]+)"/', 'href="#$1-' . $n . '"', $svg);
    }
    $classes = trim("art-$name $class");
    $height = preg_match('/^<svg[^>]*viewBox="[\d.-]+ [\d.-]+ [\d.]+ ([\d.]+)"/', $svg, $match) ? $match[1] : '';
    $svg = preg_match('/^<svg[^>]*\sclass="/', $svg)
      ? preg_replace('/\sclass="/', ' class="' . Html::escape($classes) . ' ', $svg, 1)
      : preg_replace('/^<svg/', '<svg class="' . Html::escape($classes) . '"', $svg, 1);
    if ($height && str_contains($class, 'scene') && !preg_match('/^<svg[^>]*\sstyle="/', $svg)) {
      $svg = preg_replace('/^<svg/', '<svg style="--art-h: ' . $height . '"', $svg, 1);
    }
    return Markup::create($svg);
  }

  /**
   * The classes for a background color.
   */
  public function background(?string $name, string $prefix = 'bg'): string {
    if (!isset(self::BACKGROUNDS[$name])) {
      return '';
    }
    return "$prefix-$name" . (in_array($name, self::DARK, TRUE) ? ' dark on-dark' : '');
  }

  /**
   * The folder with the drawings.
   */
  private function folder(): string {
    return $this->root . '/' . $this->themes->getPath('impeccabyte') . '/art';
  }

}
