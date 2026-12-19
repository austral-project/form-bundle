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

use Austral\FormBundle\Form\Type\PhoneType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * Austral Phone Field.
 *
 * An input "tel" (PhoneType, block prefix austral_phone) for the number typed by the user. With "full_field" and
 * "country_field", the field adds two hidden fields next to it, in the same parent form: the international number
 * (E.164, "+33612345678") and the country of the number (ISO 3166-1 alpha-2, lowercase: "fr"), filled in the browser
 * by the phone script of design-bundle. They are mapped on their own property (their name), or read and written by
 * the getter / setter given in "full_field_options" / "country_field_options" (any option of HiddenType). Without
 * these options, the field is a single input. "default_country" is the country shown when the field has no country.
 *
 * With "auto_constraints", the values are checked without library of phone numbers: the number typed has digits,
 * spaces and the signs + ( ) . / - only (at most 30 characters), the international number is "+" and 2 to 15 digits
 * (E.164), the country two lowercase letters. Whether the number exists in its country is not checked.
 *
 *   PhoneField::create('phone', ['full_field' => 'phoneFull', 'country_field' => 'phoneCountry', 'default_country' => 'fr']);
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class PhoneField extends Field
{
  /**
   * The number typed: a digit at least, digits, spaces and + ( ) . / - only, 30 characters at most.
   */
  public const string NUMBER_PATTERN = '#^(?=.*\d)[\d\s+()./-]{1,30}$#';

  /**
   * The international number: E.164, "+" then 2 to 15 digits, the first one not 0.
   */
  public const string FULL_PATTERN = '#^\+[1-9]\d{1,14}$#';

  /**
   * The country: ISO 3166-1 alpha-2, lowercase (iso2 of intl-tel-input).
   */
  public const string COUNTRY_PATTERN = '#^[a-z]{2}$#';

  /**
   * @var class-string|null
   */
  protected ?string $symfonyType = PhoneType::class;

  /**
   * create.
   *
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
      'full_field' => null,
      'country_field' => null,
      'full_field_options' => [],
      'country_field_options' => [],
      'default_country' => null,
    ]);
    $resolver->setAllowedTypes('full_field', ['null', 'string'])
      ->setAllowedTypes('country_field', ['null', 'string'])
      ->setAllowedTypes('full_field_options', 'array')
      ->setAllowedTypes('country_field_options', 'array')
      ->setAllowedTypes('default_country', ['null', 'string']);

    $resolver->setNormalizer('full_field', fn (Options $options, ?string $value): ?string => $this->normalizeHiddenName('full_field', $value));
    $resolver->setNormalizer('country_field', function (Options $options, ?string $value): ?string {
      $value = $this->normalizeHiddenName('country_field', $value);
      if (null !== $value && $value === $options['full_field'])
      {
        throw new InvalidOptionsException(\sprintf('The options "full_field" and "country_field" of the field "%s" must be different.', $this->name));
      }

      return $value;
    });
    $resolver->setNormalizer('default_country', function (Options $options, ?string $value): ?string {
      if (null === $value)
      {
        return null;
      }
      $value = strtolower(trim($value));
      if (1 !== preg_match(self::COUNTRY_PATTERN, $value))
      {
        throw new InvalidOptionsException(\sprintf('The option "default_country" of the field "%s" must be a country code of two letters (ISO 3166-1 alpha-2), "%s" given.', $this->name, $value));
      }

      return $value;
    });
  }

  /**
   * normalizeHiddenName
   * The name of a hidden field: null, or a name that is not empty and is not the name of the field itself.
   *
   * @param string      $option
   * @param string|null $value
   *
   * @return string|null
   *
   * @throws InvalidOptionsException when the name is empty or is the name of the field
   */
  private function normalizeHiddenName(string $option, ?string $value): ?string
  {
    if (null === $value)
    {
      return null;
    }
    $value = trim($value);
    if ('' === $value || $value === $this->name)
    {
      throw new InvalidOptionsException(\sprintf('The option "%s" of the field "%s" must be the name of another field.', $option, $this->name));
    }

    return $value;
  }

  /**
   * getFullField
   * Name of the hidden field of the international number, null without it.
   *
   * @return string|null
   */
  public function getFullField(): ?string
  {
    return $this->options['full_field'];
  }

  /**
   * getCountryField
   * Name of the hidden field of the country, null without it.
   *
   * @return string|null
   */
  public function getCountryField(): ?string
  {
    return $this->options['country_field'];
  }

  /**
   * getDefaultCountry
   *
   * @return string|null
   */
  public function getDefaultCountry(): ?string
  {
    return $this->options['default_country'];
  }

  /**
   * {@inheritdoc}
   */
  public function getAutoConstraints(): array
  {
    return [new Regex(pattern: self::NUMBER_PATTERN, message: 'errors.phone.number')];
  }

  /**
   * {@inheritdoc}
   */
  public function getSymfonyOptions(): array
  {
    $options = parent::getSymfonyOptions();
    $options['attr'] += ['autocomplete' => 'tel'];

    return $options;
  }

  /**
   * The input of the number, then its hidden fields (international number, country) in the same parent form.
   *
   * {@inheritdoc}
   *
   * @throws \LogicException when the parent form already has a field with the name of a hidden field
   */
  public function addToForm(FormBuilderInterface $builder, array $options): void
  {
    parent::addToForm($builder, $options);
    foreach ($this->getHiddenFields() as $name => $hiddenOptions)
    {
      if ($builder->has($name))
      {
        throw new \LogicException(\sprintf('The phone field "%s" adds the hidden field "%s": the form already has a field with this name.', $this->name, $name));
      }
      $builder->add($name, HiddenType::class, $hiddenOptions);
    }
  }

  /**
   * getHiddenFields
   * The options of the hidden fields (HiddenType) added next to the input, by name: none, one or both.
   *
   * @return array<string, array<string, mixed>>
   */
  public function getHiddenFields(): array
  {
    $fields = [];
    if (null !== $this->options['full_field'])
    {
      $fields[$this->options['full_field']] = $this->hiddenOptions($this->options['full_field_options'], self::FULL_PATTERN, 'errors.phone.full');
    }
    if (null !== $this->options['country_field'])
    {
      $fields[$this->options['country_field']] = $this->hiddenOptions($this->options['country_field_options'], self::COUNTRY_PATTERN, 'errors.phone.country');
    }

    return $fields;
  }

  /**
   * hiddenOptions
   * The options of a hidden field: those given win, "mapped" follows the field. Its errors stay on it (no bubbling):
   * the theme shows them in the row of the field. With "auto_constraints", the Regex of its value.
   *
   * @param array<string, mixed> $options options given (full_field_options, country_field_options)
   * @param string               $pattern
   * @param string               $message
   *
   * @return array<string, mixed>
   */
  private function hiddenOptions(array $options, string $pattern, string $message): array
  {
    $options += [
      'required' => false,
      'mapped' => $this->options['mapped'],
      'error_bubbling' => false,
    ];
    $options['attr'] = ($options['attr'] ?? []) + ['autocomplete' => 'off'];
    if ($this->options['auto_constraints'])
    {
      $options['constraints'] = array_merge($options['constraints'] ?? [], [new Regex(pattern: $pattern, message: $message)]);
    }

    return $options;
  }

  /**
   * Names of the hidden fields and the default country (form.vars.austral.widget). PhoneType adds the key of the field
   * (its id) and the ids of the hidden fields to the view.
   *
   * {@inheritdoc}
   */
  protected function getWidget(): array
  {
    return [
      'full_field' => $this->options['full_field'],
      'country_field' => $this->options['country_field'],
      'default_country' => $this->options['default_country'],
    ];
  }
}
