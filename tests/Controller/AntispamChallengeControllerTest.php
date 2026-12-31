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

namespace Austral\FormBundle\Tests\Controller;

use Austral\FormBundle\Antispam\AntispamSigner;
use Austral\FormBundle\Tests\Fixtures\AntispamServices;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * The route called by the script of the page.
 */
final class AntispamChallengeControllerTest extends TestCase
{
  /**
   * The challenge has the form and the difficulty of the token, whatever the browser adds to the URL.
   *
   * @return void
   */
  public function testTheChallengeOfATokenIsAccepted(): void
  {
    $services = new AntispamServices();
    $options = $services->options(['level' => 'high', 'challenge_ttl' => 120]);

    $response = $services->controller()($this->request(['token' => $services->verifier->createToken('contact', $options), 'max' => '1', 'form' => 'other']));

    self::assertSame(200, $response->getStatusCode());
    self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    $challenge = $this->content($response);
    self::assertSame(['challenge', 'salt', 'hash', 'expires_in'], array_keys($challenge), 'Neither the number nor the settings.');
    self::assertSame(120, $challenge['expires_in']);
    self::assertTrue($services->proofOfWork->verify('contact', $options, $services->solve($challenge, $options->maxNumber), null));
  }

  /**
   * @return iterable<string, array{\Closure(AntispamServices): array<string, mixed>}>
   */
  public static function invalidQueries(): iterable
  {
    yield 'no token' => [static fn (AntispamServices $services): array => []];
    yield 'an array' => [static fn (AntispamServices $services): array => ['token' => ['a']]];
    yield 'forged' => [static fn (AntispamServices $services): array => ['token' => 'forged.token']];
    yield 'a form without challenge' => [static fn (AntispamServices $services): array => ['token' => $services->verifier->createToken('contact', $services->options('low'))]];
    yield 'a challenge' => [static fn (AntispamServices $services): array => ['token' => $services->proofOfWork->createChallenge('contact', 20, 600)['challenge']]];
    yield 'expired' => [static function (AntispamServices $services): array {
      $token = $services->signer->sign(AntispamSigner::CONTEXT_TOKEN, ['form' => 'contact', 'max' => 20, 'ttl' => 600], 60);
      $services->clock->wait(60);

      return ['token' => $token];
    }];
  }

  /**
   * @param \Closure(AntispamServices): array<string, mixed> $query
   *
   * @return void
   */
  #[DataProvider('invalidQueries')]
  public function testAnInvalidTokenIsRefused(\Closure $query): void
  {
    $services = new AntispamServices();

    $response = $services->controller()($this->request($query($services)));

    self::assertSame(400, $response->getStatusCode());
    self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    self::assertSame(['error' => 'invalid_token'], $this->content($response));
  }

  /**
   * By IP, all forms together; the invalid calls count too.
   *
   * @return void
   */
  public function testTheNumberOfChallengesIsLimited(): void
  {
    $services = new AntispamServices();
    $controller = $services->controller(2);
    $query = ['token' => $services->verifier->createToken('contact', $services->options())];

    self::assertSame(200, $controller($this->request($query))->getStatusCode());
    self::assertSame(400, $controller($this->request([]))->getStatusCode());
    $response = $controller($this->request(['token' => $services->verifier->createToken('newsletter', $services->options())]));

    self::assertSame(429, $response->getStatusCode());
    self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    self::assertMatchesRegularExpression('/\A[1-9][0-9]*\z/', (string) $response->headers->get('Retry-After'));
    self::assertLessThanOrEqual(120, (int) $response->headers->get('Retry-After'));
    self::assertSame(['error' => 'too_many_requests'], $this->content($response));

    self::assertSame(200, $controller($this->request($query, '203.0.113.8'))->getStatusCode(), 'Another visitor.');
  }

  /**
   * @param array<string, mixed> $query
   * @param string               $ip
   *
   * @return Request
   */
  private function request(array $query, string $ip = '203.0.113.7'): Request
  {
    return Request::create('/_austral/form/antispam/challenge', 'GET', $query, server: ['REMOTE_ADDR' => $ip]);
  }

  /**
   * @param JsonResponse $response
   *
   * @return array<string, mixed>
   */
  private function content(JsonResponse $response): array
  {
    $content = json_decode((string) $response->getContent(), true);
    self::assertIsArray($content);

    return $content;
  }
}
