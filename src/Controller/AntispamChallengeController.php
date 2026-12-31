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

namespace Austral\FormBundle\Controller;

use Austral\FormBundle\Antispam\AntispamLimiter;
use Austral\FormBundle\Antispam\AntispamSigner;
use Austral\FormBundle\Antispam\ProofOfWorkProvider;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Austral Antispam Challenge Controller.
 *
 * Gives a challenge to the browser, for the form and the difficulty of the signed token of its page (query parameter
 * "token"). Without session, never cached.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AntispamChallengeController
{
  /**
   * AntispamChallengeController constructor
   *
   * @param AntispamSigner                      $signer
   * @param AntispamLimiter                     $limiter
   * @param ProofOfWorkProvider                 $provider
   * @param array{limit: int, interval: string} $rateLimit Challenges by IP
   */
  public function __construct(
    private readonly AntispamSigner $signer,
    private readonly AntispamLimiter $limiter,
    private readonly ProofOfWorkProvider $provider,
    private readonly array $rateLimit,
  ) {
  }

  /**
   * __invoke
   *
   * @param Request $request
   *
   * @return JsonResponse
   */
  public function __invoke(Request $request): JsonResponse
  {
    $limit = $this->limiter->consume('challenge', $request->getClientIp(), $this->rateLimit);
    if (!$limit->isAccepted())
    {
      return $this->json(['error' => 'too_many_requests'], Response::HTTP_TOO_MANY_REQUESTS, [
        'Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time()),
      ]);
    }
    $token = $this->signer->read(AntispamSigner::CONTEXT_TOKEN, $request->query->all()['token'] ?? null);
    // max 0: a form without challenge
    if (null === $token || $token['max'] < 1)
    {
      return $this->json(['error' => 'invalid_token'], Response::HTTP_BAD_REQUEST);
    }

    return $this->json($this->provider->createChallenge($token['form'], $token['max'], $token['ttl']));
  }

  /**
   * json
   *
   * @param array<string, mixed>  $data
   * @param int                   $status
   * @param array<string, string> $headers
   *
   * @return JsonResponse
   */
  private function json(array $data, int $status = Response::HTTP_OK, array $headers = []): JsonResponse
  {
    return new JsonResponse($data, $status, $headers + ['Cache-Control' => 'no-store']);
  }
}
