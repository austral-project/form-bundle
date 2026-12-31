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
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;

/**
 * Austral Antispam Limiter.
 *
 * Counts the submissions and the challenges by IP (sliding window), in the cache pool of the protection. The limiters
 * are built on demand: their limits come from the options of each form. The lock keeps them exact when submissions are
 * simultaneous.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AntispamLimiter
{
  /**
   * AntispamLimiter constructor
   *
   * @param CacheItemPoolInterface $cache
   * @param LockFactory            $lockFactory
   */
  public function __construct(
    private readonly CacheItemPoolInterface $cache,
    private readonly LockFactory $lockFactory,
  ) {
  }

  /**
   * consume
   * An IPv6 counts for its /64 network: a visitor has at least one, and can use all its addresses.
   *
   * @param string                              $name  What is counted
   * @param string|null                         $ip    Null: the visitors without IP share the same limit
   * @param array{limit: int, interval: string} $limit
   *
   * @return RateLimit
   */
  public function consume(string $name, ?string $ip, array $limit): RateLimit
  {
    if (null !== $ip && false !== filter_var($ip, \FILTER_VALIDATE_IP))
    {
      // No byte of an IPv4 (mapped in an IPv6 or not) is masked, the last 8 bytes of an IPv6 are
      $ip = IpUtils::anonymize($ip, 0, 8);
    }
    $factory = new RateLimiterFactory(['id' => 'austral_antispam_'.$name, 'policy' => 'sliding_window'] + $limit, new CacheStorage($this->cache), $this->lockFactory);

    return $factory->create($ip ?? 'unknown')->consume();
  }
}
