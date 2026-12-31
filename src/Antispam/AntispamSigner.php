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

namespace Austral\FormBundle\Antispam;

use Psr\Clock\ClockInterface;

/**
 * Austral Antispam Signer.
 *
 * Signs what the browser keeps for the server (HMAC-SHA256, base64url JSON): the token of the page and the challenge.
 * Each context has its own key: a token is never accepted as a challenge. The signed data can be read by the visitor.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AntispamSigner
{
  public const string CONTEXT_TOKEN = 'token';
  public const string CONTEXT_CHALLENGE = 'challenge';

  private const int MAX_LENGTH = 2048;

  /**
   * AntispamSigner constructor
   *
   * @param string              $secret
   * @param ClockInterface|null $clock
   */
  public function __construct(
    private readonly string $secret,
    private readonly ?ClockInterface $clock = null,
  ) {
  }

  /**
   * sign
   *
   * @param string               $context One of the CONTEXT_* constants
   * @param array<string, mixed> $payload "iat" and "exp" (timestamps) are added to it
   * @param int                  $ttl     Seconds
   *
   * @return string
   *
   * @throws \JsonException
   */
  public function sign(string $context, array $payload, int $ttl): string
  {
    $now = $this->now()->getTimestamp();
    $data = json_encode(['iat' => $now, 'exp' => $now + $ttl] + $payload, \JSON_THROW_ON_ERROR);
    $data = rtrim(strtr(base64_encode($data), '+/', '-_'), '=');

    return $data.'.'.$this->signature($context, $data);
  }

  /**
   * read
   * The signature is compared as text: a signed value has a single accepted writing.
   *
   * @param string $context One of the CONTEXT_* constants
   * @param mixed  $signed  Any submitted value
   *
   * @return array<string, mixed>|null null when the value is not signed for this context or has expired
   */
  public function read(string $context, mixed $signed): ?array
  {
    if (!\is_string($signed) || \strlen($signed) > self::MAX_LENGTH)
    {
      return null;
    }
    $parts = explode('.', $signed, 3);
    if (2 !== \count($parts) || !hash_equals($this->signature($context, $parts[0]), $parts[1]))
    {
      return null;
    }
    $payload = json_decode((string) base64_decode(strtr($parts[0], '-_', '+/'), true), true);

    return \is_array($payload) && $payload['exp'] > $this->now()->getTimestamp() ? $payload : null;
  }

  /**
   * now
   * The only time of the protection: the dates of the signed values are compared to it.
   *
   * @return \DateTimeImmutable
   */
  public function now(): \DateTimeImmutable
  {
    return $this->clock?->now() ?? new \DateTimeImmutable();
  }

  /**
   * signature
   *
   * @param string $context
   * @param string $data
   *
   * @return string
   *
   * @throws \LogicException
   */
  private function signature(string $context, string $data): string
  {
    if ('' === $this->secret)
    {
      throw new \LogicException('The antispam protection needs a secret: set "framework.secret" or "austral_form.antispam.secret".');
    }

    return hash_hmac('sha256', $data, hash_hmac('sha256', 'austral_form.antispam.'.$context, $this->secret, true));
  }
}
