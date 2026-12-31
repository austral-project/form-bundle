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

use Austral\FormBundle\Event\AntispamRejectedEvent;
use Austral\FormBundle\Event\FormEvents;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Austral Antispam Verifier.
 *
 * Creates the token of a displayed form, then runs the layers on its submission, from the cheapest to the most expensive.
 * A refused submission is dispatched (austral.form.antispam.rejected) and logged with a masked IP, without what was
 * submitted.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AntispamVerifier
{
  private const int MAX_SOLUTION_LENGTH = 8192;

  /**
   * AntispamVerifier constructor
   *
   * @param AntispamSigner            $signer
   * @param AntispamLimiter           $limiter
   * @param AntispamContentChecker    $contentChecker
   * @param AntispamProviderInterface $provider
   * @param RequestStack              $requestStack   Gives the IP of the visitor
   * @param EventDispatcherInterface  $dispatcher
   * @param string                    $logLevel
   * @param LoggerInterface|null      $logger         Channel austral_antispam
   */
  public function __construct(
    private readonly AntispamSigner $signer,
    private readonly AntispamLimiter $limiter,
    private readonly AntispamContentChecker $contentChecker,
    private readonly AntispamProviderInterface $provider,
    private readonly RequestStack $requestStack,
    private readonly EventDispatcherInterface $dispatcher,
    private readonly string $logLevel,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * createToken
   * The token carries the difficulty of the challenge: the browser gives it back to the route, it cannot lower it.
   *
   * @param string          $form    Identifier of the form
   * @param AntispamOptions $options
   *
   * @return string
   */
  public function createToken(string $form, AntispamOptions $options): string
  {
    return $this->signer->sign(AntispamSigner::CONTEXT_TOKEN, [
      'form' => $form,
      'max' => $options->challenge ? $options->maxNumber : 0,
      'ttl' => $options->challengeTtl,
    ], $options->tokenTtl);
  }

  /**
   * readToken
   *
   * @param string          $form    Identifier of the form
   * @param AntispamOptions $options
   * @param mixed           $token   Submitted value
   *
   * @return array<string, mixed>|null null when it is not a valid token of this form, or when its difficulty is lower than expected
   */
  public function readToken(string $form, AntispamOptions $options, mixed $token): ?array
  {
    $payload = $this->signer->read(AntispamSigner::CONTEXT_TOKEN, $token);

    return null !== $payload && $payload['form'] === $form && $payload['max'] >= ($options->challenge ? $options->maxNumber : 0) ? $payload : null;
  }

  /**
   * verify
   *
   * @param string                  $form    Identifier of the form
   * @param string                  $name    Name of the form, given to the event and to the log
   * @param AntispamOptions         $options
   * @param array<array-key, mixed> $data    Submitted data, with the fields of the protection
   *
   * @return AntispamLayer|null the layer that refuses the submission, null when it is accepted
   */
  public function verify(string $form, string $name, AntispamOptions $options, array $data): ?AntispamLayer
  {
    $ip = $this->requestStack->getCurrentRequest()?->getClientIp();
    $layer = $this->findFailedLayer($form, $options, $data, $ip);
    if (null !== $layer)
    {
      $this->reject($name, $layer, $ip);
    }

    return $layer;
  }

  /**
   * findFailedLayer
   *
   * @param string                  $form
   * @param AntispamOptions         $options
   * @param array<array-key, mixed> $data
   * @param string|null             $ip
   *
   * @return AntispamLayer|null
   */
  private function findFailedLayer(string $form, AntispamOptions $options, array $data, ?string $ip): ?AntispamLayer
  {
    if (null !== $options->honeypotName && '' !== ($data[$options->honeypotName] ?? ''))
    {
      return AntispamLayer::Honeypot;
    }
    $token = $this->readToken($form, $options, $data[AntispamOptions::TOKEN_FIELD] ?? null);
    if (null === $token)
    {
      return AntispamLayer::Token;
    }
    if ($this->signer->now()->getTimestamp() - $token['iat'] < $options->minDelay)
    {
      return AntispamLayer::Delay;
    }
    if (null !== $options->rateLimit && !$this->limiter->consume('form_'.$form, $ip, $options->rateLimit)->isAccepted())
    {
      return AntispamLayer::RateLimit;
    }
    if (!$this->contentChecker->isAccepted(array_diff_key($data, array_flip($options->getFieldNames())), $options))
    {
      return AntispamLayer::Content;
    }
    if ($options->challenge)
    {
      $solution = $data[AntispamOptions::SOLUTION_FIELD] ?? null;
      if (!\is_string($solution) || '' === $solution || \strlen($solution) > self::MAX_SOLUTION_LENGTH || !$this->provider->verify($form, $options, $solution, $ip))
      {
        return AntispamLayer::Challenge;
      }
    }

    return null;
  }

  /**
   * reject
   *
   * @param string        $name
   * @param AntispamLayer $layer
   * @param string|null   $ip
   *
   * @return void
   */
  private function reject(string $name, AntispamLayer $layer, ?string $ip): void
  {
    $ip = null !== $ip && false !== filter_var($ip, \FILTER_VALIDATE_IP) ? IpUtils::anonymize($ip) : null;
    $this->logger?->log($this->logLevel, 'Antispam: the form "{form}" was refused by the layer "{layer}".', ['form' => $name, 'layer' => $layer->value, 'ip' => $ip]);
    $this->dispatcher->dispatch(new AntispamRejectedEvent($name, $layer, $ip, $this->signer->now()), FormEvents::ANTISPAM_REJECTED);
  }
}
