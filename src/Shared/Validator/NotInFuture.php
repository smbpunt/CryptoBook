<?php

namespace App\Shared\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * A date up to today, in Paris time.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD)]
final class NotInFuture extends Constraint
{
    public string $message = 'La date ne peut pas être dans le futur.';
}
