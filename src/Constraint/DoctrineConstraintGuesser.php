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

use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\FormBundle\Field\Field;
use Austral\FormBundle\Form\Type\PhoneType;
use Austral\FormBundle\Mapper\FormMapper;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\FieldMapping;
use Doctrine\ORM\Mapping\MappingException;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Form\Extension\Core\DataAccessor\PropertyPathAccessor;
use Symfony\Component\Form\Extension\Core\Type\ColorType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\SearchType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Validator\Constraints\DateTime;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Type;

/**
 * Austral Doctrine Constraint Guesser.
 *
 * Constraints deduced from the Doctrine mapping of the data class, as the 3.x FormSubscriber did:
 *  - a required field, or a column that is not nullable: NotNull (the field becomes required);
 *  - a string column with a length (not an enum): Length(max);
 *  - a text field: Type (string, integer, numeric) or DateTime, from the column type;
 *  - a text field on a unique column: UniqueEntity on the form.
 *
 * Without a registry, or for a class or a property Doctrine does not manage, only the first rule applies.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class DoctrineConstraintGuesser implements ConstraintGuesserInterface
{
  /**
   * Doctrine column type => Type constraint, for the text fields.
   */
  private const array TYPES = [
    'string' => 'string',
    'integer' => 'integer',
    'float' => 'numeric',
  ];

  /**
   * Doctrine column types that can store an empty text.
   */
  private const array TEXT_COLUMNS = ['string', 'ascii_string', 'text'];

  /**
   * Form types whose empty value can be an empty text. Not PasswordType: an empty password never replaces the other one.
   */
  private const array TEXT_FORM_TYPES = [
    TextType::class,
    TextareaType::class,
    ColorType::class,
    EmailType::class,
    SearchType::class,
    TelType::class,
    UrlType::class,
    PhoneType::class,
  ];

  /**
   * @param ManagerRegistry|null $registry
   */
  public function __construct(private readonly ?ManagerRegistry $registry = null)
  {
  }

  /**
   * {@inheritdoc}
   */
  public function guessFieldConstraints(?string $dataClass, Field $field): array
  {
    if (!$field->hasAutoConstraints() || $field->isDisplayOnly())
    {
      return [];
    }
    $constraints = [];
    $mapping = $this->fieldMapping($dataClass, $field);
    if ($mapping)
    {
      if ('string' === $mapping->type && null === $mapping->enumType && $mapping->length > 0)
      {
        $constraints[] = new Length(max: $mapping->length, maxMessage: 'errors.length.max');
      }
      if ($this->isTextField($field))
      {
        if (\array_key_exists($mapping->type, self::TYPES))
        {
          $constraints[] = new Type(type: self::TYPES[$mapping->type], message: "errors.type.{$mapping->type}");
        }
        elseif ('datetime' === $mapping->type)
        {
          $constraints[] = new DateTime(message: 'errors.type.datetime');
        }
      }
    }
    if ($field->isRequired() || (false === $mapping?->nullable && !$this->isEmptyTextAllowed($field, $mapping)))
    {
      $constraints[] = new NotNull(message: 'errors.not_null');
    }

    return $constraints;
  }

  /**
   * For a column that is not nullable: an optional text field gives an empty text instead of null, and the null of any
   * other field is not written in the object (its setter can refuse it), the NotNull constraint gives the error.
   *
   * {@inheritdoc}
   */
  public function guessFieldOptions(?string $dataClass, Field $field): array
  {
    if (!$field->hasAutoConstraints() || $field->isDisplayOnly())
    {
      return [];
    }
    $mapping = $this->fieldMapping($dataClass, $field);
    if (false !== $mapping?->nullable)
    {
      return [];
    }
    if ($this->isEmptyTextAllowed($field, $mapping))
    {
      return ['empty_data' => ''];
    }
    if (!$field->hasConstraint(NotNull::class))
    {
      return [];
    }

    return ['setter' => static function (object|array &$data, mixed $value, FormInterface $form): void {
      if (null !== $value)
      {
        new PropertyPathAccessor()->setValue($data, $value, $form);
      }
    }];
  }

  /**
   * {@inheritdoc}
   */
  public function guessClassConstraints(?string $dataClass, FormMapper $mapper): array
  {
    $constraints = [];
    foreach ($mapper->getFields() as $field)
    {
      if (!$field->hasAutoConstraints() || $field->isDisplayOnly() || !$this->isTextField($field))
      {
        continue;
      }
      if (true === $this->fieldMapping($dataClass, $field, false)?->unique)
      {
        $constraints[] = new UniqueEntity(fields: $field->getName(), message: 'form.errors.unique');
      }
    }

    return $constraints;
  }

  /**
   * Doctrine mapping of the property behind the field, null when there is none. The property can be in the translation of
   * the data class, whose fields are read and written through their master.
   *
   * @param class-string|null $dataClass
   * @param Field             $field
   * @param bool              $translated false: the properties of the data class only
   *
   * @return FieldMapping|null
   *
   * @throws MappingException
   */
  private function fieldMapping(?string $dataClass, Field $field, bool $translated = true): ?FieldMapping
  {
    if (null === $dataClass || null === $this->registry || !$field->getOption('mapped'))
    {
      return null;
    }
    $metadata = $this->registry->getManagerForClass($dataClass)?->getClassMetadata($dataClass);
    if (!$metadata instanceof ClassMetadata)
    {
      return null;
    }
    if ($metadata->hasField($field->getName()))
    {
      return $metadata->getFieldMapping($field->getName());
    }
    if ($translated && is_a($dataClass, TranslateMasterInterface::class, true) && $metadata->hasAssociation('translates'))
    {
      return $this->fieldMapping($metadata->getAssociationTargetClass('translates'), $field, false);
    }

    return null;
  }

  /**
   * isEmptyTextAllowed
   * An empty value of the field can be stored as an empty text: text column, text field, explicitly optional.
   *
   * @param Field        $field
   * @param FieldMapping $mapping
   *
   * @return bool
   */
  private function isEmptyTextAllowed(Field $field, FieldMapping $mapping): bool
  {
    $type = $field->getSymfonyType();
    if (null === $type || !$field->isOptional() || null !== $mapping->enumType || !\in_array($mapping->type, self::TEXT_COLUMNS, true))
    {
      return false;
    }

    return array_any(self::TEXT_FORM_TYPES, static fn (string $textType): bool => is_a($type, $textType, true));
  }

  /**
   * The type rules of the 3.x only applied to TextField: a field built on TextType (PHP inheritance, so not
   * TextareaType or EmailType, which only declare TextType as their parent form type).
   *
   * @param Field $field
   *
   * @return bool
   */
  private function isTextField(Field $field): bool
  {
    return null !== $field->getSymfonyType() && is_a($field->getSymfonyType(), TextType::class, true);
  }
}
