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

use Austral\FormBundle\Field\WysiwygField;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;

final class WysiwygFieldTest extends TestCase
{
  public function testEditorConfiguration(): void
  {
    $field = WysiwygField::create('content', ['wysiwyg_options' => ['minHeight' => 400, 'toolbar' => [['style', ['bold']]]]]);
    $attr = $field->getSymfonyOptions()['attr'];
    $config = json_decode($attr['data-wysiwyg-options'], true, 512, \JSON_THROW_ON_ERROR);

    self::assertSame(TextareaType::class, $field->getSymfonyType());
    self::assertTrue($attr['data-wysiwyg']);
    self::assertIsArray($config);
    self::assertSame(400, $config['minHeight']);
    self::assertSame([['style', ['bold']]], $config['toolbar']);
    self::assertTrue($config['autoLink']);
    self::assertSame('austral-picto-bold', $config['icons']['bold']);
  }

  public function testNoTagStylesByDefault(): void
  {
    $json = WysiwygField::create('content')->getSymfonyOptions()['attr']['data-wysiwyg-options'];
    $config = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);

    self::assertStringNotContainsString('"tagStyles"', $json);
    self::assertArrayNotHasKey('tagStyles', $config);
    self::assertSame(250, $config['minHeight']);
    self::assertTrue($config['autoLink']);
    self::assertSame('austral-picto-bold', $config['icons']['bold']);
    self::assertSame(['actions', ['undo', 'redo']], $config['toolbar'][0]);
    self::assertSame(['link' => ['austral-links', 'unlink']], $config['popover']);
  }

  public function testEmptyTagStylesAreLeftOut(): void
  {
    $json = WysiwygField::create('content', ['wysiwyg_options' => ['tagStyles' => []]])->getSymfonyOptions()['attr']['data-wysiwyg-options'];

    self::assertStringNotContainsString('"tagStyles"', $json);
    self::assertArrayNotHasKey('tagStyles', json_decode($json, true, 512, \JSON_THROW_ON_ERROR));
  }

  public function testTagStylesAreGivenAsAnObject(): void
  {
    $json = WysiwygField::create('content', ['wysiwyg_options' => ['tagStyles' => ['p|div' => 'text-align|margin']]])->getSymfonyOptions()['attr']['data-wysiwyg-options'];
    $config = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);

    self::assertStringContainsString('"tagStyles":{"p|div":"text-align|margin"}', $json);
    self::assertSame(['p|div' => 'text-align|margin'], $config['tagStyles']);
    self::assertInstanceOf(\stdClass::class, json_decode($json, false, 512, \JSON_THROW_ON_ERROR)->tagStyles);
    self::assertSame(250, $config['minHeight']);
    self::assertTrue($config['autoLink']);
  }

  public function testTagStylesMustBeAnArray(): void
  {
    $this->expectException(InvalidOptionsException::class);

    WysiwygField::create('content', ['wysiwyg_options' => ['tagStyles' => 'color']]);
  }

  public function testTheLinkSelectorIsGivenOnlyWhenAsked(): void
  {
    $default = json_decode(WysiwygField::create('content')->getSymfonyOptions()['attr']['data-wysiwyg-options'], true, 512, \JSON_THROW_ON_ERROR);
    $asked = json_decode(WysiwygField::create('content', ['wysiwyg_options' => ['linkSelector' => true]])->getSymfonyOptions()['attr']['data-wysiwyg-options'], true, 512, \JSON_THROW_ON_ERROR);

    self::assertIsArray($default);
    self::assertArrayNotHasKey('linkSelector', $default, 'No button without the option.');
    self::assertIsArray($asked);
    self::assertTrue($asked['linkSelector']);
  }

  public function testTheLinkSelectorMustBeABoolean(): void
  {
    $this->expectException(InvalidOptionsException::class);

    WysiwygField::create('content', ['wysiwyg_options' => ['linkSelector' => 'yes']]);
  }

  public function testTheButtonLinkIsGivenOnlyWhenAsked(): void
  {
    $read = static fn (array $options): mixed => json_decode(WysiwygField::create('content', $options)->getSymfonyOptions()['attr']['data-wysiwyg-options'], true, 512, \JSON_THROW_ON_ERROR);

    self::assertIsArray($default = $read([]));
    self::assertArrayNotHasKey('buttonLink', $default, 'No button without the option.');
    self::assertIsArray($asked = $read(['wysiwyg_options' => ['buttonLink' => '%url%']]));
    self::assertSame('%url%', $asked['buttonLink']);
  }

  public function testNoVariablesByDefault(): void
  {
    $field = WysiwygField::create('content');
    $config = json_decode($field->getSymfonyOptions()['attr']['data-wysiwyg-options'], true, 512, \JSON_THROW_ON_ERROR);

    self::assertTrue($field->acceptsVariables());
    self::assertIsArray($config);
    self::assertArrayNotHasKey('variables', $config);
  }

  public function testVariablesAreGivenWithTheirLabelAndGroup(): void
  {
    $field = WysiwygField::create('content', ['wysiwyg_options' => ['variables' => [
      ['key' => 'site.name', 'label' => 'Name of the site', 'group' => 'Site'],
      ['key' => 'contact.email'],
    ]]]);
    $config = json_decode($field->getSymfonyOptions()['attr']['data-wysiwyg-options'], true, 512, \JSON_THROW_ON_ERROR);

    self::assertFalse($field->acceptsVariables());
    self::assertIsArray($config);
    self::assertSame([
      ['key' => 'site.name', 'label' => 'Name of the site', 'group' => 'Site'],
      ['key' => 'contact.email', 'label' => 'contact.email', 'group' => null],
    ], $config['variables']);
  }

  public function testFalseGivesNoVariablesAndRefusesTheVariablesOfTheBundles(): void
  {
    $field = WysiwygField::create('content', ['wysiwyg_options' => ['variables' => false]]);
    $config = json_decode($field->getSymfonyOptions()['attr']['data-wysiwyg-options'], true, 512, \JSON_THROW_ON_ERROR);

    self::assertFalse($field->acceptsVariables());
    self::assertIsArray($config);
    self::assertArrayNotHasKey('variables', $config);
  }

  public function testAnEmptyListGivesNoVariables(): void
  {
    $config = json_decode(WysiwygField::create('content', ['wysiwyg_options' => ['variables' => []]])->getSymfonyOptions()['attr']['data-wysiwyg-options'], true, 512, \JSON_THROW_ON_ERROR);

    self::assertIsArray($config);
    self::assertArrayNotHasKey('variables', $config);
  }

  public function testSetVariablesKeepsTheOtherOptionsOfTheEditor(): void
  {
    $field = WysiwygField::create('content', ['wysiwyg_options' => ['minHeight' => 400, 'toolbar' => [['style', ['bold']]]]]);
    $field->setVariables([['key' => 'site.name', 'label' => 'Site']]);
    $config = json_decode($field->getSymfonyOptions()['attr']['data-wysiwyg-options'], true, 512, \JSON_THROW_ON_ERROR);

    self::assertIsArray($config);
    self::assertSame(400, $config['minHeight']);
    self::assertSame([['style', ['bold']]], $config['toolbar']);
    self::assertSame([['key' => 'site.name', 'label' => 'Site', 'group' => null]], $config['variables']);
    self::assertFalse($field->acceptsVariables());
  }

  public function testTheValuesOfTheVariablesAreNeverGiven(): void
  {
    $json = WysiwygField::create('content', ['wysiwyg_options' => ['variables' => [
      ['key' => 'contact.email', 'label' => 'Email', 'value' => 'secret@example.com'],
    ]]])->getSymfonyOptions()['attr']['data-wysiwyg-options'];

    self::assertStringNotContainsString('secret@example.com', $json);
  }

  /**
   * @return iterable<string, array{mixed}>
   */
  public static function invalidVariables(): iterable
  {
    yield 'true' => [true];
    yield 'string' => ['site.name'];
    yield 'entry without key' => [[['label' => 'Site']]];
    yield 'entry not an array' => [['site.name']];
    yield 'key with a space' => [[['key' => 'site name']]];
    yield 'key with a percent' => [[['key' => '%site.name%']]];
    yield 'empty key' => [[['key' => '']]];
  }

  #[DataProvider('invalidVariables')]
  public function testInvalidVariablesAreRefused(mixed $variables): void
  {
    $this->expectException(InvalidOptionsException::class);

    WysiwygField::create('content', ['wysiwyg_options' => ['variables' => $variables]]);
  }
}
