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

namespace Austral\FormBundle\Field;

use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Range;

/**
 * Austral Number Field.
 *
 * NumberType, or IntegerType with the option "integer" (replaces the 3.x IntegerField). The options of the
 * Symfony type (scale, rounding_mode, html5...) go in "form_options".
 *
 * With "counter" (true by default), the theme of design-bundle renders a button − before the input and a button +
 * after it, which remove / add "step" (1 by default, also for a decimal number: give 0.5, 0.01... for another step,
 * whatever the "scale" of NumberType) without going under "min" or over "max" (no bound when null). The slots
 * "before" / "after" of the field stay, between the buttons and the input. With "auto_constraints", "min" / "max"
 * are also checked on the server (Range).
 *
 *   NumberField::create('quantity', ['integer' => true, 'min' => 1, 'max' => 10]);
 *   NumberField::create('rating', ['min' => 0, 'max' => 5, 'step' => 0.5]);
 *   NumberField::create('price', ['counter' => false]);
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class NumberField extends Field
{
  /**
   * @param string               $name
   * @param array<string, mixed> $options
   *
   * @return self
   */
  public static function create(string $name, array $options = []): self
  {
    return new self($name, $options);
  }

  /**
   * {@inheritdoc}
   */
  protected function configureOptions(OptionsResolver $resolver): void
  {
    parent::configureOptions($resolver);
    $resolver->setDefaults([
      'integer' => false,
      'counter' => true,
      'min' => null,
      'max' => null,
      'step' => 1,
    ]);
    $resolver->setAllowedTypes('integer', 'bool')
      ->setAllowedTypes('counter', 'bool')
      ->setAllowedTypes('min', ['null', 'int', 'float'])
      ->setAllowedTypes('max', ['null', 'int', 'float'])
      ->setAllowedTypes('step', ['int', 'float']);

    $resolver->setNormalizer('min', fn (Options $options, int|float|null $value): int|float|null => $this->normalizeNumber('min', $value, $options['integer']));
    $resolver->setNormalizer('max', function (Options $options, int|float|null $value): int|float|null {
      $value = $this->normalizeNumber('max', $value, $options['integer']);
      if (null !== $value && null !== $options['min'] && $value < $options['min'])
      {
        throw new InvalidOptionsException(\sprintf('The option "max" of the field "%s" must be greater than or equal to its option "min".', $this->name));
      }

      return $value;
    });
    $resolver->setNormalizer('step', function (Options $options, int|float $value): int|float {
      if ($value <= 0)
      {
        throw new InvalidOptionsException(\sprintf('The option "step" of the field "%s" must be greater than 0.', $this->name));
      }

      return $this->normalizeNumber('step', $value, $options['integer']);
    });
  }

  /**
   * normalizeNumber
   * A bound or a step: finite, and a whole number for an integer field.
   *
   * @param string         $option
   * @param int|float|null $value
   * @param bool           $integer
   *
   * @return int|float|null
   *
   * @throws InvalidOptionsException when the value is not finite, or not a whole number for an integer field
   */
  private function normalizeNumber(string $option, int|float|null $value, bool $integer): int|float|null
  {
    if (null === $value || \is_int($value))
    {
      return $value;
    }
    if (!is_finite($value))
    {
      throw new InvalidOptionsException(\sprintf('The option "%s" of the field "%s" must be a finite number.', $option, $this->name));
    }
    if ($integer)
    {
      if (floor($value) !== $value)
      {
        throw new InvalidOptionsException(\sprintf('The option "%s" of the integer field "%s" must be a whole number, %s given.', $option, $this->name, $value));
      }

      return (int) $value;
    }

    return $value;
  }

  /**
   * @return class-string
   */
  public function getSymfonyType(): string
  {
    return $this->options['integer'] ? IntegerType::class : NumberType::class;
  }

  /**
   * @return bool
   */
  public function isInteger(): bool
  {
    return $this->options['integer'];
  }

  /**
   * hasCounter
   * The buttons − and + are rendered around the input.
   *
   * @return bool
   */
  public function hasCounter(): bool
  {
    return $this->options['counter'];
  }

  /**
   * getMin
   *
   * @return int|float|null
   */
  public function getMin(): int|float|null
  {
    return $this->options['min'];
  }

  /**
   * getMax
   *
   * @return int|float|null
   */
  public function getMax(): int|float|null
  {
    return $this->options['max'];
  }

  /**
   * getStep
   *
   * @return int|float
   */
  public function getStep(): int|float
  {
    return $this->options['step'];
  }

  /**
   * Range of "min" / "max", when one of them is given.
   *
   * {@inheritdoc}
   */
  public function getAutoConstraints(): array
  {
    if (null === $this->options['min'] && null === $this->options['max'])
    {
      return [];
    }

    return [new Range(min: $this->options['min'], max: $this->options['max'])];
  }

  /**
   * The counter, its bounds and its step (form.vars.austral.widget), read by the theme of design-bundle.
   *
   * {@inheritdoc}
   */
  protected function getWidget(): array
  {
    return [
      'counter' => $this->options['counter'],
      'min' => $this->options['min'],
      'max' => $this->options['max'],
      'step' => $this->options['step'],
    ];
  }
}
