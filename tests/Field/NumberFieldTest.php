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

use Austral\FormBundle\Field\NumberField;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\Validator\Constraints\Range;

final class NumberFieldTest extends TestCase
{
  public function testNumberType(): void
  {
    $field = NumberField::create('rating', ['form_options' => ['scale' => 2]]);

    self::assertFalse($field->isInteger());
    self::assertSame(NumberType::class, $field->getSymfonyType());
    self::assertSame(2, $field->getSymfonyOptions()['scale']);
  }

  public function testIntegerType(): void
  {
    self::assertSame(IntegerType::class, NumberField::create('views', ['integer' => true])->getSymfonyType());
    self::assertSame(IntegerType::class, NumberField::create('views')->addOption('integer', true)->getSymfonyType());
  }

  public function testTheCounterIsShownByDefault(): void
  {
    // The buttons − and + of design-bundle: by default, for an integer as for a decimal number, step 1 without bounds
    foreach ([NumberField::create('rating'), NumberField::create('views', ['integer' => true])] as $field)
    {
      self::assertTrue($field->hasCounter());
      self::assertSame(['counter' => true, 'min' => null, 'max' => null, 'step' => 1], $field->getPresentation()['widget']);
      self::assertSame([], $field->getAutoConstraints(), 'No bound, no Range.');
    }
  }

  public function testWithoutCounter(): void
  {
    $field = NumberField::create('price', ['counter' => false]);

    self::assertFalse($field->hasCounter());
    self::assertFalse($field->getPresentation()['widget']['counter']);
  }

  public function testTheBoundsAndTheStep(): void
  {
    $field = NumberField::create('rating', ['min' => 0, 'max' => 5, 'step' => 0.5]);

    self::assertSame(0, $field->getMin());
    self::assertSame(5, $field->getMax());
    self::assertSame(0.5, $field->getStep());
    self::assertSame(['counter' => true, 'min' => 0, 'max' => 5, 'step' => 0.5], $field->getPresentation()['widget']);
    self::assertArrayNotHasKey('min', $field->getSymfonyOptions(), 'Not an option of the Symfony type.');
    self::assertArrayNotHasKey('step', $field->getSymfonyOptions());
  }

  public function testAWholeFloatIsAnIntegerForAnIntegerField(): void
  {
    $field = NumberField::create('quantity', ['integer' => true, 'min' => 1.0, 'step' => 2.0]);

    self::assertSame(1, $field->getMin());
    self::assertSame(2, $field->getStep());
  }

  public function testTheRangeOfTheBounds(): void
  {
    $constraints = NumberField::create('quantity', ['integer' => true, 'min' => 1, 'max' => 10])->getAutoConstraints();

    self::assertCount(1, $constraints);
    self::assertInstanceOf(Range::class, $constraints[0]);
    self::assertSame(1, $constraints[0]->min);
    self::assertSame(10, $constraints[0]->max);

    $constraints = NumberField::create('rating', ['min' => 0.5])->getAutoConstraints();
    self::assertInstanceOf(Range::class, $constraints[0]);
    self::assertSame(0.5, $constraints[0]->min);
    self::assertNull($constraints[0]->max, 'A single bound.');
  }

  /**
   * @param array<string, mixed> $options
   */
  #[DataProvider('invalidOptions')]
  public function testInvalidOptions(array $options): void
  {
    $this->expectException(InvalidOptionsException::class);

    NumberField::create('quantity', $options);
  }

  /**
   * @return iterable<string, array{array<string, mixed>}>
   */
  public static function invalidOptions(): iterable
  {
    yield 'max under min' => [['min' => 10, 'max' => 1]];
    yield 'step 0' => [['step' => 0]];
    yield 'negative step' => [['step' => -1]];
    yield 'decimal step of an integer' => [['integer' => true, 'step' => 0.5]];
    yield 'decimal min of an integer' => [['integer' => true, 'min' => 0.5]];
    yield 'infinite max' => [['max' => \INF]];
    yield 'string min' => [['min' => '1']];
  }
}
