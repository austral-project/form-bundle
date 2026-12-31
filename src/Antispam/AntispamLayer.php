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

/**
 * Austral Antispam Layer.
 *
 * The checks of a submission, in the order of the AntispamVerifier: the first one that fails is given to the event and
 * to the log. The visitor is only told about the limit of submissions (AntispamListener).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
enum AntispamLayer: string
{
  case Honeypot = 'honeypot';
  case Token = 'token';
  case Delay = 'delay';
  case RateLimit = 'rate_limit';
  case Content = 'content';
  case Challenge = 'challenge';
}
