<?php

namespace App\Shared\Validator;

use App\Shared\Resolver\TodayResolver;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class NotInFutureValidator extends ConstraintValidator
{
    public function __construct(
        private readonly TodayResolver $todayResolver,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof NotInFuture) {
            throw new UnexpectedTypeException($constraint, NotInFuture::class);
        }

        if (null === $value) {
            return;
        }

        if (!$value instanceof \DateTimeInterface) {
            throw new UnexpectedValueException($value, \DateTimeInterface::class);
        }

        if ($value->format('Y-m-d') > $this->todayResolver->today()->format('Y-m-d')) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }
}
