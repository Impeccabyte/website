<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * What a guide needs before visitors can see it.
 */
#[Constraint(
  id: 'GuideCheck',
  label: new TranslatableMarkup('Guide is checked'),
  type: ['entity:node'],
)]
final class GuideCheckConstraint extends SymfonyConstraint {

  public string $long = 'The summary has @count characters. Keep it to 160.';
  public string $takeaways = 'Keep the short version to five lines.';
  public string $related = 'Pick up to three guides.';
  public string $sources = 'This guide states a law, a tax or a fee. Add at least one source before you publish it.';
  public string $unchecked = 'This guide states a law, a tax or a fee. Say who checked it before you publish it.';
  public string $same = 'Someone other than the writer has to check this guide.';
  public string $date = 'Add the date of the check.';

}
