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

namespace Austral\FormBundle\Tests\Antispam;

use Austral\FormBundle\Antispam\AntispamSigner;
use Austral\FormBundle\Antispam\ProofOfWorkProvider;
use Austral\FormBundle\Tests\Fixtures\AntispamServices;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\NullAdapter;

/**
 * The proof of work: a solution is accepted once, for its form, its difficulty and its time.
 */
final class ProofOfWorkProviderTest extends TestCase
{
  /**
   * @return void
   */
  public function testTheRightSolutionIsAcceptedOnce(): void
  {
    $services = new AntispamServices();
    $options = $services->options();
    $first = $services->solution('contact');
    $second = $services->solution('contact');

    self::assertTrue($services->proofOfWork->verify('contact', $options, $first, null));
    self::assertFalse($services->proofOfWork->verify('contact', $options, $first, null), 'Replayed.');
    self::assertTrue($services->proofOfWork->verify('contact', $options, $second, null), 'Another challenge.');

    $services->clock->wait(599);
    self::assertFalse($services->proofOfWork->verify('contact', $options, $first, null), 'Still remembered just before its expiration.');
  }

  /**
   * Without memory of the used challenges, a solution could be sent again and again: all are refused, and the reason is
   * in the log.
   *
   * @return void
   */
  public function testACacheThatKeepsNothingRefusesTheSolutions(): void
  {
    $services = new AntispamServices(cache: new NullAdapter());

    self::assertFalse($services->proofOfWork->verify('contact', $services->options(), $services->solution('contact'), null));
    self::assertCount(1, $services->logs);
    self::assertSame('error', $services->logs[0][0]);
    self::assertStringContainsString('cache_pool', $services->logs[0][1]);
  }

  /**
   * A wrong number does not use the challenge.
   *
   * @return void
   */
  public function testAWrongNumberIsRefused(): void
  {
    $services = new AntispamServices();
    $solution = $services->solution('contact');
    [$challenge, $number] = $this->split($solution);

    self::assertFalse($services->proofOfWork->verify('contact', $services->options(), $challenge.'.'.((int) $number + 1), null));
    self::assertTrue($services->proofOfWork->verify('contact', $services->options(), $solution, null));
  }

  /**
   * @return iterable<string, array{\Closure(string, string): string}>
   */
  public static function otherWritings(): iterable
  {
    yield 'leading zero' => [static fn (string $challenge, string $number): string => "{$challenge}.0{$number}"];
    yield 'plus sign' => [static fn (string $challenge, string $number): string => "{$challenge}.+{$number}"];
    yield 'minus sign' => [static fn (string $challenge, string $number): string => "{$challenge}.-{$number}"];
    yield 'space before' => [static fn (string $challenge, string $number): string => "{$challenge}. {$number}"];
    yield 'space after' => [static fn (string $challenge, string $number): string => "{$challenge}.{$number} "];
    yield 'line feed' => [static fn (string $challenge, string $number): string => "{$challenge}.{$number}\n"];
    yield 'decimal' => [static fn (string $challenge, string $number): string => "{$challenge}.{$number}.0"];
    yield 'exponent' => [static fn (string $challenge, string $number): string => "{$challenge}.{$number}e0"];
    yield 'hexadecimal' => [static fn (string $challenge, string $number): string => "{$challenge}.0x".dechex((int) $number)];
    yield 'overflow' => [static fn (string $challenge, string $number): string => "{$challenge}.".str_repeat('9', 40)];
    yield 'without number' => [static fn (string $challenge, string $number): string => "{$challenge}."];
    yield 'number only' => [static fn (string $challenge, string $number): string => $number];
    yield 'not UTF-8' => [static fn (string $challenge, string $number): string => "\xff{$challenge}.{$number}"];
  }

  /**
   * A solution has a single writing: another one would be a second use of the same challenge.
   *
   * @param \Closure(string, string): string $write
   *
   * @return void
   */
  #[DataProvider('otherWritings')]
  public function testAnotherWritingIsRefused(\Closure $write): void
  {
    $services = new AntispamServices();
    $solution = $services->solution('contact');

    self::assertFalse($services->proofOfWork->verify('contact', $services->options(), $write(...$this->split($solution)), null));
    self::assertTrue($services->proofOfWork->verify('contact', $services->options(), $solution, null), 'The challenge is not used.');
  }

  /**
   * @return void
   */
  public function testAnExpiredSolutionIsRefused(): void
  {
    $services = new AntispamServices();
    $first = $services->solution('contact', ttl: 60);
    $second = $services->solution('contact', ttl: 60);

    $services->clock->wait(59);
    self::assertTrue($services->proofOfWork->verify('contact', $services->options(), $first, null));
    $services->clock->wait(1);
    self::assertFalse($services->proofOfWork->verify('contact', $services->options(), $second, null));
  }

  /**
   * A challenge cannot be solved for an easier form, then sent to another one.
   *
   * @return void
   */
  public function testAnotherFormOrALowerRangeIsRefused(): void
  {
    $services = new AntispamServices();

    self::assertFalse($services->proofOfWork->verify('contact', $services->options(), $services->solution('newsletter'), null));
    self::assertFalse($services->proofOfWork->verify('contact', $services->options(), $services->solution('contact', 5), null), 'Lower than the range of the form.');
    self::assertTrue($services->proofOfWork->verify('contact', $services->options(), $services->solution('contact', 40), null), 'A higher range.');
  }

  /**
   * The number is checked against the range of the challenge.
   *
   * @return void
   */
  public function testANumberOutOfTheRangeIsRefused(): void
  {
    $services = new AntispamServices();
    $challenge = $services->signer->sign(AntispamSigner::CONTEXT_CHALLENGE, ['form' => 'contact', 'max' => 20, 'salt' => 'salt', 'hash' => hash('sha256', 'salt.21')], 60);

    self::assertFalse($services->proofOfWork->verify('contact', $services->options(), "{$challenge}.21", null));
  }

  /**
   * The browser gets what it needs to search, never the number.
   *
   * @return void
   */
  public function testTheChallengeDoesNotGiveTheNumber(): void
  {
    $services = new AntispamServices();
    $challenge = $services->proofOfWork->createChallenge('contact', 20, 600);

    self::assertSame(['challenge', 'salt', 'hash', 'expires_in'], array_keys($challenge));
    self::assertSame(600, $challenge['expires_in']);
    $payload = $services->signer->read(AntispamSigner::CONTEXT_CHALLENGE, $challenge['challenge']);
    self::assertNotNull($payload);
    self::assertEqualsCanonicalizing(['iat', 'exp', 'form', 'max', 'salt', 'hash'], array_keys($payload));
    self::assertNotSame($challenge['salt'], $services->proofOfWork->createChallenge('contact', 20, 600)['salt']);
  }

  /**
   * @return void
   */
  public function testTheRouteOfTheChallenge(): void
  {
    $services = new AntispamServices();
    self::assertSame(['challenge_url' => '/_austral/form/antispam/challenge'], $services->proofOfWork->getViewVars($services->options()));

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('router');
    new ProofOfWorkProvider($services->signer, $services->cache)->getViewVars($services->options());
  }

  /**
   * The challenge and the number of a solution.
   *
   * @param string $solution
   *
   * @return array{string, string}
   */
  private function split(string $solution): array
  {
    $position = (int) strrpos($solution, '.');

    return [substr($solution, 0, $position), substr($solution, $position + 1)];
  }
}
