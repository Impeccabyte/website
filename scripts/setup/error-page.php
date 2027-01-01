<?php

/**
 * @file
 * Writes web/500.html, the page visitors see when the site breaks.
 *
 * Run it again after a change to the theme's styles or the logo:
 *   docker compose exec drupal drush php:script scripts/setup/error-page.php
 */

declare(strict_types=1);

$theme = \Drupal::service('theme.initialization')->initTheme('impeccabyte');
\Drupal::theme()->setActiveTheme($theme);
$build = [
  '#type' => 'inline_template',
  '#template' => "{{ include('impeccabyte:notice-page', {heading: 'The power’s out', lead: 'Something broke on our end, and it isn’t anything you did. Give it a few minutes and try again.', links: [{title: 'Try again', url: ''}, {title: 'Email us', url: 'mailto:howdy@impeccabyte.com'}], label: 'If you were sending a form, it may not have gone through. Error 500.', background: 'slate', art: 'scene-power-out'}, with_context = false) }}",
];
$body = (string) \Drupal::service('renderer')->renderInIsolation($build);
// Development notes would only make the file longer.
$body = preg_replace('/<!--.*?-->/s', '', $body);

// Every style goes into the page, so it needs nothing but the fonts.
$path = \Drupal::root() . '/' . $theme->getPath();
$library = \Drupal::service('library.discovery')->getLibraryByName('impeccabyte', 'global');
$css = '@layer base, section, detail;';
foreach ($library['css'] as $file) {
  $name = \Drupal::root() . '/' . $file['data'];
  $css .= "\n" . preg_replace('~url\((["\']?)\.\./~', 'url($1/' . $theme->getPath() . '/', (string) file_get_contents($name));
}
$css .= "\n" . file_get_contents("$path/components/notice-page/notice-page.css");
$css = preg_replace(['~/\*.*?\*/~s', '/\s+/'], ['', ' '], $css);

file_put_contents(\Drupal::root() . '/500.html', <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<link rel="icon" href="/themes/custom/impeccabyte/favicon.svg" type="image/svg+xml">
<title>The power’s out | Impeccabyte</title>
<style>$css</style>
</head>
<body>$body</body>
</html>

HTML);
echo "web/500.html written.\n";
