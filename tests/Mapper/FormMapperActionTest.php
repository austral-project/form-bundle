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

namespace Austral\FormBundle\Tests\Mapper;

use Austral\Contracts\Action\Action;
use Austral\FormBundle\Mapper\FormMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Austral Form Mapper Action Test.
 *
 * The actions of the form (links and buttons of the page of the form) kept by the FormMapper.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(FormMapper::class)]
final class FormMapperActionTest extends TestCase
{
  /**
   * testNoActionByDefault
   *
   * @return void
   */
  public function testNoActionByDefault(): void
  {
    $mapper = new FormMapper();

    self::assertSame([], $mapper->getActions());
    self::assertFalse($mapper->hasAction('delete'));
  }

  /**
   * testAddAndHasAnAction
   *
   * @return void
   */
  public function testAddAndHasAnAction(): void
  {
    $mapper = new FormMapper();
    $preview = new Action('preview', ['url' => '/preview/1']);

    self::assertSame($mapper, $mapper->addAction($preview), 'Fluent.');
    self::assertTrue($mapper->hasAction('preview'));
    self::assertFalse($mapper->hasAction('delete'));
    self::assertSame([$preview], $mapper->getActions());
  }

  /**
   * testTheActionsAreSortedByPositionThenByOrderOfAddition
   *
   * @return void
   */
  public function testTheActionsAreSortedByPositionThenByOrderOfAddition(): void
  {
    $mapper = new FormMapper()
      ->addAction(new Action('delete'), 30)
      ->addAction(new Action('preview'))
      ->addAction(new Action('create'), 10)
      ->addAction(new Action('send-email'))
      ->addAction(new Action('first'), -10)
      ->addAction(new Action('duplicate'), 10);

    self::assertSame(
      ['first', 'preview', 'send-email', 'create', 'duplicate', 'delete'],
      array_map(static fn (Action $action): string => $action->getName(), $mapper->getActions()),
    );
  }

  /**
   * testAnActionOfTheSameNameIsReplaced
   *
   * @return void
   */
  public function testAnActionOfTheSameNameIsReplaced(): void
  {
    $replacement = new Action('preview', ['url' => '/other-preview']);
    $mapper = new FormMapper()
      ->addAction(new Action('preview', ['url' => '/preview']))
      ->addAction(new Action('delete'), 10)
      ->addAction($replacement, 20);

    $actions = $mapper->getActions();
    self::assertCount(2, $actions, 'Replaced, not added.');
    self::assertSame(['delete', 'preview'], array_map(static fn (Action $action): string => $action->getName(), $actions), 'At its new position.');
    self::assertSame($replacement, $actions[1]);
  }

  /**
   * testRemoveAnAction
   *
   * @return void
   */
  public function testRemoveAnAction(): void
  {
    $mapper = new FormMapper()
      ->addAction(new Action('preview'))
      ->addAction(new Action('delete'));

    self::assertSame($mapper, $mapper->removeAction('delete'), 'Fluent.');
    self::assertFalse($mapper->hasAction('delete'));
    self::assertSame(['preview'], array_map(static fn (Action $action): string => $action->getName(), $mapper->getActions()));
    $mapper->removeAction('unknown');
    self::assertCount(1, $mapper->getActions(), 'Removing an unknown action does nothing.');
  }
}
