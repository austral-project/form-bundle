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

use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Date Field (the 3.x DatePicker).
 *
 * DateType as a single text input, with the date picker of design-bundle (datepicker.js): "datepicker_options" is its
 * configuration, given as JSON in data-datepicker-options (language: texts, en or fr; locale: format of the value;
 * dateLimitMin / dateLimitMax: first and last dates, yyyy-MM-dd, dd/MM/yyyy or "now"; visible: panel always open).
 * "date_format" (ICU) is dd/MM/yyyy or yyyy-MM-dd; the locale of the picker follows it unless given.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class DateField extends Field
{
  /**
   * Formats of the date (ICU) and the locale which writes them in the input (datepicker.js of design-bundle writes the
   * short date of its locale and reads dd/MM/yyyy and yyyy-MM-dd).
   *
   * @var array<string, string>
   */
  public const array LOCALES = [
    'dd/MM/yyyy' => 'en-GB',
    'yyyy-MM-dd' => 'sv-SE',
  ];

  /**
   * @var class-string|null
   */
  protected ?string $symfonyType = DateType::class;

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
      'picto' => 'austral-picto-calendar',
      'date_format' => 'dd/MM/yyyy',
    ]);
    $resolver->setAllowedTypes('date_format', 'string');
    $resolver->setAllowedValues('date_format', array_keys(self::LOCALES));
    $resolver->setOptions('datepicker_options', static function (OptionsResolver $picker, Options $parent): void {
      $picker->setDefaults([
        'language' => 'en',
        'locale' => self::LOCALES[$parent['date_format']] ?? 'en-GB',
        'dateLimitMin' => null,
        'dateLimitMax' => null,
        'visible' => false,
      ])
        ->setAllowedTypes('language', 'string')
        ->setAllowedTypes('locale', 'string')
        ->setAllowedTypes('dateLimitMin', ['null', 'string'])
        ->setAllowedTypes('dateLimitMax', ['null', 'string'])
        ->setAllowedTypes('visible', 'bool');
    });
  }

  /**
   * {@inheritdoc}
   */
  public function getSymfonyOptions(): array
  {
    $options = parent::getSymfonyOptions();
    $options += [
      'widget' => 'single_text',
      'format' => $this->options['date_format'],
      'html5' => false,
    ];
    $options['attr']['data-datepicker'] = true;
    $options['attr']['data-datepicker-options'] = json_encode($this->options['datepicker_options'], \JSON_THROW_ON_ERROR);

    return $options;
  }
}
