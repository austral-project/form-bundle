<?php

/*
 * This file is part of the Austral Form Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\FormBundle\Constraint;

use Austral\FormBundle\Field\Field;
use Austral\FormBundle\Mapper\FormMapper;
use Symfony\Component\Validator\Constraint;

/**
 * Austral Constraint Guesser.
 *
 * Constraints and options added automatically to the fields of an AustralFormType (option "auto_constraints" of a field).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface ConstraintGuesserInterface
{
  /**
   * Constraints of one field.
   *
   * @param class-string|null $dataClass
   * @param Field             $field
   *
   * @return list<Constraint>
   */
  public function guessFieldConstraints(?string $dataClass, Field $field): array;

  /**
   * guessFieldOptions
   * Options of the Symfony form type of one field, so that an empty value never breaks the object. Called when the
   * constraints of the field are final; the options given by the project win.
   *
   * @param class-string|null $dataClass
   * @param Field             $field
   *
   * @return array<string, mixed>
   */
  public function guessFieldOptions(?string $dataClass, Field $field): array;

  /**
   * Constraints of the form itself (UniqueEntity for example), added to the "constraints" option of the root form.
   *
   * @param class-string|null $dataClass
   * @param FormMapper        $mapper
   *
   * @return list<Constraint>
   */
  public function guessClassConstraints(?string $dataClass, FormMapper $mapper): array;
}
