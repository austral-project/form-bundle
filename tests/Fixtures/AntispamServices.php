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

use Austral\FormBundle\Antispam\AntispamContentChecker;
use Austral\FormBundle\Antispam\AntispamLimiter;
use Austral\FormBundle\Antispam\AntispamOptions;
use Austral\FormBundle\Antispam\AntispamOptionsResolver;
use Austral\FormBundle\Antispam\AntispamProviderInterface;
use Austral\FormBundle\Antispam\AntispamSigner;
use Austral\FormBundle\Antispam\AntispamVerifier;
use Austral\FormBundle\Antispam\ProofOfWorkProvider;
use Austral\FormBundle\Controller\AntispamChallengeController;
use Austral\FormBundle\DependencyInjection\Configuration;
use Austral\FormBundle\Event\AntispamRejectedEvent;
use Austral\FormBundle\Event\FormEvents;
use Austral\FormBundle\Form\Extension\AntispamTypeExtension;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\YamlFileLoader;
use Symfony\Component\Routing\RequestContext;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The services of the antispam protection, with the default configuration of the bundle, its route, a clock that the test
 * moves and a small proof of work (max_number 20).
 */
final class AntispamServices
{
  public const int MAX_NUMBER = 20;

  public readonly MutableClock $clock;

  public readonly CacheInterface&CacheItemPoolInterface $cache;

  public readonly RequestStack $requestStack;

  public readonly AntispamSigner $signer;

  public readonly AntispamLimiter $limiter;

  public readonly ProofOfWorkProvider $proofOfWork;

  public readonly AntispamOptionsResolver $optionsResolver;

  public readonly AntispamVerifier $verifier;

  /**
   * Events austral.form.antispam.rejected.
   *
   * @var \ArrayObject<int, AntispamRejectedEvent>
   */
  public readonly \ArrayObject $events;

  /**
   * Logs: level, message, context.
   *
   * @var \ArrayObject<int, array{mixed, string, array<array-key, mixed>}>
   */
  public readonly \ArrayObject $logs;

  private readonly AntispamProviderInterface $provider;

  /**
   * constructor
   *
   * @param array<string, mixed>                         $config   austral_form.antispam
   * @param string|null                                  $ip       IP of the visitor
   * @param AntispamProviderInterface|null               $provider Null: the proof of work
   * @param (CacheInterface&CacheItemPoolInterface)|null $cache    Null: a cache in memory
   */
  public function __construct(array $config = [], ?string $ip = '203.0.113.7', ?AntispamProviderInterface $provider = null, (CacheInterface&CacheItemPoolInterface)|null $cache = null)
  {
    $small = ['levels' => ['medium' => ['max_number' => self::MAX_NUMBER], 'high' => ['max_number' => 2 * self::MAX_NUMBER]]];
    $settings = new Processor()->processConfiguration(new Configuration(), [['antispam' => $small], ['antispam' => $config]])['antispam'];
    $this->clock = new MutableClock();
    $this->cache = $cache ?? new ArrayAdapter();
    $this->requestStack = new RequestStack();
    $this->setIp($ip);
    $this->events = new \ArrayObject();
    $this->logs = new \ArrayObject();
    $dispatcher = new EventDispatcher();
    $dispatcher->addListener(FormEvents::ANTISPAM_REJECTED, function (AntispamRejectedEvent $event): void {
      $this->events->append($event);
    });

    $this->signer = new AntispamSigner('secret', $this->clock);
    $this->limiter = new AntispamLimiter($this->cache, new LockFactory(new InMemoryStore()));
    $logger = $this->logger($this->logs);
    $routes = new YamlFileLoader(new FileLocator(\dirname(__DIR__, 2).'/config'))->load('routes.yaml');
    $this->proofOfWork = new ProofOfWorkProvider($this->signer, $this->cache, new UrlGenerator($routes, new RequestContext()), $logger);
    $this->provider = $provider ?? $this->proofOfWork;
    $this->optionsResolver = new AntispamOptionsResolver(
      $settings['enabled'],
      $settings['default_level'],
      $settings['levels'],
      array_intersect_key($settings, array_flip(['display', 'min_delay', 'token_ttl', 'challenge_ttl', 'honeypot_name', 'rate_limit', 'content'])),
    );
    $this->verifier = new AntispamVerifier(
      $this->signer,
      $this->limiter,
      new AntispamContentChecker(),
      $this->provider,
      $this->requestStack,
      $dispatcher,
      $settings['log_level'],
      $logger,
    );
  }

  /**
   * setIp
   * A new request from this IP; null: no request.
   *
   * @param string|null $ip
   *
   * @return void
   */
  public function setIp(?string $ip): void
  {
    $this->requestStack->pop();
    if (null !== $ip)
    {
      $this->requestStack->push(Request::create('/', 'POST', server: ['REMOTE_ADDR' => $ip]));
    }
  }

  /**
   * options
   * The options of a form whose option "antispam" has this value.
   *
   * @param bool|string|array<string, mixed> $antispam
   *
   * @return AntispamOptions
   */
  public function options(bool|string|array $antispam = true): AntispamOptions
  {
    return $this->optionsResolver->resolve($antispam) ?? throw new \LogicException('The form is not protected.');
  }

  /**
   * extension
   *
   * @param TranslatorInterface|null $translator
   *
   * @return AntispamTypeExtension
   */
  public function extension(?TranslatorInterface $translator = null): AntispamTypeExtension
  {
    return new AntispamTypeExtension($this->optionsResolver, $this->verifier, $this->provider, $translator);
  }

  /**
   * controller
   *
   * @param int $limit Challenges by minute
   *
   * @return AntispamChallengeController
   */
  public function controller(int $limit = 30): AntispamChallengeController
  {
    return new AntispamChallengeController($this->signer, $this->limiter, $this->proofOfWork, ['limit' => $limit, 'interval' => '1 minute']);
  }

  /**
   * solution
   * A new challenge, solved.
   *
   * @param string $form
   * @param int    $maxNumber
   * @param int    $ttl
   *
   * @return string
   */
  public function solution(string $form, int $maxNumber = self::MAX_NUMBER, int $ttl = 600): string
  {
    return $this->solve($this->proofOfWork->createChallenge($form, $maxNumber, $ttl), $maxNumber);
  }

  /**
   * answer
   * What the script of the page sends: the challenge that the route gives for its token, solved.
   *
   * @param string $token
   *
   * @return string empty when the route refuses the token
   */
  public function answer(string $token): string
  {
    $response = $this->controller()(Request::create('/_austral/form/antispam/challenge', 'GET', ['token' => $token]));
    $challenge = json_decode((string) $response->getContent(), true);

    return 200 === $response->getStatusCode() && \is_array($challenge) ? $this->solve($challenge, 2 * self::MAX_NUMBER) : '';
  }

  /**
   * solve
   *
   * @param array<string, mixed> $challenge
   * @param int                  $maxNumber
   *
   * @return string
   */
  public function solve(array $challenge, int $maxNumber = self::MAX_NUMBER): string
  {
    for ($number = 0; $number <= $maxNumber; ++$number)
    {
      if (hash('sha256', "{$challenge['salt']}.{$number}") === $challenge['hash'])
      {
        return "{$challenge['challenge']}.{$number}";
      }
    }

    throw new \LogicException('No number solves the challenge.');
  }

  /**
   * layers
   * The layers that refused the submissions, in order.
   *
   * @return list<string>
   */
  public function layers(): array
  {
    return array_values(array_map(static fn (AntispamRejectedEvent $event): string => $event->getLayer()->value, $this->events->getArrayCopy()));
  }

  /**
   * logger
   *
   * @param \ArrayObject<int, array{mixed, string, array<array-key, mixed>}> $logs
   *
   * @return LoggerInterface
   */
  private function logger(\ArrayObject $logs): LoggerInterface
  {
    return new class($logs) extends AbstractLogger {
      /**
       * @param \ArrayObject<int, array{mixed, string, array<array-key, mixed>}> $logs
       */
      public function __construct(private readonly \ArrayObject $logs)
      {
      }

      /**
       * {@inheritDoc}
       */
      public function log($level, string|\Stringable $message, array $context = []): void
      {
        $this->logs->append([$level, (string) $message, $context]);
      }
    };
  }
}
