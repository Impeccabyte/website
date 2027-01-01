<?php

/**
 * @file
 * Builds the structure of the site: types, fields, forms, menus and blocks.
 *
 * Run it with: docker compose exec drupal vendor/bin/drush php:script scripts/setup/structure.php
 *
 * It is safe to run again. It adds what is missing and leaves the rest alone,
 * except for the order of form fields, which it sets every time. Export the
 * configuration afterward with "drush config:export".
 */

declare(strict_types=1);

use Drupal\block\Entity\Block;
use Drupal\block_content\Entity\BlockContentType;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\Core\Entity\Entity\EntityViewMode;
use Drupal\editor\Entity\Editor;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\filter\Entity\FilterFormat;
use Drupal\image\Entity\ImageStyle;
use Drupal\media\Entity\MediaType;
use Drupal\node\Entity\NodeType;
use Drupal\paragraphs\Entity\ParagraphsType;
use Drupal\pathauto\Entity\PathautoPattern;
use Drupal\search_api\Entity\Index;
use Drupal\search_api\Entity\Server;
use Drupal\system\Entity\Menu;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\user\Entity\Role;
use Drupal\views\Entity\View;
use Drupal\workflows\Entity\Workflow;

$config = \Drupal::configFactory();
\Drupal::service('module_installer')->install([
  'admin_toolbar',
  'admin_toolbar_tools',
  'block_content',
  'content_moderation',
  'datetime',
  'impeccabyte_site',
  'inline_form_errors',
  'menu_ui',
  'metatag',
  'metatag_open_graph',
  'pathauto',
  'redirect',
  'search_api',
  'search_api_db',
  'simple_sitemap',
]);
\Drupal::service('theme_installer')->install(['impeccabyte']);
$config->getEditable('system.theme')->set('default', 'impeccabyte')->save();

/**
 * The storage and widget for each kind of field in sections.yml.
 */
const KINDS = [
  'string' => ['string', ['max_length' => 255], 1, 'string_textfield'],
  'strings' => ['string', ['max_length' => 255], -1, 'string_textfield'],
  'string_long' => ['string_long', [], 1, 'string_textarea'],
  'lines' => ['string_long', [], -1, 'string_textarea'],
  'html' => ['text_long', [], 1, 'text_textarea'],
  'boolean' => ['boolean', [], 1, 'boolean_checkbox'],
  'integer' => ['integer', [], 1, 'number'],
  'link' => ['link', [], 1, 'link_default'],
  'linkurl' => ['link', [], 1, 'link_default'],
  'links' => ['link', [], -1, 'link_default'],
  'art' => ['list_string', ['allowed_values_function' => 'impeccabyte_site_art_options'], 1, 'options_select'],
  'background' => ['list_string', ['allowed_values_function' => 'impeccabyte_site_background_options'], 1, 'options_select'],
  'choice' => ['list_string', [], 1, 'options_buttons'],
  'items' => ['entity_reference_revisions', ['target_type' => 'paragraph'], -1, 'paragraphs'],
  'nodes' => ['entity_reference', ['target_type' => 'node'], -1, 'entity_reference_autocomplete'],
  'node' => ['entity_reference', ['target_type' => 'node'], 1, 'entity_reference_autocomplete'],
  'date' => ['datetime', ['datetime_type' => 'date'], 1, 'datetime_default'],
  'term' => ['entity_reference', ['target_type' => 'taxonomy_term'], 1, 'options_select'],
  'terms' => ['entity_reference', ['target_type' => 'taxonomy_term'], -1, 'entity_reference_autocomplete_tags'],
  'photo' => ['entity_reference', ['target_type' => 'media'], 1, 'media_library_widget'],
];

/**
 * Adds a field to a bundle, unless it is there already.
 */
function add_field(string $entity_type, string $bundle, string $name, array $info): void {
  [$type, $settings, $cardinality] = KINDS[$info['type']];
  $field = "field_$name";
  if (!FieldStorageConfig::loadByName($entity_type, $field)) {
    FieldStorageConfig::create([
      'entity_type' => $entity_type,
      'field_name' => $field,
      'type' => $type,
      'settings' => $settings + ($info['storage'] ?? []),
      'cardinality' => $cardinality,
    ])->save();
  }
  if (FieldConfig::loadByName($entity_type, $bundle, $field)) {
    return;
  }
  $target = (array) ($info['target'] ?? $info['item'] ?? []);
  $settings = match ($info['type']) {
    'link' => ['title' => 2, 'link_type' => 17],
    'links' => ['title' => 2, 'link_type' => 17],
    'linkurl' => ['title' => 0, 'link_type' => 17],
    'boolean' => ['on_label' => 'Yes', 'off_label' => 'No'],
    'items' => [
      'handler' => 'default:paragraph',
      'handler_settings' => [
        'negate' => 0,
        'target_bundles' => array_combine($target, $target),
        'target_bundles_drag_drop' => array_map(fn ($weight) => ['enabled' => TRUE, 'weight' => $weight], array_flip($target)),
      ],
    ],
    'node', 'nodes' => ['handler' => 'default:node', 'handler_settings' => ['target_bundles' => array_combine($target, $target), 'sort' => ['field' => 'title', 'direction' => 'ASC']]],
    'term', 'terms' => ['handler' => 'default:taxonomy_term', 'handler_settings' => ['target_bundles' => array_combine($target, $target), 'auto_create' => $info['type'] === 'terms']],
    'photo' => ['handler' => 'default:media', 'handler_settings' => ['target_bundles' => ['image' => 'image']]],
    'html' => ['allowed_formats' => [$info['format'] ?? 'basic_html']],
    default => [],
  };
  FieldConfig::create([
    'entity_type' => $entity_type,
    'bundle' => $bundle,
    'field_name' => $field,
    'label' => $info['label'],
    'description' => $info['help'] ?? '',
    'required' => $info['required'] ?? FALSE,
    'settings' => $settings,
    'default_value' => isset($info['default']) ? [['value' => $info['default']]] : [],
  ])->save();
}

/**
 * Puts fields on the edit form in order, and keeps them off the default view.
 *
 * The theme reads the values itself, so the view display stays empty.
 */
function arrange(string $entity_type, string $bundle, array $fields, array $extra = []): void {
  $form = EntityFormDisplay::load("$entity_type.$bundle.default")
    ?? EntityFormDisplay::create(['targetEntityType' => $entity_type, 'bundle' => $bundle, 'mode' => 'default', 'status' => TRUE]);
  $weight = 0;
  foreach ($fields as $name => $info) {
    $widget = KINDS[$info['type']][3];
    $settings = match ($widget) {
      'string_textarea' => ['rows' => $info['type'] === 'lines' ? 1 : 2, 'placeholder' => ''],
      'text_textarea' => ['rows' => 5, 'placeholder' => ''],
      'paragraphs' => [
        'title' => ['sections' => 'Section', 'parts' => 'Part'][$name] ?? 'Item',
        'title_plural' => ['sections' => 'Sections', 'parts' => 'Parts'][$name] ?? 'Items',
        'edit_mode' => 'closed',
        'closed_mode' => 'summary',
        'autocollapse' => 'none',
        'closed_mode_threshold' => 0,
        'add_mode' => $name === 'sections' ? 'modal' : 'button',
        'form_display_mode' => 'default',
        'default_paragraph_type' => '_none',
        'features' => ['duplicate' => 'duplicate', 'collapse_edit_all' => 'collapse_edit_all'],
      ],
      'entity_reference_autocomplete' => ['match_operator' => 'CONTAINS', 'match_limit' => 20, 'size' => 60, 'placeholder' => ''],
      'boolean_checkbox' => ['display_label' => TRUE],
      default => [],
    };
    $form->setComponent("field_$name", ['type' => $widget, 'weight' => $info['weight'] ?? $weight++, 'settings' => $settings, 'region' => 'content']);
  }
  foreach ($extra as $name => $options) {
    $options ? $form->setComponent($name, $options) : $form->removeComponent($name);
  }
  $form->save();

  $view = EntityViewDisplay::load("$entity_type.$bundle.default")
    ?? EntityViewDisplay::create(['targetEntityType' => $entity_type, 'bundle' => $bundle, 'mode' => 'default', 'status' => TRUE]);
  foreach ($fields as $name => $info) {
    if ($name === 'sections') {
      $view->setComponent('field_sections', ['type' => 'entity_reference_revisions_entity_view', 'label' => 'hidden', 'settings' => ['view_mode' => 'default']]);
    }
    else {
      $view->removeComponent("field_$name");
    }
  }
  $view->save();
}

/**
 * Gives text blocks a body.
 */
function add_body_field(): void {
  if (!FieldStorageConfig::loadByName('block_content', 'body')) {
    FieldStorageConfig::create(['entity_type' => 'block_content', 'field_name' => 'body', 'type' => 'text_long'])->save();
  }
  if (!FieldConfig::loadByName('block_content', 'basic', 'body')) {
    FieldConfig::create(['entity_type' => 'block_content', 'bundle' => 'basic', 'field_name' => 'body', 'label' => 'Text', 'settings' => ['allowed_formats' => ['basic_html']]])->save();
  }
  foreach ([EntityFormDisplay::class => 'text_textarea', EntityViewDisplay::class => 'text_default'] as $class => $type) {
    $display = $class::load('block_content.basic.default')
      ?? $class::create(['targetEntityType' => 'block_content', 'bundle' => 'basic', 'mode' => 'default', 'status' => TRUE]);
    $display->setComponent('body', ['type' => $type] + ($class === EntityViewDisplay::class ? ['label' => 'hidden'] : []))->save();
  }
}

/**
 * Gives a role the permissions that exist on this site.
 */
function allow(Role $role, array $permissions): void {
  $known = \Drupal::service('user.permissions')->getPermissions();
  foreach ($permissions as $permission) {
    if (isset($known[$permission])) {
      $role->grantPermission($permission);
    }
  }
  $role->save();
}

// The policies to choose from follow sections.yml.
$policy = FieldStorageConfig::loadByName('paragraph', 'field_policy');
$choices = Yaml::decode(file_get_contents(__DIR__ . '/sections.yml'))['sections']['legal_page']['fields']['policy']['storage']['allowed_values'] ?? [];
if ($policy && $choices && $policy->getSetting('allowed_values') !== $choices) {
  $policy->setSetting('allowed_values', $choices)->save();
}

// These can be hidden for a while without losing their text.
foreach (['pointer', 'item_door'] as $bundle) {
  $form = \Drupal::service('entity_display.repository')->getFormDisplay('paragraph', $bundle);
  if (!$form->getComponent('status')) {
    $form->setComponent('status', ['type' => 'boolean_checkbox', 'weight' => 200])->save();
  }
}

// One favicon for the website and the admin panel.
$icon = $config->getEditable('system.theme.global');
if ($icon->get('favicon.use_default')) {
  $path = \Drupal::service('extension.list.theme')->getPath('impeccabyte') . '/favicon.svg';
  $icon->set('favicon', ['use_default' => FALSE, 'path' => $path, 'url' => "/$path", 'mimetype' => 'image/svg+xml'])->save();
}

// People have a name next to their username.
if (!FieldStorageConfig::loadByName('user', 'field_name')) {
  FieldStorageConfig::create(['entity_type' => 'user', 'field_name' => 'field_name', 'type' => 'string', 'settings' => ['max_length' => 80]])->save();
}
if (!FieldConfig::loadByName('user', 'user', 'field_name')) {
  FieldConfig::create(['entity_type' => 'user', 'bundle' => 'user', 'field_name' => 'field_name', 'label' => 'Your name', 'description' => 'Teammates see this instead of the username.'])->save();
  \Drupal::service('entity_display.repository')->getFormDisplay('user', 'user')->setComponent('field_name', ['type' => 'string_textfield', 'weight' => -20])->save();
}

// Accounts, emails and the message for maintenance mode. Each one is only set
// while it still has Drupal's own words.
\Drupal::configFactory()->getEditable('user.settings')->set('register', 'admin_only')->save();
$mail = \Drupal::configFactory()->getEditable('system.mail');
if ($mail->get('interface.default') === 'php_mail') {
  $mail->set('interface.default', 'impeccabyte_html')->save();
}
$mails = \Drupal::configFactory()->getEditable('user.mail');
$foot = "\n\n---\n\n";
$once = 'The link works once, and it expires in one day.';
foreach ([
  'password_reset' => ['Reset your password for impeccabyte.com', "# Set a new password\n\nHi [user:display-name],\n\nSomeone asked to reset the password for your website account. If that was you, use the button below. $once\n\nSet a new password: [user:one-time-login-url]{$foot}Didn’t ask for this? You can ignore this email, and your password stays the same. We’ll never ask for your password by email or phone."],
  'register_admin_created' => ['Your account on impeccabyte.com', "# You’re on the team\n\nHi [user:display-name],\n\nWe’ve made you an account for working on the website. Choose a password and you’re in. $once\n\nYour username is [user:account-name].\n\nChoose a password: [user:one-time-login-url]{$foot}Not expecting this? Ignore it and tell whoever manages the website."],
  'status_activated' => ['Your account on impeccabyte.com is open', "# Your account is open\n\nHi [user:display-name],\n\nYou can work on the website again. Choose a password and you’re in. $once\n\nChoose a password: [user:one-time-login-url]{$foot}Not expecting this? Ignore it and tell whoever manages the website."],
  'status_blocked' => ['Your account on impeccabyte.com is paused', "# Your account is paused\n\nHi [user:display-name],\n\nYou can’t log in to the website for now. If that’s a surprise, ask whoever manages it."],
  'status_canceled' => ['Your account on impeccabyte.com is closed', "# Your account is closed\n\nHi [user:display-name],\n\nYour website account is closed. If that’s a surprise, ask whoever manages the website."],
  'cancel_confirm' => ['Close your account on impeccabyte.com?', "# Close your account?\n\nHi [user:display-name],\n\nSomeone asked to close your website account. If that was you, use the button below. This can’t be undone. The link expires in one day.\n\nClose my account: [user:cancel-url]{$foot}Didn’t ask for this? You can ignore this email, and your account stays open."],
] as $key => [$subject, $body]) {
  if (str_contains((string) $mails->get("$key.body"), '--  [site:name] team')) {
    $mails->set("$key.subject", $subject)->set("$key.body", $body);
  }
}
$mails->save();
$closed = \Drupal::configFactory()->getEditable('system.maintenance');
if (str_contains((string) $closed->get('message'), 'currently under maintenance')) {
  $closed->set('message', 'We’re working on the site and it’ll be back shortly. Card payments at your counter don’t run through this site, so keep selling.')->save();
}

// Addresses keep every word of a title, so they never change its meaning.
\Drupal::configFactory()->getEditable('pathauto.settings')->set('ignore_words', '')->save();

// Sizes for photos: devices, and the wide ones in guides.
foreach (['device' => ['Device photo', 720, 720], 'wide' => ['Wide photo', 1600, 1600]] as $id => [$label, $width, $height]) {
  if (!ImageStyle::load($id)) {
    $style = ImageStyle::create(['name' => $id, 'label' => $label]);
    $style->addImageEffect(['id' => 'image_scale', 'weight' => 0, 'data' => ['width' => $width, 'height' => $height, 'upscale' => FALSE]]);
    $style->addImageEffect(['id' => 'image_convert', 'weight' => 1, 'data' => ['extension' => 'webp']]);
    $style->save();
  }
}

// The text of a guide may hold tables, which Basic HTML leaves out.
foreach ([FilterFormat::class => 'filter.format.basic_html', Editor::class => 'editor.editor.basic_html'] as $class => $source) {
  if (!$class::load('guide')) {
    $values = $config->get($source)->getRawData();
    unset($values['uuid'], $values['_core'], $values['dependencies'], $values['image_upload']);
    $values['format'] = 'guide';
    if ($class === FilterFormat::class) {
      $values['name'] = 'Guide text';
      $values['filters'] = array_intersect_key($values['filters'], ['filter_html' => 1]);
      $values['filters']['filter_html']['settings']['allowed_html'] = '<a hreflang href> <blockquote> <br> <em> <strong> <h2 id> <h3 id> <li> <ol start type> <ul type> <p> <table> <caption> <thead> <tbody> <tr> <th rowspan colspan> <td rowspan colspan>';
    }
    else {
      $values['image_upload'] = ['status' => FALSE];
      $values['settings'] = [
        'toolbar' => ['items' => ['heading', '|', 'bold', 'italic', 'link', '|', 'bulletedList', 'numberedList', 'blockQuote', 'insertTable', '|', 'sourceEditing']],
        'plugins' => [
          'ckeditor5_heading' => ['enabled_headings' => ['heading2', 'heading3']],
          'ckeditor5_list' => ['properties' => ['reversed' => FALSE, 'startIndex' => TRUE, 'styles' => TRUE], 'multiBlock' => TRUE],
          'ckeditor5_sourceEditing' => ['allowed_tags' => ['<a hreflang>', '<h2 id>', '<h3 id>']],
        ],
      ];
    }
    $class::create($values)->save();
  }
}

// The kinds of sections and items, before the fields that point to them.
$schema = Yaml::decode(file_get_contents(__DIR__ . '/sections.yml'));
foreach (['items' => 'item_', 'parts' => 'part_', 'sections' => ''] as $group => $prefix) {
  foreach ($schema[$group] as $id => $type) {
    if (!ParagraphsType::load($prefix . $id)) {
      ParagraphsType::create(['id' => $prefix . $id, 'label' => $type['label'], 'description' => $type['help'] ?? ''])->save();
    }
  }
}

// Vocabularies.
$vocabularies = [
  'service_category' => ['Service categories', 'The two groups of services. Each has the page that service pages link back to.', [
    'link' => ['type' => 'linkurl', 'label' => 'Page for this category', 'required' => TRUE],
  ]],
  'device_type' => ['Device types', 'The shelf at the top of the equipment page. Drag to change the order.', [
    'background' => ['type' => 'background', 'label' => 'Color behind the photos', 'required' => TRUE],
    'art' => ['type' => 'art', 'label' => 'Drawing on the shelf'],
    'small_photo' => ['type' => 'boolean', 'label' => 'Show the photos smaller', 'help' => 'For small devices, such as phone readers.'],
  ]],
  'device_brand' => ['Device brands', 'The brands in the filter on the equipment page.', []],
  'question_topic' => ['Question topics', 'Keeps the question library easy to search. Visitors do not see it.', []],
  'rates' => ['Rates and fees', 'Prices that appear on many pages. Change one here and it changes everywhere. In a text, write [rate:key].', [
    'value' => ['type' => 'string', 'label' => 'Rate or fee', 'help' => 'For example: 3.20% + 5¢', 'required' => TRUE],
    'key' => ['type' => 'string', 'label' => 'Key', 'help' => 'The word used in texts, as [rate:key]. Use small letters, numbers and dashes. Do not change the key of a rate that is in use.', 'required' => TRUE],
  ]],
  'guide_topic' => ['Guide topics', 'The subjects on the Guides page. Each has a page of its own. Drag to change the order.', [
    'lead' => ['type' => 'string_long', 'label' => 'Introduction', 'help' => 'One sentence. It also shows up in search engines.', 'required' => TRUE],
    'background' => ['type' => 'background', 'label' => 'Color', 'required' => TRUE],
    'art' => ['type' => 'art', 'label' => 'Small drawing on the folder', 'help' => 'From "Guide topics".', 'required' => TRUE],
    'scene' => ['type' => 'art', 'label' => 'Large drawing on its page', 'help' => 'Leave it empty to use the small one.'],
    'start' => ['type' => 'node', 'label' => 'Start with this one', 'target' => 'guide'],
    'groups' => ['type' => 'items', 'label' => 'What are you working on?', 'help' => 'Three groups of links look best.', 'item' => 'item_guide_group'],
    'offers' => ['type' => 'items', 'label' => 'Ready to set it up?', 'help' => 'Three cards that link to what we sell.', 'item' => 'item_offer'],
  ]],
  'guide_kind' => ['Guide kinds', 'How a guide is written, such as How-to or Checklist.', []],
  'glossary' => ['Words worth knowing', 'The short list of words on the Guides page. Drag to change the order.', [
    'definition' => ['type' => 'string_long', 'label' => 'What it means', 'required' => TRUE],
  ]],
];
foreach ($vocabularies as $id => [$label, $help, $fields]) {
  if (!Vocabulary::load($id)) {
    Vocabulary::create(['vid' => $id, 'name' => $label, 'description' => $help])->save();
  }
  foreach ($fields as $name => $info) {
    add_field('taxonomy_term', $id, $name, $info);
  }
  arrange('taxonomy_term', $id, array_map(fn ($info) => $info, $fields));
}

// Page sections and their items.
$anchor = ['type' => 'string', 'label' => 'Link name', 'help' => 'Lets a link jump to this section. With the name "compare" the link ends in #compare. Leave it empty if you do not need it.', 'weight' => 100];
foreach (['items' => 'item_', 'parts' => 'part_', 'sections' => ''] as $group => $prefix) {
  foreach ($schema[$group] as $id => $type) {
    $fields = $type['fields'];
    if ($group === 'sections') {
      $fields['anchor'] = $anchor;
    }
    foreach ($fields as $name => &$info) {
      if (isset($info['item'])) {
        $info['item'] = 'item_' . $info['item'];
      }
      if ($name === 'device_type') {
        $info['target'] = 'device_type';
      }
      add_field('paragraph', $prefix . $id, $name, $info);
    }
    unset($info);
    arrange('paragraph', $prefix . $id, $fields);
  }
}

// Content types.
// The list of sections an editor picks from: Text first, then by name.
$order = array_keys($schema['sections']);
usort($order, fn ($a, $b) => [$a !== 'text', $schema['sections'][$a]['label']] <=> [$b !== 'text', $schema['sections'][$b]['label']]);

$types = [
  'page' => ['Page', 'A page made of sections, such as Home or Card rates.', [
    'sections' => ['type' => 'items', 'label' => 'Sections', 'target' => $order],
    'summary' => ['type' => 'string_long', 'label' => 'Description for search engines', 'help' => 'One or two sentences. Search results often show it.'],
    'search_group' => ['type' => 'choice', 'label' => 'Group in the site search', 'default' => 'company', 'required' => TRUE, 'storage' => [
      'allowed_values' => ['services' => 'Services', 'payments' => 'Payments', 'company' => 'Company', 'hidden' => 'None. Keep this page out of search engines, the site search and the site map'],
    ]],
  ]],
  'service' => ['Service', 'A service with a price, such as LLC or Annual report. It gets its own page and feeds the service lists.', [
    'category' => ['type' => 'term', 'label' => 'Category', 'target' => 'service_category', 'required' => TRUE],
    'heading' => ['type' => 'string', 'label' => 'Headline', 'help' => 'The large words at the top, such as "Form an LLC".', 'required' => TRUE],
    'lead' => ['type' => 'string_long', 'label' => 'Introduction', 'required' => TRUE],
    'link' => ['type' => 'link', 'label' => 'Button'],
    'layout' => ['type' => 'choice', 'label' => 'Layout', 'required' => TRUE, 'default' => 'wide', 'storage' => [
      'allowed_values' => [
        'wide' => 'Wide drawing below the text',
        'split' => 'Text on the left, drawing on the right',
        'split-flip' => 'Drawing on the left, text on the right',
        'dark' => 'Night: text on the left, drawing on the right',
      ],
    ]],
    'background' => ['type' => 'background', 'label' => 'Background color', 'help' => 'The night layout does not use it.'],
    'art' => ['type' => 'art', 'label' => 'Drawing', 'help' => 'Drawings for the wide layout are under "Services, wide". See all of them under Content, Drawings.'],
    'caption' => ['type' => 'string_long', 'label' => 'Small text by the drawing'],
    'price' => ['type' => 'string', 'label' => 'Price', 'help' => 'For example: $249, From $129 or Quoted.', 'required' => TRUE],
    'price_note' => ['type' => 'string', 'label' => 'Words after the price, in lists', 'help' => 'For example: + state fee'],
    'price_details' => ['type' => 'string', 'label' => 'Words after the price, on this page', 'help' => 'Only when they differ from the words in lists.'],
    'price_full' => ['type' => 'string', 'label' => 'Price on the receipt', 'help' => 'Only when it needs more words than the price above.'],
    'extras' => ['type' => 'items', 'label' => 'Other lines on the receipt', 'item' => 'item_amount'],
    'receipt_note' => ['type' => 'string_long', 'label' => 'Note at the end of the receipt'],
    'includes' => ['type' => 'lines', 'label' => 'What they get'],
    'needs' => ['type' => 'items', 'label' => 'What to have ready', 'item' => 'item_picture_text'],
    'band_background' => ['type' => 'background', 'label' => 'Background color'],
    'band_heading' => ['type' => 'string', 'label' => 'Heading', 'help' => 'Leave it empty to hide the color band.'],
    'band_lead' => ['type' => 'string_long', 'label' => 'Introduction'],
    'band_points' => ['type' => 'items', 'label' => 'Points', 'item' => 'item_point'],
    'questions' => ['type' => 'nodes', 'label' => 'Questions', 'target' => 'question'],
    'services' => ['type' => 'nodes', 'label' => 'Related services', 'target' => 'service', 'help' => 'Three look best.'],
    'summary' => ['type' => 'string_long', 'label' => 'Short description', 'help' => 'Shown in the lists of services.'],
    'art_small' => ['type' => 'art', 'label' => 'Drawing on a small card', 'help' => 'From "Services, small".'],
    'art_wide' => ['type' => 'art', 'label' => 'Drawing on a wide card', 'help' => 'From "Services, cards". Only the section "Services with wide drawings" uses it.'],
    'closing_heading' => ['type' => 'string', 'label' => 'Heading', 'help' => 'Leave these empty to use the heading and buttons under Content, Site wording.'],
    'links' => ['type' => 'links', 'label' => 'Buttons'],
  ]],
  'guide' => ['Guide', 'An article, how-to, explainer or checklist for shop owners.', [
    'summary' => ['type' => 'string_long', 'label' => 'Summary', 'help' => 'Up to 160 characters. It shows under the title, on cards and in search engines.', 'required' => TRUE],
    'topic' => ['type' => 'term', 'label' => 'Topic', 'target' => 'guide_topic', 'required' => TRUE],
    'kind' => ['type' => 'term', 'label' => 'Kind', 'target' => 'guide_kind', 'required' => TRUE],
    'art' => ['type' => 'art', 'label' => 'Cover drawing', 'help' => 'From "Guide covers". See all of them under Content, Drawings.'],
    'background' => ['type' => 'background', 'label' => 'Color behind the cover'],
    'photo' => ['type' => 'photo', 'label' => 'Or a cover photo', 'help' => 'Takes the place of the drawing. Wide photos look best, 3 to 2.'],
    'scene' => ['type' => 'art', 'label' => 'Wide drawing at the top of the page', 'help' => 'From "Message scenes". Leave it empty to show the cover.'],
    'takeaways' => ['type' => 'lines', 'label' => 'The short version', 'help' => 'Up to five short lines for the yellow box.'],
    'parts' => ['type' => 'items', 'label' => 'Text', 'help' => 'While this is empty, the page says the guide is being written, and search engines are asked to skip it.', 'target' => ['part_text', 'part_tip', 'part_checklist', 'part_picture', 'part_offer']],
    'minutes' => ['type' => 'integer', 'label' => 'Planned reading time, in minutes', 'help' => 'Only used while there is no text. After that, we count the words.'],
    'questions' => ['type' => 'nodes', 'label' => 'Questions', 'target' => 'question'],
    'author' => ['type' => 'node', 'label' => 'Written by', 'target' => 'author', 'required' => TRUE],
    'needs_check' => ['type' => 'boolean', 'label' => 'This guide states a law, a tax or a fee', 'help' => 'It can go live once it has sources and someone other than the writer has checked it.'],
    'sources' => ['type' => 'items', 'label' => 'Sources', 'item' => 'item_source'],
    'checked_by' => ['type' => 'node', 'label' => 'Checked by', 'target' => 'author', 'help' => 'Someone other than the writer.'],
    'checked_on' => ['type' => 'date', 'label' => 'Checked on'],
    'review_due' => ['type' => 'date', 'label' => 'Check again by', 'help' => 'Visitors do not see it. Content, Guides to check lists what is due.'],
    'related' => ['type' => 'nodes', 'label' => 'Read these too', 'target' => 'guide', 'help' => 'Up to three. Leave it empty for the newest on the same topic.'],
  ]],
  'author' => ['Guide author', 'Someone who writes or checks guides. They do not need an account on the website.', [
    'first_name' => ['type' => 'string', 'label' => 'First name', 'help' => 'For the heading "Guides by …".', 'required' => TRUE],
    'role' => ['type' => 'string', 'label' => 'Role', 'help' => 'For example: Founder of Impeccabyte', 'required' => TRUE],
    'lead' => ['type' => 'string_long', 'label' => 'About them', 'help' => 'Two or three sentences for the top of their page.'],
    'link' => ['type' => 'link', 'label' => 'Button'],
    'art' => ['type' => 'art', 'label' => 'Portrait, as a drawing', 'help' => 'From "Guide details".'],
    'photo' => ['type' => 'photo', 'label' => 'Or a portrait photo'],
    'background' => ['type' => 'background', 'label' => 'Color behind the portrait'],
    'scene' => ['type' => 'art', 'label' => 'Large drawing on their page'],
    'habits_heading' => ['type' => 'string', 'label' => 'Heading', 'help' => 'The color band at the end of their page. Leave it empty to hide the band.'],
    'habits' => ['type' => 'items', 'label' => 'Points', 'item' => 'item_picture_point'],
    'habits_note' => ['type' => 'html', 'label' => 'Text below the points'],
  ]],
  'series' => ['Guide series', 'Guides in a fixed order, such as Your first shop. Each guide in it links to the next.', [
    'items' => ['type' => 'items', 'label' => 'Guides in order', 'item' => 'item_series_guide', 'required' => TRUE],
  ]],
  'question' => ['Question', 'A question and its answer. Sections and services pick questions from this library, so an answer changes in one place.', [
    'answer' => ['type' => 'html', 'label' => 'Answer', 'required' => TRUE],
    'topic' => ['type' => 'term', 'label' => 'Topic', 'target' => 'question_topic'],
  ]],
  'device' => ['Device', 'A card reader, terminal or screen on the equipment page.', [
    'text' => ['type' => 'string_long', 'label' => 'Description', 'help' => 'One short line.', 'required' => TRUE],
    'photo' => ['type' => 'photo', 'label' => 'Photo', 'help' => 'A photo with a clear background looks best.'],
    'type' => ['type' => 'term', 'label' => 'Type', 'target' => 'device_type', 'required' => TRUE],
    'brand' => ['type' => 'term', 'label' => 'Brand', 'target' => 'device_brand', 'required' => TRUE],
    'weight' => ['type' => 'integer', 'label' => 'Order', 'help' => 'Devices with a lower number come first.', 'default' => 0],
  ]],
];
foreach ($types as $id => [$label, $help, $fields]) {
  if (!NodeType::load($id)) {
    NodeType::create([
      'type' => $id,
      'name' => $label,
      'description' => $help,
      'display_submitted' => FALSE,
      'new_revision' => TRUE,
      'preview_mode' => 0,
      'third_party_settings' => ['menu_ui' => ['available_menus' => $id === 'page' || $id === 'service' ? ['main', 'footer'] : [], 'parent' => 'main:']],
    ])->save();
    $override = \Drupal\Core\Field\Entity\BaseFieldOverride::loadByName('node', $id, 'promote')
      ?? \Drupal::service('entity_field.manager')->getBaseFieldDefinitions('node')['promote']->getConfig($id);
    $override->setDefaultValue(FALSE)->save();
  }
  $weight = 1;
  foreach ($fields as $name => &$info) {
    add_field('node', $id, $name, $info);
    $info['weight'] = $weight++;
  }
  unset($info);
  arrange('node', $id, $fields, ['title' => ['type' => 'string_textfield', 'weight' => -5], 'promote' => NULL, 'sticky' => NULL]);
}

// Guides take the place of the Article type that comes with Drupal. It only goes
// away while nobody has used it.
$articles = \Drupal::entityQuery('node')->accessCheck(FALSE)->condition('type', 'article')->count()->execute();
if (!$articles && ($article = NodeType::load('article'))) {
  View::load('blog')?->delete();
  PathautoPattern::load('node_article')?->delete();
  $article->delete();
  foreach (['blog_category', 'tags'] as $id) {
    if (!\Drupal::entityQuery('taxonomy_term')->accessCheck(FALSE)->condition('vid', $id)->count()->execute()) {
      Vocabulary::load($id)?->delete();
    }
  }
}
// The pages of terms belong to the theme, not to the list that comes with Views.
View::load('taxonomy_term')?->setStatus(FALSE)->save();
if (!View::load('guides')) {
  View::create(Yaml::decode(file_get_contents(__DIR__ . '/view.guides.yml')))->save();
}

// Addresses.
$patterns = ['service' => '/services/[node:title]', 'guide' => '/guides/[node:title]', 'author' => '/guides/authors/[node:title]', 'page' => '/[node:title]'];
foreach ($patterns as $bundle => $path) {
  if (!PathautoPattern::load("node_$bundle")) {
    $pattern = PathautoPattern::create(['id' => "node_$bundle", 'label' => NodeType::load($bundle)->label(), 'type' => 'canonical_entities:node', 'pattern' => $path]);
    $pattern->addSelectionCondition(['id' => 'entity_bundle:node', 'bundles' => [$bundle => $bundle], 'negate' => FALSE, 'context_mapping' => ['node' => 'node']]);
    $pattern->save();
  }
}

if (!PathautoPattern::load('guide_topic')) {
  $pattern = PathautoPattern::create(['id' => 'guide_topic', 'label' => 'Guide topic', 'type' => 'canonical_entities:taxonomy_term', 'pattern' => '/guides/topics/[term:name]']);
  $pattern->addSelectionCondition(['id' => 'entity_bundle:taxonomy_term', 'bundles' => ['guide_topic' => 'guide_topic'], 'negate' => FALSE, 'context_mapping' => ['taxonomy_term' => 'taxonomy_term']]);
  $pattern->save();
}

// From draft to published, for guides only.
if (!Workflow::load('guides')) {
  $states = [
    'draft' => ['Draft', FALSE, FALSE],
    'fact_check' => ['Fact check', FALSE, FALSE],
    'ready' => ['Ready', FALSE, FALSE],
    'published' => ['Published', TRUE, TRUE],
    'archived' => ['Archived', FALSE, TRUE],
  ];
  $transitions = [
    'create_new_draft' => ['Keep as a draft', 'draft', ['draft', 'fact_check', 'ready', 'published', 'archived']],
    'check' => ['Send to fact check', 'fact_check', ['draft', 'fact_check']],
    'ready' => ['Mark as ready', 'ready', ['fact_check', 'ready']],
    'publish' => ['Publish', 'published', ['draft', 'fact_check', 'ready', 'published']],
    'archive' => ['Take off the site', 'archived', ['published']],
    'restore' => ['Put back on the site', 'published', ['archived']],
  ];
  $weight = 0;
  $settings = ['default_moderation_state' => 'draft', 'entity_types' => ['node' => ['guide']]];
  foreach ($states as $id => [$label, $published, $default]) {
    $settings['states'][$id] = ['label' => $label, 'published' => $published, 'default_revision' => $default, 'weight' => $weight++];
  }
  foreach ($transitions as $id => [$label, $to, $from]) {
    $settings['transitions'][$id] = ['label' => $label, 'from' => $from, 'to' => $to, 'weight' => $weight++];
  }
  Workflow::create(['id' => 'guides', 'label' => 'Guides', 'type' => 'content_moderation', 'type_settings' => $settings])->save();
}

// The index behind the two search pages. It reads pages in a view mode of its
// own, which leaves out cards and links to other pages.
if (!EntityViewMode::load('node.search_index')) {
  EntityViewMode::create(['id' => 'node.search_index', 'targetEntityType' => 'node', 'label' => 'Search index', 'status' => FALSE])->save();
}
if (!Server::load('site')) {
  Server::create([
    'id' => 'site',
    'name' => 'Site search',
    'backend' => 'search_api_db',
    'backend_config' => ['database' => 'default:default', 'min_chars' => 2, 'matching' => 'prefix', 'phrase' => 'disabled', 'autocomplete' => ['suggest_suffix' => FALSE, 'suggest_words' => FALSE]],
  ])->save();
}
if (!Index::load('site')) {
  $field = static fn (string $label, string $type, string $path, float $boost = 1): array => ['label' => $label, 'datasource_id' => 'entity:node', 'property_path' => $path, 'type' => $type] + ($type === 'text' ? ['boost' => $boost] : []);
  $modes = ['page' => 'search_index', 'service' => 'search_index', 'guide' => 'search_index'];
  Index::create([
    'id' => 'site',
    'name' => 'Pages, services and guides',
    'server' => 'site',
    'datasource_settings' => ['entity:node' => ['bundles' => ['default' => FALSE, 'selected' => array_keys($modes)], 'languages' => ['default' => TRUE, 'selected' => []]]],
    'field_settings' => [
      'title' => $field('Title', 'text', 'title', 8),
      'summary' => $field('Summary', 'text', 'field_summary', 3),
      'rendered' => ['label' => 'Everything on the page', 'property_path' => 'rendered_item', 'type' => 'text', 'boost' => 1, 'configuration' => ['roles' => ['anonymous' => 'anonymous'], 'view_mode' => ['entity:node' => $modes]]],
      'type' => $field('Type', 'string', 'type'),
      'search_group' => $field('Group', 'string', 'field_search_group'),
      'topic' => $field('Topic', 'integer', 'field_topic'),
      'kind' => $field('Kind', 'integer', 'field_kind'),
      'created' => $field('Date', 'date', 'created'),
      'status' => $field('Published', 'boolean', 'status') + ['indexed_locked' => TRUE, 'type_locked' => TRUE],
    ],
    'processor_settings' => [
      'add_url' => [],
      'rendered_item' => [],
      'entity_status' => ['weights' => ['alter_items' => -10]],
      'html_filter' => ['weights' => ['preprocess_index' => -20, 'preprocess_query' => -20], 'all_fields' => FALSE, 'fields' => ['rendered'], 'title' => TRUE, 'alt' => TRUE, 'tags' => ['h1' => 3, 'h2' => 2, 'strong' => 1]],
      'ignorecase' => ['weights' => ['preprocess_index' => -15, 'preprocess_query' => -15], 'all_fields' => FALSE, 'fields' => ['title', 'summary', 'rendered']],
      'transliteration' => ['weights' => ['preprocess_index' => -12, 'preprocess_query' => -12], 'all_fields' => FALSE, 'fields' => ['title', 'summary', 'rendered']],
      'tokenizer' => ['weights' => ['preprocess_index' => -6, 'preprocess_query' => -6], 'all_fields' => FALSE, 'fields' => ['title', 'summary', 'rendered'], 'spaces' => '', 'ignored' => '._-', 'overlap_cjk' => 1, 'minimum_word_size' => '2'],
    ],
    'tracker_settings' => ['default' => ['indexing_order' => 'fifo']],
    'options' => ['cron_limit' => 50, 'index_directly' => TRUE],
  ])->save();
}

// Menus.
$menus = [
  'header-strip' => ['Header: notes under the menus', 'The top links must have the same names as in Main navigation. The description of each link is the question before it.'],
  'header-buttons' => ['Header: buttons', 'The last one is the dark button.'],
  'footer-legal' => ['Footer: last line', 'Privacy, terms and the like.'],
];
foreach ($menus as $id => [$label, $help]) {
  if (!Menu::load($id)) {
    Menu::create(['id' => $id, 'label' => $label, 'description' => $help])->save();
  }
}

// The text blocks in the footer.
if (!BlockContentType::load('basic')) {
  BlockContentType::create(['id' => 'basic', 'label' => 'Basic block', 'description' => 'A text, such as the disclosures in the footer.', 'revision' => TRUE])->save();
}
add_body_field();

// Blocks.
$blocks = [
  'header' => ['impeccabyte_header', 'header', 0, 'Site header'],
  'messages' => ['system_messages_block', 'above', -10, 'Messages'],
  'tabs' => ['local_tasks_block', 'above', 0, 'Tabs'],
  'title' => ['page_title_block', 'title', 0, 'Page title'],
  'content' => ['system_main_block', 'content', 0, 'Content'],
  'footer' => ['impeccabyte_footer', 'footer', 0, 'Site footer'],
];
// Installing a theme copies blocks from the previous one. Only ours belong here.
foreach (Block::loadMultiple() as $block) {
  if ($block->getTheme() === 'impeccabyte' && !in_array($block->getPluginId(), array_column($blocks, 0), TRUE)) {
    $block->delete();
  }
}
foreach ($blocks as $id => [$plugin, $region, $weight, $label]) {
  if (!Block::load("impeccabyte_$id")) {
    foreach (Block::loadMultiple() as $block) {
      if ($block->getTheme() === 'impeccabyte' && $block->getPluginId() === $plugin) {
        $block->delete();
      }
    }
    Block::create([
      'id' => "impeccabyte_$id",
      'theme' => 'impeccabyte',
      'plugin' => $plugin,
      'region' => $region,
      'weight' => $weight,
      'settings' => ['id' => $plugin, 'label' => $label, 'label_display' => '0'],
    ])->save();
  }
}

// What editors may do.
if ($role = Role::load('content_editor')) {
  $allow = ['edit site wording', 'administer menu', 'access administration pages', 'view the administration theme', 'access toolbar', 'access content overview',
    'access taxonomy overview', 'create media', 'access media overview', 'administer url aliases', 'administer redirects', 'access block library',
    // Lets an editor take a page down, or keep it as a draft.
    'administer nodes', 'view any unpublished content', 'use text format basic_html', 'update media', 'update any media'];
  foreach (array_keys($types) as $type) {
    array_push($allow, "create $type content", "edit any $type content", "edit own $type content", "delete any $type content", "delete own $type content", "view $type revisions", "revert $type revisions");
  }
  foreach (array_keys($vocabularies) as $vocabulary) {
    array_push($allow, "create terms in $vocabulary", "edit terms in $vocabulary", "delete terms in $vocabulary");
  }
  array_push($allow, 'use text format guide', 'view latest version', 'edit any basic block content', 'view any basic block content history', 'revert any basic block content revisions');
  foreach (['create_new_draft', 'check', 'ready', 'publish', 'archive', 'restore'] as $step) {
    $allow[] = "use guides transition $step";
  }
  allow($role, $allow);
}

// Writers start guides and send them on. Reviewers check them. Neither can
// publish: that takes the Content editor role.
$shared = ['access administration pages', 'view the administration theme', 'access toolbar', 'access content overview', 'view own unpublished content',
  'view latest version', 'use text format basic_html', 'use text format guide', 'access media overview', 'create media', 'view guide revisions'];
foreach ([
  'guide_writer' => ['Guide writer', ['create guide content', 'edit own guide content', 'use guides transition create_new_draft', 'use guides transition check']],
  'guide_reviewer' => ['Guide reviewer', ['edit any guide content', 'view any unpublished content', 'use guides transition create_new_draft', 'use guides transition check', 'use guides transition ready']],
] as $id => [$label, $allow]) {
  allow(Role::load($id) ?? Role::create(['id' => $id, 'label' => $label]), array_merge($shared, $allow));
}

// Titles and descriptions for search engines.
$defaults = \Drupal::entityTypeManager()->getStorage('metatag_defaults');
foreach (['front' => '[site:name] | The hard parts of business, handled', 'node' => NULL] as $id => $title) {
  if ($tag = $defaults->load($id)) {
    $tags = $tag->get('tags');
    if ($title) {
      $tags['title'] = $title;
      $tags['description'] = '[node:field_summary]';
    }
    else {
      $tags['description'] = '[node:field_summary]';
    }
    $tag->set('tags', $tags)->save();
  }
}
if (!$defaults->load('node__service')) {
  $defaults->create(['id' => 'node__service', 'label' => 'Content: Service', 'tags' => ['description' => '[node:field_lead]']])->save();
}

foreach (['node__guide' => ['Content: Guide', '[node:field_summary]'], 'node__author' => ['Content: Guide author', '[node:field_lead]'], 'taxonomy_term__guide_topic' => ['Taxonomy term: Guide topics', '[term:field_lead]']] as $id => [$label, $text]) {
  if (!$defaults->load($id)) {
    $defaults->create(['id' => $id, 'label' => $label, 'tags' => ['description' => $text] + ($id === 'node__guide' ? ['og_type' => 'article'] : [])])->save();
  }
}

// New lines in the site wording get their first text here.
$wording = $config->getEditable('impeccabyte_site.wording');
foreach (Yaml::decode(file_get_contents(\Drupal::service('extension.list.module')->getPath('impeccabyte_site') . '/config/install/impeccabyte_site.wording.yml')) as $key => $text) {
  if ($wording->get($key) === NULL) {
    $wording->set($key, $text);
  }
}
$wording->save();

// Site details. The home and "not found" pages are set by path, never by number.
$config->getEditable('system.site')
  ->set('name', 'Impeccabyte')
  // Emails from the site come from this address.
  ->set('mail', $config->get('system.site')->get('mail') === 'admin@example.com' ? 'howdy@impeccabyte.com' : $config->get('system.site')->get('mail'))
  ->set('page.front', '/home')
  ->set('page.403', '/access-denied')
  ->set('page.404', '/page-not-found')
  ->save();

// Questions and devices have no pages of their own, so they stay off the site map.
if (\Drupal::hasService('simple_sitemap.entity_manager')) {
  $sitemap = \Drupal::service('simple_sitemap.entity_manager');
  $sitemap->enableEntityType('node');
  foreach (['page', 'service', 'guide', 'author'] as $bundle) {
    $sitemap->setBundleSettings('node', $bundle, ['index' => TRUE, 'priority' => 0.5]);
  }
  $sitemap->enableEntityType('taxonomy_term');
  $sitemap->setBundleSettings('taxonomy_term', 'guide_topic', ['index' => TRUE, 'priority' => 0.5]);
}

drupal_flush_all_caches();
// A reference can be older than what it points to. Saving it again records both.
foreach (FieldConfig::loadMultiple() as $field) {
  if (str_starts_with($field->getType(), 'entity_reference') && str_starts_with($field->getName(), 'field_')) {
    $field->save();
  }
}
// Keeps the list of sections current when sections.yml gets a new one.
$field = \Drupal\field\Entity\FieldConfig::loadByName('node', 'page', 'field_sections');
$handler = $field->getSetting('handler_settings');
$handler['target_bundles'] = array_combine($order, $order);
$handler['target_bundles_drag_drop'] = array_map(fn ($weight) => ['enabled' => TRUE, 'weight' => $weight], array_flip($order));
$field->setSetting('handler_settings', $handler)->save();

echo count($schema['sections']), ' sections, ', count($schema['items']), " kinds of items, done.\n";
