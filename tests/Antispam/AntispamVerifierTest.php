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

use Austral\FormBundle\Antispam\AntispamLayer;
use Austral\FormBundle\Antispam\AntispamOptions;
use Austral\FormBundle\Antispam\AntispamProviderInterface;
use Austral\FormBundle\Tests\Fixtures\AntispamServices;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The layers of a submission, what is told of a refusal, and the limiter.
 */
final class AntispamVerifierTest extends TestCase
{
  /**
   * A submission refused by every layer, then corrected layer after layer: each time, the next one refuses it.
   *
   * @return void
   */
  public function testTheOrderOfTheLayers(): void
  {
    $services = new AntispamServices();
    $options = $services->options(['rate_limit' => ['limit' => 1], 'content' => ['forbidden_words' => ['casino']]]);
    $services->limiter->consume('form_contact.id', '203.0.113.7', ['limit' => 1, 'interval' => '10 minutes']);
    $data = ['message' => 'casino', 'website_url' => 'https://spam.test', '_antispam_token' => 'forged', '_antispam_solution' => 'wrong'];

    self::assertSame(AntispamLayer::Honeypot, $services->verifier->verify('contact.id', 'contact', $options, $data));
    $data['website_url'] = '';
    self::assertSame(AntispamLayer::Token, $services->verifier->verify('contact.id', 'contact', $options, $data));
    $data['_antispam_token'] = $services->verifier->createToken('contact.id', $options);
    self::assertSame(AntispamLayer::Delay, $services->verifier->verify('contact.id', 'contact', $options, $data));
    $services->clock->wait(3);
    self::assertSame(AntispamLayer::RateLimit, $services->verifier->verify('contact.id', 'contact', $options, $data));
    $services->cache->clear();
    self::assertSame(AntispamLayer::Content, $services->verifier->verify('contact.id', 'contact', $options, $data));
    $services->cache->clear();
    $data['message'] = 'Hello';
    self::assertSame(AntispamLayer::Challenge, $services->verifier->verify('contact.id', 'contact', $options, $data));
    $services->cache->clear();
    $data['_antispam_solution'] = $services->solution('contact.id');
    self::assertNull($services->verifier->verify('contact.id', 'contact', $options, $data));

    self::assertSame(['honeypot', 'token', 'delay', 'rate_limit', 'content', 'challenge'], $services->layers(), 'One event by refusal, none for the accepted submission.');
    self::assertCount(6, $services->logs);
  }

  /**
   * A refusal before the limit does not count, a refusal before the challenge does not use it.
   *
   * @return void
   */
  public function testARefusalDoesNotUseTheNextLayers(): void
  {
    $services = new AntispamServices();
    $options = $services->options(['rate_limit' => ['limit' => 2], 'content' => ['forbidden_words' => ['casino']]]);
    $data = ['_antispam_token' => $services->verifier->createToken('contact.id', $options), '_antispam_solution' => $services->solution('contact.id')];
    for ($submission = 0; $submission < 5; ++$submission)
    {
      self::assertSame(AntispamLayer::Delay, $services->verifier->verify('contact.id', 'contact', $options, $data));
    }
    $services->clock->wait(3);

    self::assertSame(AntispamLayer::Content, $services->verifier->verify('contact.id', 'contact', $options, ['message' => 'casino'] + $data));
    self::assertNull($services->verifier->verify('contact.id', 'contact', $options, $data));
  }

  /**
   * The event and the log say who and why, never what was submitted.
   *
   * @return void
   */
  public function testTheEventAndTheLog(): void
  {
    $services = new AntispamServices(['log_level' => 'warning']);
    $services->verifier->verify('contact.id', 'contact', $services->options(), ['email' => 'visitor@austral.test', 'website_url' => 'https://spam.test', '_antispam_token' => 'forged']);

    self::assertCount(1, $services->events);
    $event = $services->events[0];
    self::assertSame('contact', $event->getForm());
    self::assertSame(AntispamLayer::Honeypot, $event->getLayer());
    self::assertSame('203.0.113.0', $event->getIp());
    self::assertEquals($services->clock->now(), $event->getDate());

    self::assertCount(1, $services->logs);
    [$level, $message, $context] = $services->logs[0];
    self::assertSame('warning', $level);
    self::assertSame(['form' => 'contact', 'layer' => 'honeypot', 'ip' => '203.0.113.0'], $context);
    foreach (['visitor@austral.test', 'spam.test', 'forged', '203.0.113.7'] as $secret)
    {
      self::assertStringNotContainsString($secret, $message.json_encode($context));
    }
  }

  /**
   * @return iterable<string, array{string|null, string|null}>
   */
  public static function ips(): iterable
  {
    yield 'IPv4' => ['198.51.100.42', '198.51.100.0'];
    yield 'IPv6' => ['2001:db8:1:2:3:4:5:6', '2001:db8:1:2::'];
    yield 'IPv4 in IPv6' => ['::ffff:198.51.100.42', '::ffff:198.51.100.0'];
    yield 'not an IP' => ['unix:', null];
    yield 'no request' => [null, null];
  }

  /**
   * @param string|null $ip
   * @param string|null $masked
   *
   * @return void
   */
  #[DataProvider('ips')]
  public function testTheIpIsMasked(?string $ip, ?string $masked): void
  {
    $services = new AntispamServices(ip: $ip);
    $services->verifier->verify('contact.id', 'contact', $services->options(), []);

    self::assertSame($masked, $services->events[0]->getIp());
    self::assertSame($masked, $services->logs[0][2]['ip']);
  }

  /**
   * @return iterable<string, array{array<string, mixed>, AntispamLayer}>
   */
  public static function hostileValues(): iterable
  {
    yield 'honeypot: an array' => [['website_url' => ['']], AntispamLayer::Honeypot];
    yield 'honeypot: a space' => [['website_url' => ' '], AntispamLayer::Honeypot];
    yield 'token: an array' => [['_antispam_token' => ['a']], AntispamLayer::Token];
    yield 'token: null' => [['_antispam_token' => null], AntispamLayer::Token];
    yield 'solution: absent' => [['_antispam_solution' => null], AntispamLayer::Challenge];
    yield 'solution: empty' => [['_antispam_solution' => ''], AntispamLayer::Challenge];
    yield 'solution: an array' => [['_antispam_solution' => ['a']], AntispamLayer::Challenge];
    yield 'solution: enormous' => [['_antispam_solution' => str_repeat('a', 1000000).'.1'], AntispamLayer::Challenge];
    yield 'solution: not UTF-8' => [['_antispam_solution' => "\xff.1"], AntispamLayer::Challenge];
  }

  /**
   * Any value can be submitted in the fields of the protection: refused, without error.
   *
   * @param array<string, mixed> $values
   * @param AntispamLayer        $layer
   *
   * @return void
   */
  #[DataProvider('hostileValues')]
  public function testAnySubmittedValueIsRefusedWithoutError(array $values, AntispamLayer $layer): void
  {
    $services = new AntispamServices();
    $options = $services->options();
    $token = $services->verifier->createToken('contact.id', $options);
    $services->clock->wait(3);

    self::assertSame($layer, $services->verifier->verify('contact.id', 'contact', $options, $values + ['_antispam_token' => $token]));
  }

  /**
   * The token of an easier form, or of another one, does not open this one.
   *
   * @return void
   */
  public function testTheTokenOfAnotherForm(): void
  {
    $services = new AntispamServices();
    $medium = $services->options();
    $high = $services->options('high');

    self::assertNotNull($services->verifier->readToken('contact.id', $medium, $services->verifier->createToken('contact.id', $medium)));
    self::assertNotNull($services->verifier->readToken('contact.id', $medium, $services->verifier->createToken('contact.id', $high)));
    self::assertNull($services->verifier->readToken('contact.id', $high, $services->verifier->createToken('contact.id', $medium)));
    self::assertNull($services->verifier->readToken('contact.id', $medium, $services->verifier->createToken('contact.id', $services->options('low'))));
    self::assertNull($services->verifier->readToken('contact.id', $medium, $services->verifier->createToken('newsletter', $medium)));
  }

  /**
   * The provider of an application gets the solution as it was submitted and the whole IP.
   *
   * @return void
   */
  public function testTheProviderOfTheApplication(): void
  {
    $provider = new class implements AntispamProviderInterface {
      /**
       * @var list<array{string, string, string|null}>
       */
      public array $calls = [];

      /**
       * {@inheritDoc}
       */
      public function getViewVars(AntispamOptions $options): array
      {
        return [];
      }

      /**
       * {@inheritDoc}
       */
      public function verify(string $form, AntispamOptions $options, string $solution, ?string $ip): bool
      {
        $this->calls[] = [$form, $solution, $ip];

        return 'good' === $solution;
      }
    };
    $services = new AntispamServices(provider: $provider);
    $options = $services->options(['delay' => false]);
    $token = $services->verifier->createToken('contact.id', $options);

    self::assertNull($services->verifier->verify('contact.id', 'contact', $options, ['_antispam_token' => $token, '_antispam_solution' => 'good']));
    self::assertSame(AntispamLayer::Challenge, $services->verifier->verify('contact.id', 'contact', $options, ['_antispam_token' => $token, '_antispam_solution' => 'bad']));
    self::assertSame(AntispamLayer::Challenge, $services->verifier->verify('contact.id', 'contact', $options, ['_antispam_token' => $token]));
    self::assertSame([['contact.id', 'good', '203.0.113.7'], ['contact.id', 'bad', '203.0.113.7']], $provider->calls, 'Not called without solution.');
  }

  /**
   * By IP and by form.
   *
   * @return void
   */
  public function testTheLimiter(): void
  {
    $limiter = new AntispamServices()->limiter;
    $limit = ['limit' => 2, 'interval' => '10 minutes'];

    self::assertTrue($limiter->consume('form_contact', '203.0.113.7', $limit)->isAccepted());
    self::assertTrue($limiter->consume('form_contact', '203.0.113.7', $limit)->isAccepted());
    $refused = $limiter->consume('form_contact', '203.0.113.7', $limit);
    self::assertFalse($refused->isAccepted());
    self::assertGreaterThan(time(), $refused->getRetryAfter()->getTimestamp());

    self::assertTrue($limiter->consume('form_contact', '203.0.113.8', $limit)->isAccepted(), 'Another IP.');
    self::assertTrue($limiter->consume('form_newsletter', '203.0.113.7', $limit)->isAccepted(), 'Another form.');
    self::assertTrue($limiter->consume('form_contact', null, $limit)->isAccepted());
    self::assertTrue($limiter->consume('form_contact', null, $limit)->isAccepted());
    self::assertFalse($limiter->consume('form_contact', null, $limit)->isAccepted(), 'The visitors without IP share a limit.');
  }

  /**
   * An IPv6 counts for its /64 network, an IPv4 for itself, mapped in an IPv6 or not.
   *
   * @return void
   */
  public function testTheLimitOfANetwork(): void
  {
    $limiter = new AntispamServices()->limiter;
    $limit = ['limit' => 1, 'interval' => '10 minutes'];
    $accepted = [];
    foreach (['2001:db8:1:2::1', '2001:db8:1:2:ffff::9', '2001:db8:1:3::1', '198.51.100.1', '198.51.100.2', '::ffff:198.51.100.3', '::ffff:198.51.100.4'] as $ip)
    {
      $accepted[$ip] = $limiter->consume('form_contact', $ip, $limit)->isAccepted();
    }

    self::assertSame(['2001:db8:1:2:ffff::9'], array_keys($accepted, false, true));
  }
}
