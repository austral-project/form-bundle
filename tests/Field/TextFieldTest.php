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

use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Tests\Fixtures\OwnCreateTextField;
use Austral\FormBundle\Tests\Fixtures\PathLikeField;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Validator\Constraints\Regex;

final class TextFieldTest extends TestCase
{
  public function testTextType(): void
  {
    $field = TextField::create('title', ['placeholder' => 'Title']);

    self::assertSame('title', $field->getName());
    self::assertSame(TextType::class, $field->getSymfonyType());
    self::assertSame(['placeholder' => 'Title'], $field->getSymfonyOptions()['attr']);
    self::assertSame('textField', $field->getPresentation()['field_class']);
    self::assertSame([], $field->getPresentation()['widget']);
  }

  public function testCanBeExtended(): void
  {
    $field = new class('path') extends TextField {};

    self::assertSame(TextType::class, $field->getSymfonyType());
  }

  /**
   * A field that extends this one without create(): its own class, with its options and its constraints.
   *
   * @return void
   */
  public function testCreateGivesTheClassItIsCalledOn(): void
  {
    $field = PathLikeField::create('path', ['prefix' => '/blog/', 'label' => 'Label']);

    self::assertInstanceOf(PathLikeField::class, $field);
    self::assertSame('path', $field->getName());
    self::assertSame('/blog/', $field->getOption('prefix'));
    self::assertSame('Label', $field->getLabel());
    self::assertInstanceOf(Regex::class, $field->getAutoConstraints()[0] ?? null);
    self::assertSame(TextField::class, TextField::create('path')::class);
  }

  /**
   * A field that declares create(): self stays valid: the return type of the parent is self, not static.
   *
   * @return void
   */
  public function testAChildCanDeclareItsOwnCreate(): void
  {
    $field = OwnCreateTextField::create('path', ['label' => 'Label']);

    self::assertInstanceOf(OwnCreateTextField::class, $field);
    self::assertSame('Label', $field->getLabel());
    self::assertTrue($field->isRequired());
  }
}
