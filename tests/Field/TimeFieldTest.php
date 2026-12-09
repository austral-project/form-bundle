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

use Austral\FormBundle\Field\TimeField;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\TimeType;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;

final class TimeFieldTest extends TestCase
{
  public function testTimepickerByDefault(): void
  {
    $field = TimeField::create('openingAt', ['attr' => ['class' => 'time']]);
    $options = $field->getSymfonyOptions();
    $config = json_decode($options['attr']['data-timepicker-options'], true, 512, \JSON_THROW_ON_ERROR);

    self::assertSame(TimeType::class, $field->getSymfonyType());
    self::assertSame('single_text', $options['widget']);
    self::assertFalse($options['with_seconds']);
    self::assertFalse($options['html5']);
    self::assertSame('time', $options['attr']['class']);
    self::assertTrue($options['attr']['data-timepicker']);
    self::assertArrayNotHasKey('data-clockpicker', $options['attr']);
    self::assertSame(['language' => 'en', 'choicesEnabled' => ['hours', 'minutes'], 'visible' => false], $config);
    self::assertSame('austral-picto-clock', $field->getPresentation()['picto']);
  }

  public function testSecondsEnabled(): void
  {
    $options = TimeField::create('openingAt', ['timepicker_options' => ['choicesEnabled' => ['hours', 'minutes', 'seconds']]])->getSymfonyOptions();

    self::assertTrue($options['with_seconds']);
  }

  public function testUnknownChoiceRejected(): void
  {
    $this->expectException(InvalidOptionsException::class);

    TimeField::create('openingAt', ['timepicker_options' => ['choicesEnabled' => ['hours', 'days']]]);
  }

  public function testWithoutPicker(): void
  {
    $options = TimeField::create('openingAt', ['picker' => false])->getSymfonyOptions();

    self::assertSame('single_text', $options['widget']);
    self::assertArrayNotHasKey('data-timepicker', $options['attr']);
    self::assertArrayNotHasKey('html5', $options);
  }
}
