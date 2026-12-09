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

use Austral\FormBundle\Field\ChoiceField;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Exception\UndefinedOptionsException;

final class ChoiceFieldTest extends TestCase
{
  public function testRadios(): void
  {
    $field = ChoiceField::create('isPublished', ['choices.yes' => true, 'choices.no' => false]);
    $options = $field->getSymfonyOptions();

    self::assertSame(ChoiceType::class, $field->getSymfonyType());
    self::assertSame(['choices.yes' => true, 'choices.no' => false], $options['choices']);
    self::assertTrue($options['expanded']);
    self::assertFalse($options['multiple']);
    self::assertFalse($options['placeholder']);
    self::assertSame(['class' => 'field_choices_yes', 'autocomplete' => 'off'], $options['choice_attr'](true, 'choices.yes'));
  }

  public function testCheckboxes(): void
  {
    self::assertTrue(ChoiceField::create('days', ['Monday' => 1], ['multiple' => true])->getSymfonyOptions()['multiple']);
  }

  public function testNoColorsByDefault(): void
  {
    self::assertSame([], ChoiceField::create('isPublished', ['yes' => true, 'no' => false])->getColorsByChoices());
  }

  public function testColorsOfAChoiceThenOfTheField(): void
  {
    $field = ChoiceField::create('status', [
      'draft' => ['value' => 'draft', 'colors' => ['backgroundHighlight' => 'grey', 'colorChecked' => 'white']],
      'published' => 'published',
    ], ['choices_colors' => ['colorChecked' => 'blue']]);

    self::assertSame([
      'draft' => ['backgroundHighlight' => 'grey', 'colorChecked' => 'white'],
      'published' => ['colorChecked' => 'blue'],
    ], $field->getColorsByChoices());
    self::assertSame(['draft' => 'draft', 'published' => 'published'], $field->getChoices());
  }

  public function testWidget(): void
  {
    $widget = ChoiceField::create('status', ['a' => ['value' => 'a', 'colors' => ['color' => 'red']]], ['direction' => ChoiceField::DIRECTION_VERTICAL])->getPresentation()['widget'];

    self::assertSame(['multiple' => false, 'direction' => 'vertical', 'colors' => ['a' => ['color' => 'red']]], $widget);
  }

  public function testUnknownColorRejected(): void
  {
    $this->expectException(UndefinedOptionsException::class);

    ChoiceField::create('status', ['a' => ['value' => 'a', 'colors' => ['background' => 'red']]]);
  }

  public function testChoiceAttrCanBeReplaced(): void
  {
    $choiceAttr = static fn (): array => [];

    self::assertSame($choiceAttr, ChoiceField::create('status', ['a' => 'a'], ['form_options' => ['choice_attr' => $choiceAttr]])->getSymfonyOptions()['choice_attr']);
  }

  public function testUnknownChoiceKeyRejected(): void
  {
    $this->expectException(\InvalidArgumentException::class);

    ChoiceField::create('status', ['a' => ['value' => 'a', 'styles' => ['color: red']]]);
  }

  public function testUnknownDirectionRejected(): void
  {
    $this->expectException(InvalidOptionsException::class);

    ChoiceField::create('status', ['a' => 'a'], ['direction' => 'diagonal']);
  }
}
