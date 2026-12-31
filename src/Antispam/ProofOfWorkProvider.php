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

use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Random\RandomException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Austral Proof Of Work Provider.
 *
 * The server draws a number and gives SHA-256(salt.number): the browser tries the numbers one by one until it finds it.
 * The solution is "<signed challenge>.<number>", accepted once.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ProofOfWorkProvider implements AntispamProviderInterface
{
  public const string ROUTE = 'austral_form_antispam_challenge';

  /**
   * ProofOfWorkProvider constructor
   *
   * @param AntispamSigner                        $signer
   * @param CacheInterface&CacheItemPoolInterface $cache        Remembers the challenges already used
   * @param UrlGeneratorInterface|null            $urlGenerator
   * @param LoggerInterface|null                  $logger       Channel austral_antispam
   */
  public function __construct(
    private readonly AntispamSigner $signer,
    private readonly CacheInterface&CacheItemPoolInterface $cache,
    private readonly ?UrlGeneratorInterface $urlGenerator = null,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * {@inheritDoc}
   *
   * @throws \LogicException
   */
  public function getViewVars(AntispamOptions $options): array
  {
    if (null === $this->urlGenerator)
    {
      throw new \LogicException('The challenge of the antispam protection needs the router of the application.');
    }

    return ['challenge_url' => $this->urlGenerator->generate(self::ROUTE)];
  }

  /**
   * createChallenge
   *
   * @param string $form      Identifier of the form
   * @param int    $maxNumber
   * @param int    $ttl       Seconds
   *
   * @return array{challenge: string, salt: string, hash: string, expires_in: int}
   *
   * @throws RandomException
   */
  public function createChallenge(string $form, int $maxNumber, int $ttl): array
  {
    $salt = bin2hex(random_bytes(16));
    $hash = $this->hash($salt, (string) random_int(0, $maxNumber));

    return [
      'challenge' => $this->signer->sign(AntispamSigner::CONTEXT_CHALLENGE, ['form' => $form, 'max' => $maxNumber, 'salt' => $salt, 'hash' => $hash], $ttl),
      'salt' => $salt,
      'hash' => $hash,
      'expires_in' => $ttl,
    ];
  }

  /**
   * {@inheritDoc}
   */
  public function verify(string $form, AntispamOptions $options, string $solution, ?string $ip): bool
  {
    // The number has a single writing: no sign, no space, no leading zero
    if (1 !== preg_match('/\A(.+)\.(0|[1-9][0-9]{0,8})\z/', $solution, $matches))
    {
      return false;
    }
    [, $challenge, $number] = $matches;
    $payload = $this->signer->read(AntispamSigner::CONTEXT_CHALLENGE, $challenge);

    return null !== $payload
      && $payload['form'] === $form
      && $payload['max'] >= $options->maxNumber
      && (int) $number <= $payload['max']
      && hash_equals($payload['hash'], $this->hash($payload['salt'], $number))
      && $this->useOnce($challenge, $payload['exp']);
  }

  /**
   * hash
   *
   * @param string $salt
   * @param string $number
   *
   * @return string
   */
  private function hash(string $salt, string $number): string
  {
    return hash('sha256', $salt.'.'.$number);
  }

  /**
   * useOnce
   * CacheInterface::get() runs its callback under a lock of the server (not in CLI): the item is read again there, so of
   * several simultaneous submissions of the same challenge, only one is the first. Several servers have no common lock:
   * two submissions at the same instant on two of them can both be accepted. A pool that keeps nothing (out of order, or
   * null adapter) refuses every solution: they could all be used again.
   *
   * @param string $challenge
   * @param int    $expiration Timestamp
   *
   * @return bool false when the challenge was already used
   */
  private function useOnce(string $challenge, int $expiration): bool
  {
    $first = false;
    $ttl = $expiration - $this->signer->now()->getTimestamp() + 60;
    $key = 'austral_antispam_challenge_'.hash('sha256', $challenge);
    $this->cache->get($key, function (ItemInterface $item) use (&$first, $key, $ttl): bool {
      $first = !$this->cache->hasItem($key);
      $item->expiresAfter($ttl);

      return true;
    }, 0);
    if ($first && !$this->cache->hasItem($key))
    {
      $this->logger?->error('Antispam: the cache pool "austral_form.antispam.cache_pool" did not keep a used challenge, the submissions with a challenge are refused.');

      return false;
    }

    return $first;
  }
}
