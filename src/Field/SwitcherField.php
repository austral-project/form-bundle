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

use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Switcher Field.
 *
 * Radios shown side by side as a segmented control (the switcher of design-bundle), each choice with its own colors
 * (see AbstractChoiceField). A single choice is checked: no "multiple". "theme" (solid, soft, underline) and
 * "switcher_size" (full: the width of the row, compact) are exposed as form.vars.austral.widget.theme and .size;
 * "switcher_size" is not "size", the size of the row common to every field.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class SwitcherField extends AbstractChoiceField
{
  public const string THEME_SOLID = 'solid';
  public const string THEME_SOFT = 'soft';
  public const string THEME_UNDERLINE = 'underline';

  public const string SIZE_FULL = 'full';
  public const string SIZE_COMPACT = 'compact';

  /**
   * create.
   *
   * @param string                  $name
   * @param array<array-key, mixed> $choices Label => value, or label => ['value' => mixed, 'colors' => array<string, string>]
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
      'theme' => self::THEME_SOLID,
      'switcher_size' => self::SIZE_FULL,
    ]);

    $resolver->setAllowedValues('theme', [self::THEME_SOLID, self::THEME_SOFT, self::THEME_UNDERLINE])
      ->setAllowedValues('switcher_size', [self::SIZE_FULL, self::SIZE_COMPACT]);
  }

  /**
   * The switcher is a set of radios: "multiple" is always false, also when given in form_options.
   *
   * @return array<string, mixed>
   */
  public function getSymfonyOptions(): array
  {
    $options = parent::getSymfonyOptions();
    $options['multiple'] = false;

    return $options;
  }

  /**
   * getTheme.
   *
   * @return string
   */
  public function getTheme(): string
  {
    return $this->options['theme'];
  }

  /**
   * getSwitcherSize.
   *
   * @return string
   */
  public function getSwitcherSize(): string
  {
    return $this->options['switcher_size'];
  }

  /**
   * {@inheritdoc}
   */
  protected function getWidget(): array
  {
    return [
      'theme' => $this->options['theme'],
      'size' => $this->options['switcher_size'],
      'colors' => $this->getColorsByChoices(),
    ];
  }
}
