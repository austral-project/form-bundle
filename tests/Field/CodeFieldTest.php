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

use Austral\FormBundle\Constraint\DoctrineConstraintGuesser;
use Austral\FormBundle\Field\CodeField;
use Austral\FormBundle\Form\Extension\PresentationTypeExtension;
use Austral\FormBundle\Form\Type\AustralFormType;
use Austral\FormBundle\Mapper\FormMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Forms;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;

final class CodeFieldTest extends TestCase
{
  public function testTheEditorByDefault(): void
  {
    $field = CodeField::create('code');
    $options = $field->getSymfonyOptions();

    self::assertSame(TextareaType::class, $field->getSymfonyType());
    self::assertNull($field->getLanguage());
    self::assertNull($field->getLanguageField());
    self::assertSame('', $options['attr']['data-code-editor'], 'A text without colors.');
    self::assertArrayNotHasKey('data-code-editor-language-field', $options['attr']);
    self::assertSame('false', $options['attr']['spellcheck']);
    self::assertFalse($options['trim'], 'The first indentation is part of the code.');
    self::assertSame('codeField', $field->getPresentation()['field_class'], 'Read by the theme of design-bundle.');
  }

  public function testTheLanguage(): void
  {
    $field = CodeField::create('code', ['language' => 'php', 'language_field' => 'language', 'attr' => ['rows' => 10]]);
    $attr = $field->getSymfonyOptions()['attr'];

    self::assertSame('php', $field->getLanguage());
    self::assertSame('language', $field->getLanguageField());
    self::assertSame('php', $attr['data-code-editor']);
    self::assertSame('language', $attr['data-code-editor-language-field']);
    self::assertSame(10, $attr['rows']);
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function invalidLanguageFields(): iterable
  {
    yield 'empty' => [''];
    yield 'spaces' => [' '];
    yield 'the field itself' => ['code'];
  }

  #[DataProvider('invalidLanguageFields')]
  public function testTheLanguageFieldIsAnotherField(string $name): void
  {
    $this->expectException(InvalidOptionsException::class);

    CodeField::create('code', ['language_field' => $name]);
  }

  public function testTheCodeIsKeptAsItIsTyped(): void
  {
    $data = new \stdClass();
    $data->code = null;
    $mapper = new FormMapper('snippet', data: $data);
    $mapper->add(CodeField::create('code', ['auto_constraints' => false]));
    $form = Forms::createFormFactoryBuilder()
      ->addTypeExtension(new PresentationTypeExtension())
      ->addType(new AustralFormType(new DoctrineConstraintGuesser()))
      ->getFormFactory()
      ->create(AustralFormType::class, $data, ['mapper' => $mapper]);
    $form->submit(['code' => "  if (true)\r\n  {\r\n\t<b>\r  }\n"]);

    self::assertTrue($form->isSynchronized());
    self::assertSame("  if (true)\n  {\n\t<b>\n  }\n", $data->code);
  }
}
