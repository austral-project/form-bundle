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

use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\OptionsResolver\OptionsResolver;

use function Symfony\Component\String\u;

/**
 * Austral Choice Field.
 *
 * Radios (checkboxes with "multiple"), each choice with its own colors. A choice is a value, or
 * ['value' => mixed, 'colors' => array]; without colors, "choices_colors" applies, otherwise the colors of the
 * theme. Colors: backgroundHighlight (background of the choice checked), color, colorHover, colorChecked (label).
 * The colors are exposed as form.vars.austral.widget.colors, by label (only the choices with colors).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ChoiceField extends Field
{
  public const string DIRECTION_HORIZONTAL = 'horizontal';
  public const string DIRECTION_VERTICAL = 'vertical';

  /**
   * Colors of a choice, as the options of the switcher of design-bundle (data-choice-options).
   */
  public const array COLORS = ['backgroundHighlight', 'color', 'colorHover', 'colorChecked'];

  /**
   * @var class-string|null
   */
  protected ?string $symfonyType = ChoiceType::class;

  /**
   * @param string                  $name
   * @param array<array-key, mixed> $choices Label => value, or label => ['value' => mixed, 'colors' => array<string, string>]
   * @param array<string, mixed>    $options
   */
  public function __construct(string $name, array $choices, array $options = [])
  {
    parent::__construct($name, ['choices' => $choices] + $options);
  }

  /**
   * @param string                  $name
   * @param array<array-key, mixed> $choices
   * @param array<string, mixed>    $options
   *
   * @return self
   */
  public static function create(string $name, array $choices, array $options = []): self
  {
    return new self($name, $choices, $options);
  }

  /**
   * {@inheritdoc}
   */
  protected function configureOptions(OptionsResolver $resolver): void
  {
    parent::configureOptions($resolver);
    $resolver->setDefaults([
      'choices' => [],
      'multiple' => false,
      'direction' => self::DIRECTION_HORIZONTAL,
    ]);

    $resolver->setAllowedTypes('choices', 'array')
      ->setAllowedTypes('multiple', 'bool')
      ->setAllowedValues('direction', [self::DIRECTION_HORIZONTAL, self::DIRECTION_VERTICAL]);
    $resolver->setOptions('choices_colors', static function (OptionsResolver $colors): void {
      self::configureColors($colors);
    });

    $resolver->setNormalizer('choices', static function ($options, array $choices): array {
      $normalized = [];
      foreach ($choices as $label => $choice)
      {
        if (!\is_array($choice))
        {
          $choice = ['value' => $choice];
        }
        if ($unknown = array_diff(array_keys($choice), ['value', 'colors']))
        {
          throw new \InvalidArgumentException(\sprintf('Unknown keys "%s" in the choice "%s".', implode('", "', $unknown), $label));
        }
        $colors = new OptionsResolver();
        self::configureColors($colors);
        $normalized[$label] = ['value' => $choice['value'] ?? null, 'colors' => $colors->resolve($choice['colors'] ?? [])];
      }

      return $normalized;
    });
  }

  /**
   * @return array<array-key, mixed> Label => value
   */
  public function getChoices(): array
  {
    return array_map(static fn (array $choice): mixed => $choice['value'], $this->options['choices']);
  }

  /**
   * Colors of the choices: those of the choice, else those of choices_colors; the choices without color are left out.
   *
   * @return array<array-key, array<string, string>> Label => colors
   */
  public function getColorsByChoices(): array
  {
    $colors = [];
    foreach ($this->options['choices'] as $label => $choice)
    {
      $choiceColors = [];
      foreach (self::COLORS as $key)
      {
        $color = $choice['colors'][$key] ?? $this->options['choices_colors'][$key];
        if (null !== $color)
        {
          $choiceColors[$key] = $color;
        }
      }
      if ([] !== $choiceColors)
      {
        $colors[$label] = $choiceColors;
      }
    }

    return $colors;
  }

  /**
   * {@inheritdoc}
   */
  public function getSymfonyOptions(): array
  {
    $options = parent::getSymfonyOptions();
    $autocomplete = $options['attr']['autocomplete'] ?? 'off';
    $options += [
      'choices' => $this->getChoices(),
      'multiple' => $this->options['multiple'],
      'expanded' => true,
      'placeholder' => false,
      'choice_attr' => static fn (mixed $value, string|int $label): array => [
        'class' => 'field_'.u(str_replace('.', ' ', strtolower((string) $label)))->snake()->toString(),
        'autocomplete' => $autocomplete,
      ],
    ];

    return $options;
  }

  /**
   * {@inheritdoc}
   */
  protected function getWidget(): array
  {
    return [
      'multiple' => $this->options['multiple'],
      'direction' => $this->options['direction'],
      'colors' => $this->getColorsByChoices(),
    ];
  }

  /**
   * Options of the colors of a choice: CSS colors, null for the color of the theme.
   *
   * @param OptionsResolver $resolver
   *
   * @return void
   */
  private static function configureColors(OptionsResolver $resolver): void
  {
    foreach (self::COLORS as $key)
    {
      $resolver->setDefault($key, null)->setAllowedTypes($key, ['null', 'string']);
    }
  }
}
