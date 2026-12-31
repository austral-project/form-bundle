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

namespace Austral\FormBundle\Tests\Fixtures;

use Psr\Clock\ClockInterface;

/**
 * Clock of the tests: the time only changes with wait(), without symfony/clock, which the bundle does not require.
 */
final class MutableClock implements ClockInterface
{
  private \DateTimeImmutable $now;

  /**
   * constructor
   *
   * @param string $now
   */
  public function __construct(string $now = '2026-12-31 12:00:00 UTC')
  {
    $this->now = new \DateTimeImmutable($now);
  }

  /**
   * {@inheritDoc}
   */
  public function now(): \DateTimeImmutable
  {
    return $this->now;
  }

  /**
   * wait
   *
   * @param int $seconds
   *
   * @return void
   */
  public function wait(int $seconds): void
  {
    $this->now = $this->now->modify("+{$seconds} seconds");
  }
}
