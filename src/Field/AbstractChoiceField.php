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
 * Austral Abstract Choice Field.
 *
 * Base of the expanded choice fields (ChoiceField, SwitcherField), each choice with its own colors. A choice is a
 * value, or ['value' => mixed, 'colors' => array]; without colors, "choices_colors" applies, otherwise the colors of
 * the theme. Colors: backgroundHighlight (background of the choice checked), color, colorHover, colorChecked (label).
 * The colors are exposed as form.vars.austral.widget.colors, by label (only the choices with colors).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
abstract class AbstractChoiceField extends Field
{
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
   * {@inheritdoc}
   */
  protected function configureOptions(OptionsResolver $resolver): void
  {
    parent::configureOptions($resolver);
    $resolver->setDefaults([
      'choices' => [],
    ]);

    $resolver->setAllowedTypes('choices', 'array');
    $resolver->setOptions('choices_colors', function (OptionsResolver $colors): void {
      $this->configureColors($colors);
    });

    $resolver->setNormalizer('choices', function ($options, array $choices): array {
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
        $this->configureColors($colors);
        $normalized[$label] = ['value' => $choice['value'] ?? null, 'colors' => $colors->resolve($choice['colors'] ?? [])];
      }

      return $normalized;
    });
  }

  /**
   * getChoices.
   *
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
   * Options of the colors of a choice: CSS colors, null for the color of the theme.
   *
   * @param OptionsResolver $resolver
   *
   * @return void
   */
  private function configureColors(OptionsResolver $resolver): void
  {
    foreach (self::COLORS as $key)
    {
      $resolver->setDefault($key, null)->setAllowedTypes($key, ['null', 'string']);
    }
  }
}
