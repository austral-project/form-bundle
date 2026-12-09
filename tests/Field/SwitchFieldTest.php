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

use Austral\FormBundle\Field\SwitchField;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Exception\UndefinedOptionsException;
use Symfony\Component\Validator\Constraints\NotNull;

final class SwitchFieldTest extends TestCase
{
  public function testDefaults(): void
  {
    $field = SwitchField::create('isPublished');

    self::assertSame(CheckboxType::class, $field->getSymfonyType());
    self::assertSame(['autocomplete' => 'off'], $field->getSymfonyOptions()['attr']);
    self::assertSame([
      'appearance' => SwitchField::APPEARANCE_SWITCH,
      'style' => '',
    ], $field->getPresentation()['widget']);
  }

  public function testACheckboxIsNeverRequiredForTheBrowser(): void
  {
    // required on a checkbox: the browser refuses the form while it is not checked
    self::assertFalse(SwitchField::create('isPublished', ['required' => true])->getSymfonyOptions()['required']);
    $field = SwitchField::create('isPublished')->addConstraint(new NotNull());
    self::assertTrue($field->isRequired(), 'NotNull of a boolean column (auto constraints).');
    self::assertFalse($field->getSymfonyOptions()['required']);
    self::assertCount(1, array_filter($field->getSymfonyOptions()['constraints'], static fn (object $constraint): bool => $constraint instanceof NotNull), 'The constraint stays.');
    self::assertTrue(SwitchField::create('isPublished', ['form_options' => ['required' => true]])->getSymfonyOptions()['required'], 'form_options can set it.');
  }

  public function testAutocompleteCanBeChanged(): void
  {
    self::assertSame('on', SwitchField::create('isPublished', ['attr' => ['autocomplete' => 'on']])->getSymfonyOptions()['attr']['autocomplete']);
  }

  public function testWidget(): void
  {
    $widget = SwitchField::create('isPublished', [
      'appearance' => SwitchField::APPEARANCE_CHECKBOX,
      'button_colors' => ['enabled' => 'red', 'disabled' => null],
      'background_colors' => ['disabled' => 'blue'],
    ])->getPresentation()['widget'];

    self::assertSame(SwitchField::APPEARANCE_CHECKBOX, $widget['appearance']);
    self::assertSame('--form-toggle-indicator-color-checked: red; --form-toggle-background-color: blue;', $widget['style']);
  }

  public function testNestedOptionsMergedBySetOptions(): void
  {
    $field = SwitchField::create('isPublished', ['button_colors' => ['enabled' => 'red']])->setOptions(['appearance' => SwitchField::APPEARANCE_CHECKBOX]);

    self::assertSame(['enabled' => 'red', 'disabled' => null], $field->getOption('button_colors'));
    self::assertSame(SwitchField::APPEARANCE_CHECKBOX, $field->getOption('appearance'));
  }

  public function testRemovedOptionRejected(): void
  {
    $this->expectException(UndefinedOptionsException::class);

    SwitchField::create('isPublished', ['title' => 'fields.isPublished.title']);
  }

  public function testUnknownNestedOptionRejected(): void
  {
    $this->expectException(UndefinedOptionsException::class);

    SwitchField::create('isPublished', ['button_colors' => ['active' => 'red']]);
  }

  public function testUnknownAppearanceRejected(): void
  {
    $this->expectException(InvalidOptionsException::class);

    SwitchField::create('isPublished', ['appearance' => 'toggle']);
  }
}
