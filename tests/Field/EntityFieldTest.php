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

use Austral\FormBundle\Field\EntityField;
use Austral\FormBundle\Tests\Fixtures\Article;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;

final class EntityFieldTest extends TestCase
{
  public function testEntityType(): void
  {
    $field = EntityField::create('article', Article::class, ['class' => 'large']);
    $options = $field->getSymfonyOptions();

    self::assertSame(EntityType::class, $field->getSymfonyType());
    self::assertSame(Article::class, $field->getEntityClass());
    self::assertSame(Article::class, $options['class']);
    self::assertSame('large', $field->getPresentation()['class']);
    self::assertArrayNotHasKey('choices', $options);
    self::assertArrayNotHasKey('query_builder', $options);
    self::assertArrayNotHasKey('choice_label', $options);
    self::assertTrue($options['attr']['data-select']);
  }

  public function testQueryBuilderAndChoiceLabel(): void
  {
    $queryBuilder = static fn (): null => null;
    $options = EntityField::create('article', Article::class, ['query_builder' => $queryBuilder, 'choice_label' => 'title', 'multiple' => true])->getSymfonyOptions();

    self::assertSame($queryBuilder, $options['query_builder']);
    self::assertSame('title', $options['choice_label']);
    self::assertTrue($options['multiple']);
  }

  public function testCreateAndEditDefaults(): void
  {
    $field = EntityField::create('article', Article::class);
    $options = $field->getSymfonyOptions();

    self::assertTrue($field->isCreateEnabled());
    self::assertTrue($field->isEditEnabled());
    self::assertNull($field->getAdminModule());
    self::assertNull($field->getCreateUrl());
    self::assertNull($field->getEditUrl());
    self::assertArrayNotHasKey('data-entity-create', $options['attr']);
    self::assertArrayNotHasKey('data-entity-edit', $options['attr']);
    self::assertSame([
      'multiple' => false,
      'tags' => false,
      'theme' => $field->getOption('theme')['name'],
      'create_url' => null,
      'edit_url' => null,
    ], $field->getPresentation()['widget']);
  }

  public function testUrlsFilledByTheAdmin(): void
  {
    $field = EntityField::create('article', Article::class, ['multiple' => true]);
    $field->setOptions(['create_url' => '/admin/article/create?view=modal', 'edit_url' => '/admin/article/__id__/edit?view=modal']);
    $options = $field->getSymfonyOptions();
    $widget = $field->getPresentation()['widget'];

    self::assertSame('/admin/article/create?view=modal', $field->getCreateUrl());
    self::assertSame('/admin/article/__id__/edit?view=modal', $field->getEditUrl());
    self::assertSame('/admin/article/create?view=modal', $options['attr']['data-entity-create']);
    self::assertSame('/admin/article/__id__/edit?view=modal', $options['attr']['data-entity-edit']);
    self::assertTrue($options['attr']['data-select']);
    self::assertSame('/admin/article/create?view=modal', $widget['create_url']);
    self::assertSame('/admin/article/__id__/edit?view=modal', $widget['edit_url']);
    self::assertTrue($widget['multiple']);
    self::assertArrayHasKey('tags', $widget);
    self::assertArrayHasKey('theme', $widget);
  }

  public function testCreateDisabled(): void
  {
    $field = EntityField::create('article', Article::class, ['allow' => ['create' => false]]);
    $field->setOptions(['create_url' => '/admin/article/create?view=modal', 'edit_url' => '/admin/article/__id__/edit?view=modal']);
    $options = $field->getSymfonyOptions();
    $widget = $field->getPresentation()['widget'];

    self::assertFalse($field->isCreateEnabled());
    self::assertNull($field->getCreateUrl());
    self::assertArrayNotHasKey('data-entity-create', $options['attr']);
    self::assertNull($widget['create_url']);
    self::assertSame('/admin/article/__id__/edit?view=modal', $options['attr']['data-entity-edit']);
    self::assertSame('/admin/article/__id__/edit?view=modal', $widget['edit_url']);
  }

  public function testEditDisabled(): void
  {
    $field = EntityField::create('article', Article::class, ['allow' => ['edit' => false]]);
    $field->setOptions(['create_url' => '/admin/article/create?view=modal', 'edit_url' => '/admin/article/__id__/edit?view=modal']);
    $options = $field->getSymfonyOptions();
    $widget = $field->getPresentation()['widget'];

    self::assertFalse($field->isEditEnabled());
    self::assertNull($field->getEditUrl());
    self::assertArrayNotHasKey('data-entity-edit', $options['attr']);
    self::assertNull($widget['edit_url']);
    self::assertSame('/admin/article/create?view=modal', $options['attr']['data-entity-create']);
    self::assertSame('/admin/article/create?view=modal', $widget['create_url']);
  }

  public function testNoModalWhenExpanded(): void
  {
    $field = EntityField::create('article', Article::class, ['form_options' => ['expanded' => true]]);
    $field->setOptions(['create_url' => '/admin/article/create?view=modal', 'edit_url' => '/admin/article/__id__/edit?view=modal']);
    $options = $field->getSymfonyOptions();
    $widget = $field->getPresentation()['widget'];

    self::assertTrue($field->isCreateEnabled());
    self::assertTrue($field->isEditEnabled());
    self::assertNull($field->getCreateUrl());
    self::assertNull($field->getEditUrl());
    self::assertArrayNotHasKey('data-select', $options['attr'] ?? []);
    self::assertArrayNotHasKey('data-entity-create', $options['attr'] ?? []);
    self::assertArrayNotHasKey('data-entity-edit', $options['attr'] ?? []);
    self::assertNull($widget['create_url']);
    self::assertNull($widget['edit_url']);
  }

  public function testAdminModule(): void
  {
    $field = EntityField::create('article', Article::class, ['admin_module' => 'blog-article']);

    self::assertSame('blog-article', $field->getAdminModule());
    self::assertArrayNotHasKey('admin_module', $field->getSymfonyOptions());
  }

  /**
   * @return iterable<string, array{array<string, mixed>}>
   */
  public static function invalidModalOptions(): iterable
  {
    yield 'allow.create' => [['allow' => ['create' => 'yes']]];
    yield 'allow.edit' => [['allow' => ['edit' => 1]]];
    yield 'admin_module' => [['admin_module' => 12]];
    yield 'create_url' => [['create_url' => ['/admin']]];
    yield 'edit_url' => [['edit_url' => false]];
  }

  /**
   * @param array<string, mixed> $options
   */
  #[DataProvider('invalidModalOptions')]
  public function testInvalidModalOptionRejected(array $options): void
  {
    $this->expectException(InvalidOptionsException::class);

    EntityField::create('article', Article::class, $options);
  }
}
