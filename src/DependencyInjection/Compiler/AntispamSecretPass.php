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

namespace Austral\FormBundle\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Austral Antispam Secret Pass.
 *
 * Signs with the secret of the application (kernel.secret) when austral_form.antispam.secret is not set. An application
 * without secret works as long as no form is protected: AntispamSigner refuses an empty secret when it is used.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AntispamSecretPass implements CompilerPassInterface
{
  /**
   * {@inheritDoc}
   */
  public function process(ContainerBuilder $container): void
  {
    if (!$container->hasParameter('austral_form.antispam.secret'))
    {
      // all(): getParameter() throws for an empty kernel.secret
      $container->setParameter('austral_form.antispam.secret', $container->getParameterBag()->all()['kernel.secret'] ?? '');
    }
  }
}
