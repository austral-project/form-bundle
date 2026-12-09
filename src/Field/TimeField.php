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

use Symfony\Component\Form\Extension\Core\Type\TimeType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Time Field (the 3.x TimeField and ClockPicker).
 *
 * TimeType as a single text input. With "picker" (default), the time picker of design-bundle (timepicker.js) is used:
 * "timepicker_options" is its configuration, given as JSON in data-timepicker-options (language: texts, en or fr;
 * choicesEnabled: parts of the time, hours, minutes and seconds; visible: panel always open). The value is HH:mm, or
 * HH:mm:ss with the seconds.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TimeField extends Field
{
  /**
   * @var class-string|null
   */
  protected ?string $symfonyType = TimeType::class;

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
      'picto' => 'austral-picto-clock',
      'picker' => true,
    ]);
    $resolver->setAllowedTypes('picker', 'bool');
    $resolver->setOptions('timepicker_options', static function (OptionsResolver $picker): void {
      $picker->setDefaults([
        'language' => 'en',
        'choicesEnabled' => ['hours', 'minutes'],
        'visible' => false,
      ])
        ->setAllowedTypes('language', 'string')
        ->setAllowedTypes('choicesEnabled', 'string[]')
        ->setAllowedValues('choicesEnabled', static fn (array $choices): bool => [] !== $choices && [] === array_diff($choices, ['hours', 'minutes', 'seconds']))
        ->setAllowedTypes('visible', 'bool');
    });
  }

  /**
   * {@inheritdoc}
   */
  public function getSymfonyOptions(): array
  {
    $options = parent::getSymfonyOptions();
    $options += ['widget' => 'single_text'];
    if (!$this->options['picker'])
    {
      return $options;
    }
    $options += ['with_seconds' => \in_array('seconds', $this->options['timepicker_options']['choicesEnabled'], true), 'html5' => false];
    $options['attr']['data-timepicker'] = true;
    $options['attr']['data-timepicker-options'] = json_encode($this->options['timepicker_options'], \JSON_THROW_ON_ERROR);

    return $options;
  }
}
