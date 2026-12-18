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
 * Austral Choice Field.
 *
 * Radios (checkboxes with "multiple") shown as a list of choices, each choice with its own colors (see
 * AbstractChoiceField). For radios shown side by side as a segmented control, use SwitcherField.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ChoiceField extends AbstractChoiceField
{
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
      'multiple' => false,
    ]);

    $resolver->setAllowedTypes('multiple', 'bool');
  }

  /**
   * {@inheritdoc}
   */
  public function getSymfonyOptions(): array
  {
    $options = parent::getSymfonyOptions();
    $options += ['multiple' => $this->options['multiple']];

    return $options;
  }

  /**
   * {@inheritdoc}
   */
  protected function getWidget(): array
  {
    return [
      'multiple' => $this->options['multiple'],
      'colors' => $this->getColorsByChoices(),
    ];
  }
}
