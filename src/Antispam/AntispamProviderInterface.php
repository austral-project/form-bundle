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
 * Austral Antispam Provider Interface.
 *
 * Proves that the visitor is not a robot, for the forms whose level has a challenge: the proof of work of the bundle by
 * default, or a service of the application (Turnstile, reCAPTCHA...) given in austral_form.antispam.provider. Its widget
 * is rendered by the block "austral_antispam_challenge", the only one to replace in the form theme of the application: it
 * writes the solution in a field named form.vars.antispam.solution.name.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface AntispamProviderInterface
{
  /**
   * getViewVars
   * What the widget needs, in form.vars.antispam.provider of the theme.
   *
   * @param AntispamOptions $options
   *
   * @return array<string, mixed>
   */
  public function getViewVars(AntispamOptions $options): array;

  /**
   * verify
   *
   * @param string          $form     Identifier of the form
   * @param AntispamOptions $options
   * @param string          $solution Submitted text, not empty, at most 8192 bytes, otherwise unchecked
   * @param string|null     $ip       IP of the visitor
   *
   * @return bool false: the submission is refused
   */
  public function verify(string $form, AntispamOptions $options, string $solution, ?string $ip): bool;
}
