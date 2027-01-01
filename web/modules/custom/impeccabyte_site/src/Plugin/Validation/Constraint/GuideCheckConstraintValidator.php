<?php

declare(strict_types=1);

namespace Drupal\impeccabyte_site\Plugin\Validation\Constraint;

use Drupal\node\NodeInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Checks a guide each time someone saves it in the admin panel.
 */
final class GuideCheckConstraintValidator extends ConstraintValidator {

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    assert($constraint instanceof GuideCheckConstraint);
    if (!$value instanceof NodeInterface || $value->bundle() !== 'guide') {
      return;
    }
    $fail = fn (string $field, string $message, array $values = []) => $this->context->buildViolation($message, $values)->atPath($field)->addViolation();
    $length = mb_strlen((string) $value->get('field_summary')->value);
    if ($length > 160) {
      $fail('field_summary', $constraint->long, ['@count' => $length]);
    }
    if (count($value->get('field_takeaways')) > 5) {
      $fail('field_takeaways', $constraint->takeaways);
    }
    if (count($value->get('field_related')) > 3) {
      $fail('field_related', $constraint->related);
    }
    if (!$value->get('field_needs_check')->value || $value->get('moderation_state')->value !== 'published') {
      return;
    }
    if ($value->get('field_sources')->isEmpty()) {
      $fail('field_sources', $constraint->sources);
    }
    if ($value->get('field_checked_by')->isEmpty()) {
      $fail('field_checked_by', $constraint->unchecked);
    }
    elseif ($value->get('field_checked_by')->target_id === $value->get('field_author')->target_id) {
      $fail('field_checked_by', $constraint->same);
    }
    if ($value->get('field_checked_on')->isEmpty()) {
      $fail('field_checked_on', $constraint->date);
    }
  }

}
