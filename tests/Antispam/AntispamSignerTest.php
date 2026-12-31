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
use Austral\FormBundle\Tests\Fixtures\MutableClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What the browser keeps for the server: only a value signed by the server, for this use and still valid, is read.
 */
final class AntispamSignerTest extends TestCase
{
  /**
   * @return void
   */
  public function testASignedValueIsReadUntilItsExpiration(): void
  {
    $clock = new MutableClock();
    $signer = new AntispamSigner('secret', $clock);
    $now = $clock->now()->getTimestamp();
    $signed = $signer->sign(AntispamSigner::CONTEXT_TOKEN, ['form' => 'contact/é', 'max' => 10], 60);

    $expected = ['iat' => $now, 'exp' => $now + 60, 'form' => 'contact/é', 'max' => 10];
    self::assertSame($expected, $signer->read(AntispamSigner::CONTEXT_TOKEN, $signed));
    self::assertMatchesRegularExpression('/\A[A-Za-z0-9_-]+\.[0-9a-f]{64}\z/', $signed, 'Can be written in an URL as it is.');

    $clock->wait(59);
    self::assertSame($expected, $signer->read(AntispamSigner::CONTEXT_TOKEN, $signed));
    $clock->wait(1);
    self::assertNull($signer->read(AntispamSigner::CONTEXT_TOKEN, $signed));
  }

  /**
   * A token is not a challenge, and the value of another application is not accepted.
   *
   * @return void
   */
  public function testAnotherContextOrAnotherSecret(): void
  {
    $signed = new AntispamSigner('secret')->sign(AntispamSigner::CONTEXT_TOKEN, [], 60);

    self::assertNotNull(new AntispamSigner('secret')->read(AntispamSigner::CONTEXT_TOKEN, $signed), 'Without clock: the time of the server.');
    self::assertNull(new AntispamSigner('secret')->read(AntispamSigner::CONTEXT_CHALLENGE, $signed));
    self::assertNull(new AntispamSigner('other')->read(AntispamSigner::CONTEXT_TOKEN, $signed));
  }

  /**
   * @return void
   */
  public function testAForgedValueIsRefused(): void
  {
    $signer = new AntispamSigner('secret', new MutableClock());
    $signed = $signer->sign(AntispamSigner::CONTEXT_TOKEN, ['max' => 500000], 60);
    [$data, $signature] = explode('.', $signed);
    $payload = json_decode((string) base64_decode(strtr($data, '-_', '+/'), true), true);
    self::assertIsArray($payload);
    $lowered = rtrim(strtr(base64_encode((string) json_encode(['max' => 1] + $payload)), '+/', '-_'), '=');

    foreach ([
      'payload changed' => "{$lowered}.{$signature}",
      'payload padded' => "{$data}=.{$signature}",
      'signature changed' => $data.'.'.strrev($signature),
      'signature in upper case' => $data.'.'.strtoupper($signature),
      'signature cut' => substr($signed, 0, -1),
      'without signature' => $data,
      'empty signature' => "{$data}.",
      'a part more' => "{$signed}.0",
      'a space more' => "{$signed} ",
    ] as $case => $forged)
    {
      self::assertNull($signer->read(AntispamSigner::CONTEXT_TOKEN, $forged), $case);
    }
    self::assertNotNull($signer->read(AntispamSigner::CONTEXT_TOKEN, $signed));
  }

  /**
   * @return iterable<string, array{mixed}>
   */
  public static function unreadableValues(): iterable
  {
    yield 'null' => [null];
    yield 'an array' => [['token']];
    yield 'a number' => [12];
    yield 'a boolean' => [true];
    yield 'empty' => [''];
    yield 'a dot' => ['.'];
    yield 'not UTF-8' => ["\xff\xfe.\xff"];
    yield 'a null byte' => ["\0.\0"];
    yield 'enormous' => [str_repeat('a', 5000000).'.b'];
  }

  /**
   * Any value can be submitted: it is refused without error.
   *
   * @param mixed $value
   *
   * @return void
   */
  #[DataProvider('unreadableValues')]
  public function testAnySubmittedValueIsRefusedWithoutError(mixed $value): void
  {
    self::assertNull(new AntispamSigner('secret')->read(AntispamSigner::CONTEXT_TOKEN, $value));
  }

  /**
   * The length is limited, even with a good signature.
   *
   * @return void
   */
  public function testATooLongValueIsRefused(): void
  {
    $signer = new AntispamSigner('secret');

    self::assertNull($signer->read(AntispamSigner::CONTEXT_TOKEN, $signer->sign(AntispamSigner::CONTEXT_TOKEN, ['form' => str_repeat('a', 2048)], 60)));
  }

  /**
   * An application without secret would sign with a known key.
   *
   * @return void
   */
  public function testASecretIsRequired(): void
  {
    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('framework.secret');

    new AntispamSigner('')->sign(AntispamSigner::CONTEXT_TOKEN, [], 60);
  }
}
