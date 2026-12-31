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

use Austral\FormBundle\Antispam\AntispamOptions;
use Austral\FormBundle\Tests\Fixtures\AntispamServices;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\OptionsResolver\Exception\ExceptionInterface;
use Symfony\Component\OptionsResolver\Exception\UndefinedOptionsException;

/**
 * The values of the option "antispam" of a form.
 */
final class AntispamOptionsResolverTest extends TestCase
{
  /**
   * @return void
   */
  public function testFalseIsNoProtection(): void
  {
    self::assertNull(new AntispamServices()->optionsResolver->resolve(false));
  }

  /**
   * The default values of the bundle.
   *
   * @return void
   */
  public function testTrueIsTheDefaultLevel(): void
  {
    $services = new AntispamServices(['levels' => ['medium' => ['max_number' => 500000], 'high' => ['max_number' => 1500000]]]);
    $options = $services->options();

    self::assertEquals(new AntispamOptions('invisible', 'website_url', 3, 43200, ['limit' => 10, 'interval' => '10 minutes'], true, 500000, 600, null, [], []), $options);
    self::assertEquals($options, $services->options('medium'));
    self::assertEquals($options, $services->options([]));
    self::assertSame(1500000, $services->options('high')->maxNumber);
    self::assertTrue($services->options('high')->challenge);
    self::assertFalse($services->options('low')->challenge);
    self::assertSame(['_antispam_token', 'website_url'], $services->options('low')->getFieldNames());
    self::assertSame(['_antispam_token', '_antispam_solution', 'website_url'], $options->getFieldNames());
    self::assertEquals($services->options('low'), new AntispamServices(['default_level' => 'low'])->options(true));
  }

  /**
   * An array completes the level and the configuration.
   *
   * @return void
   */
  public function testTheArrayOfAForm(): void
  {
    $services = new AntispamServices(['rate_limit' => ['limit' => 4], 'content' => ['max_links' => 3, 'forbidden_words' => ['casino']]]);
    $options = $services->options([
      'level' => 'high',
      'display' => 'checkbox',
      'honeypot_name' => 'fax',
      'min_delay' => 0,
      'token_ttl' => 60,
      'challenge_ttl' => 30,
      'max_number' => 7,
      'rate_limit' => ['interval' => '1 hour'],
      'content' => ['max_links' => null, 'disposable_domains' => ['a' => 'trash.test']],
    ]);

    self::assertEquals(new AntispamOptions('checkbox', 'fax', 0, 60, ['limit' => 4, 'interval' => '1 hour'], true, 7, 30, null, ['casino'], ['trash.test']), $options);
  }

  /**
   * Each layer can be turned off, by the form or by its level.
   *
   * @return void
   */
  public function testTheLayersTurnedOff(): void
  {
    $off = ['honeypot' => false, 'delay' => false, 'rate_limit' => false, 'challenge' => false];

    foreach ([new AntispamServices()->options($off), new AntispamServices(['levels' => ['medium' => $off]])->options()] as $options)
    {
      self::assertNull($options->honeypotName);
      self::assertSame(0, $options->minDelay);
      self::assertNull($options->rateLimit);
      self::assertFalse($options->challenge);
      self::assertSame(['_antispam_token'], $options->getFieldNames());
    }
    self::assertSame(['limit' => 10, 'interval' => '10 minutes'], new AntispamServices(['levels' => ['medium' => $off]])->options(['rate_limit' => true])->rateLimit);
  }

  /**
   * @return iterable<string, array{string|array<string, mixed>}>
   */
  public static function invalidValues(): iterable
  {
    yield 'unknown level' => ['extreme'];
    yield 'empty level' => [''];
    yield 'level that is not a text' => [['level' => 2]];
    yield 'unknown display' => [['display' => 'popup']];
    yield 'honeypot that is not a boolean' => [['honeypot' => 'website']];
    yield 'empty honeypot name' => [['honeypot_name' => '']];
    yield 'honeypot name with brackets' => [['honeypot_name' => 'a[b]']];
    yield 'honeypot name with a line feed' => [['honeypot_name' => "website\n"]];
    yield 'honeypot name of the token' => [['honeypot_name' => '_antispam_token']];
    yield 'honeypot name of the solution' => [['honeypot_name' => '_antispam_solution']];
    yield 'negative delay' => [['min_delay' => -1]];
    yield 'delay in a text' => [['min_delay' => '3']];
    yield 'delay longer than the token' => [['min_delay' => 60, 'token_ttl' => 60]];
    yield 'token without duration' => [['token_ttl' => 0]];
    yield 'challenge without duration' => [['challenge_ttl' => 0]];
    yield 'max_number too small' => [['max_number' => 0]];
    yield 'max_number too large' => [['max_number' => 100000001]];
    yield 'limit 0' => [['rate_limit' => ['limit' => 0]]];
    yield 'interval without unit' => [['rate_limit' => ['interval' => '10']]];
    yield 'negative interval' => [['rate_limit' => ['interval' => '-5 minutes']]];
    yield 'negative number of links' => [['content' => ['max_links' => -1]]];
    yield 'a word that is not a text' => [['content' => ['forbidden_words' => [12]]]];
    yield 'an empty word' => [['content' => ['forbidden_words' => [' ']]]];
    yield 'a word that is not UTF-8' => [['content' => ['forbidden_words' => ["\xff"]]]];
    yield 'an empty domain' => [['content' => ['disposable_domains' => ['']]]];
  }

  /**
   * An error of the developer is refused, also when the protection is disabled (tests).
   *
   * @param string|array<string, mixed> $value
   *
   * @return void
   */
  #[DataProvider('invalidValues')]
  public function testAnInvalidValueIsRefused(string|array $value): void
  {
    foreach ([true, false] as $enabled)
    {
      try
      {
        new AntispamServices(['enabled' => $enabled])->optionsResolver->resolve($value);
        self::fail($enabled ? 'Accepted.' : 'Accepted when the protection is disabled.');
      }
      catch (ExceptionInterface $exception)
      {
        self::assertNotSame('', $exception->getMessage());
      }
    }
  }

  /**
   * @return iterable<string, array{array<string, mixed>, string}>
   */
  public static function unknownKeys(): iterable
  {
    yield 'at the root' => [['min_dealy' => 5], 'min_dealy'];
    yield 'of the limit' => [['rate_limit' => ['max' => 5]], 'max'];
    yield 'of the content' => [['content' => ['words' => []]], 'words'];
    yield 'of the application only' => [['secret' => 'x'], 'secret'];
  }

  /**
   * @param array<string, mixed> $value
   * @param string               $key
   *
   * @return void
   */
  #[DataProvider('unknownKeys')]
  public function testAnUnknownKeyIsRefused(array $value, string $key): void
  {
    $this->expectException(UndefinedOptionsException::class);
    $this->expectExceptionMessage("\"{$key}\"");

    new AntispamServices()->optionsResolver->resolve($value);
  }

  /**
   * enabled: false, for the tests of an application.
   *
   * @return void
   */
  public function testNoFormIsProtectedWhenDisabled(): void
  {
    self::assertNull(new AntispamServices(['enabled' => false])->optionsResolver->resolve('high'));
  }
}
