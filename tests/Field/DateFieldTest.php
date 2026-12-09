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

use Austral\FormBundle\Field\DateField;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Exception\UndefinedOptionsException;

final class DateFieldTest extends TestCase
{
  public function testSingleTextWithPicker(): void
  {
    $field = DateField::create('publishedAt');
    $options = $field->getSymfonyOptions();
    $config = json_decode($options['attr']['data-datepicker-options'], true, 512, \JSON_THROW_ON_ERROR);

    self::assertSame(DateType::class, $field->getSymfonyType());
    self::assertSame('single_text', $options['widget']);
    self::assertSame('dd/MM/yyyy', $options['format']);
    self::assertFalse($options['html5']);
    self::assertTrue($options['attr']['data-datepicker']);
    self::assertSame(['language' => 'en', 'locale' => 'en-GB', 'dateLimitMin' => null, 'dateLimitMax' => null, 'visible' => false], $config);
    self::assertSame('austral-picto-calendar', $field->getPresentation()['picto']);
  }

  public function testLocaleFollowsTheDateFormat(): void
  {
    $field = DateField::create('publishedAt', ['date_format' => 'yyyy-MM-dd', 'datepicker_options' => ['language' => 'fr']]);
    $config = json_decode($field->getSymfonyOptions()['attr']['data-datepicker-options'], true, 512, \JSON_THROW_ON_ERROR);

    self::assertIsArray($config);
    self::assertSame('sv-SE', $config['locale']);
    self::assertSame('fr', $config['language']);
    self::assertSame('yyyy-MM-dd', $field->getSymfonyOptions()['format']);
  }

  public function testDateLimits(): void
  {
    $config = json_decode(DateField::create('publishedAt', ['datepicker_options' => ['dateLimitMin' => '2026-01-01', 'dateLimitMax' => '2026-12-31']])->getSymfonyOptions()['attr']['data-datepicker-options'], true, 512, \JSON_THROW_ON_ERROR);

    self::assertIsArray($config);
    self::assertSame('2026-01-01', $config['dateLimitMin']);
    self::assertSame('2026-12-31', $config['dateLimitMax']);
  }

  public function testUnknownDateFormatRejected(): void
  {
    $this->expectException(InvalidOptionsException::class);

    DateField::create('publishedAt', ['date_format' => 'MM/dd/yyyy']);
  }

  public function testUnknownPickerOptionRejected(): void
  {
    $this->expectException(UndefinedOptionsException::class);

    DateField::create('publishedAt', ['datepicker_options' => ['format' => 'd/m/Y']]);
  }
}
