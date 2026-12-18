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

use Austral\FormBundle\Field\SwitcherField;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Exception\UndefinedOptionsException;

final class SwitcherFieldTest extends TestCase
{
  public function testRadios(): void
  {
    $field = SwitcherField::create('isEnabled', ['choices.no' => false, 'choices.yes' => true]);
    $options = $field->getSymfonyOptions();

    self::assertSame(ChoiceType::class, $field->getSymfonyType());
    self::assertSame(['choices.no' => false, 'choices.yes' => true], $options['choices']);
    self::assertTrue($options['expanded']);
    self::assertFalse($options['multiple']);
    self::assertFalse($options['placeholder']);
    self::assertSame(['class' => 'field_choices_yes', 'autocomplete' => 'off'], $options['choice_attr'](true, 'choices.yes'));
  }

  public function testDefaults(): void
  {
    $field = SwitcherField::create('isEnabled', ['yes' => true, 'no' => false]);

    self::assertSame(SwitcherField::THEME_SOLID, $field->getTheme());
    self::assertSame(SwitcherField::SIZE_FULL, $field->getSwitcherSize());
    self::assertNull($field->getSize(), 'switcher_size is not the size of the row.');
    self::assertSame(['theme' => 'solid', 'size' => 'full', 'colors' => []], $field->getPresentation()['widget']);
    self::assertSame('switcherField', $field->getPresentation()['field_class']);
  }

  public function testWidget(): void
  {
    $widget = SwitcherField::create('status', [
      'draft' => ['value' => 'draft', 'colors' => ['backgroundHighlight' => 'grey', 'colorChecked' => 'white']],
      'published' => 'published',
    ], [
      'theme' => SwitcherField::THEME_UNDERLINE,
      'switcher_size' => SwitcherField::SIZE_COMPACT,
      'choices_colors' => ['colorChecked' => 'blue'],
    ])->getPresentation()['widget'];

    self::assertSame([
      'theme' => 'underline',
      'size' => 'compact',
      'colors' => [
        'draft' => ['backgroundHighlight' => 'grey', 'colorChecked' => 'white'],
        'published' => ['colorChecked' => 'blue'],
      ],
    ], $widget);
  }

  public function testNeverMultiple(): void
  {
    self::assertFalse(SwitcherField::create('days', ['Monday' => 1], ['form_options' => ['multiple' => true]])->getSymfonyOptions()['multiple']);
  }

  public function testMultipleIsNotAnOption(): void
  {
    $this->expectException(UndefinedOptionsException::class);

    SwitcherField::create('days', ['Monday' => 1], ['multiple' => true]);
  }

  public function testUnknownThemeRejected(): void
  {
    $this->expectException(InvalidOptionsException::class);

    SwitcherField::create('status', ['a' => 'a'], ['theme' => 'outline']);
  }

  public function testUnknownSizeRejected(): void
  {
    $this->expectException(InvalidOptionsException::class);

    SwitcherField::create('status', ['a' => 'a'], ['switcher_size' => 'large']);
  }

  public function testUnknownColorRejected(): void
  {
    $this->expectException(UndefinedOptionsException::class);

    SwitcherField::create('status', ['a' => ['value' => 'a', 'colors' => ['background' => 'red']]]);
  }
}
