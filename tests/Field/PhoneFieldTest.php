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

namespace Austral\FormBundle\Tests\Field;

use Austral\FormBundle\Field\PhoneField;
use Austral\FormBundle\Form\Type\PhoneType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\Validator\Constraints\Regex;

final class PhoneFieldTest extends TestCase
{
  public function testCreate(): void
  {
    $field = PhoneField::create('phone');

    self::assertSame('phone', $field->getName());
    self::assertSame(PhoneType::class, $field->getSymfonyType());
    self::assertNull($field->getFullField());
    self::assertNull($field->getCountryField());
    self::assertNull($field->getDefaultCountry());
    self::assertSame([], $field->getHiddenFields(), 'Without its options, a single input.');
    self::assertSame('phoneField', $field->getPresentation()['field_class']);
    self::assertSame(['full_field' => null, 'country_field' => null, 'default_country' => null], $field->getPresentation()['widget']);
    self::assertSame('tel', $field->getSymfonyOptions()['attr']['autocomplete']);
  }

  public function testOptions(): void
  {
    $field = PhoneField::create('phone', ['full_field' => 'phoneFull', 'country_field' => 'phoneCountry', 'default_country' => ' BE ']);

    self::assertSame('phoneFull', $field->getFullField());
    self::assertSame('phoneCountry', $field->getCountryField());
    self::assertSame('be', $field->getDefaultCountry(), 'Lowercase.');
    self::assertSame(['full_field' => 'phoneFull', 'country_field' => 'phoneCountry', 'default_country' => 'be'], $field->getPresentation()['widget']);
    self::assertSame(['phoneFull', 'phoneCountry'], array_keys($field->getHiddenFields()));
  }

  public function testTheOptionsOfTheHiddenFields(): void
  {
    $getter = static fn (object $object): ?string => null;
    $field = PhoneField::create('phone', [
      'full_field' => 'phoneFull',
      'full_field_options' => ['getter' => $getter, 'attr' => ['data-x' => '1']],
      'country_field' => 'phoneCountry',
      'mapped' => false,
    ]);
    $hidden = $field->getHiddenFields();

    self::assertSame($getter, $hidden['phoneFull']['getter']);
    self::assertSame(['data-x' => '1', 'autocomplete' => 'off'], $hidden['phoneFull']['attr']);
    self::assertFalse($hidden['phoneFull']['required']);
    self::assertFalse($hidden['phoneFull']['error_bubbling'], 'Its errors are shown in the row of the field.');
    self::assertFalse($hidden['phoneCountry']['mapped'], '"mapped" follows the field.');
    self::assertSame(PhoneField::FULL_PATTERN, $hidden['phoneFull']['constraints'][0]->pattern);
    self::assertSame('errors.phone.country', $hidden['phoneCountry']['constraints'][0]->message);
  }

  public function testNoConstraintsWithoutAutoConstraints(): void
  {
    $field = PhoneField::create('phone', ['full_field' => 'phoneFull', 'auto_constraints' => false]);

    self::assertArrayNotHasKey('constraints', $field->getHiddenFields()['phoneFull']);
    self::assertFalse($field->hasAutoConstraints());
  }

  public function testTheAutoConstraint(): void
  {
    $constraints = PhoneField::create('phone')->getAutoConstraints();

    self::assertCount(1, $constraints);
    self::assertInstanceOf(Regex::class, $constraints[0]);
    self::assertSame('errors.phone.number', $constraints[0]->message);
  }

  /**
   * @return iterable<string, array{string, string, bool}>
   */
  public static function patterns(): iterable
  {
    yield 'national number' => [PhoneField::NUMBER_PATTERN, '06 12 34 56 78', true];
    yield 'number with signs' => [PhoneField::NUMBER_PATTERN, '+33 (0)6.12/34-56', true];
    yield 'number without digit' => [PhoneField::NUMBER_PATTERN, '+ ()', false];
    yield 'number with letters' => [PhoneField::NUMBER_PATTERN, 'call 0612', false];
    yield 'number too long' => [PhoneField::NUMBER_PATTERN, str_repeat('1', 31), false];
    yield 'E.164' => [PhoneField::FULL_PATTERN, '+33612345678', true];
    yield 'E.164 without +' => [PhoneField::FULL_PATTERN, '33612345678', false];
    yield 'E.164 with spaces' => [PhoneField::FULL_PATTERN, '+33 6 12 34 56 78', false];
    yield 'E.164 starting with 0' => [PhoneField::FULL_PATTERN, '+0612345678', false];
    yield 'E.164 too long' => [PhoneField::FULL_PATTERN, '+1'.str_repeat('2', 15), false];
    yield 'country' => [PhoneField::COUNTRY_PATTERN, 'fr', true];
    yield 'country uppercase' => [PhoneField::COUNTRY_PATTERN, 'FR', false];
    yield 'country of three letters' => [PhoneField::COUNTRY_PATTERN, 'fra', false];
  }

  #[DataProvider('patterns')]
  public function testThePatterns(string $pattern, string $value, bool $matches): void
  {
    self::assertSame($matches, 1 === preg_match($pattern, $value));
  }

  /**
   * @return iterable<string, array{array<string, mixed>}>
   */
  public static function invalidOptions(): iterable
  {
    yield 'default country of three letters' => [['default_country' => 'fra']];
    yield 'default country with a digit' => [['default_country' => 'f1']];
    yield 'empty name' => [['full_field' => ' ']];
    yield 'name of the field' => [['country_field' => 'phone']];
    yield 'same hidden fields' => [['full_field' => 'phoneData', 'country_field' => 'phoneData']];
  }

  /**
   * @param array<string, mixed> $options
   */
  #[DataProvider('invalidOptions')]
  public function testInvalidOptions(array $options): void
  {
    $this->expectException(InvalidOptionsException::class);

    PhoneField::create('phone', $options);
  }
}
