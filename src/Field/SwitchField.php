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

use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Switch Field.
 *
 * A checkbox shown as a switch (or as a checkbox: "appearance", replaces the 3.x CheckboxField). Its appearance
 * and its colors are exposed as form.vars.austral.widget; the colors as CSS variables in "style".
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class SwitchField extends Field
{
  public const string APPEARANCE_SWITCH = 'switch';
  public const string APPEARANCE_CHECKBOX = 'checkbox';

  /**
   * @var class-string|null
   */
  protected ?string $symfonyType = CheckboxType::class;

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
      'appearance' => self::APPEARANCE_SWITCH,
    ]);
    $resolver->setAllowedValues('appearance', [self::APPEARANCE_SWITCH, self::APPEARANCE_CHECKBOX]);

    $resolver->setOptions('button_colors', static function (OptionsResolver $colors): void {
      $colors->setDefaults(['enabled' => null, 'disabled' => null])
        ->setAllowedTypes('enabled', ['null', 'string'])
        ->setAllowedTypes('disabled', ['null', 'string']);
    });
    $resolver->setOptions('background_colors', static function (OptionsResolver $colors): void {
      $colors->setDefaults(['enabled' => null, 'disabled' => null])
        ->setAllowedTypes('enabled', ['null', 'string'])
        ->setAllowedTypes('disabled', ['null', 'string']);
    });
  }

  /**
   * {@inheritdoc}
   */
  public function getSymfonyOptions(): array
  {
    $options = parent::getSymfonyOptions();
    $options['attr'] += ['autocomplete' => 'off'];
    // A checkbox always has a value (checked or not): "required" would make the browser refuse the form while the box
    // is not checked. The field becomes required by the NotNull constraint of a boolean column (auto constraints), the
    // constraint stays; form_options can still set it
    if (!\array_key_exists('required', $this->options['form_options']))
    {
      $options['required'] = false;
    }

    return $options;
  }

  /**
   * Colors of the switch, as variables of the theme of the toggle of design-bundle (_choice.scss): button_colors is the
   * color of the indicator, background_colors the background; enabled when it is on (checked), disabled when it is
   * off. Without color, the values of the theme.
   *
   * @return string
   */
  public function getStyle(): string
  {
    $variables = [
      'button_colors' => ['enabled' => '--form-toggle-indicator-color-checked', 'disabled' => '--form-toggle-indicator-color'],
      'background_colors' => ['enabled' => '--form-toggle-background-color-checked', 'disabled' => '--form-toggle-background-color'],
    ];
    $styles = [];
    foreach ($variables as $option => $states)
    {
      foreach ($states as $state => $variable)
      {
        if (null !== $this->options[$option][$state])
        {
          $styles[] = "{$variable}: {$this->options[$option][$state]};";
        }
      }
    }

    return implode(' ', $styles);
  }

  /**
   * {@inheritdoc}
   */
  protected function getWidget(): array
  {
    return [
      'appearance' => $this->options['appearance'],
      'style' => $this->getStyle(),
    ];
  }
}
