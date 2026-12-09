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
}
