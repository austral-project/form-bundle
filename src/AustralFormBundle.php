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

namespace Austral\FormBundle;

use Austral\FormBundle\DependencyInjection\Compiler\AntispamSecretPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Austral Form Bundle.
 *
 * Its resources follow the structure recommended by Symfony, at the root of the package: config/, templates/ and
 * translations/.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class AustralFormBundle extends Bundle
{
  /**
   * {@inheritDoc}
   */
  public function build(ContainerBuilder $container): void
  {
    parent::build($container);
    $container->addCompilerPass(new AntispamSecretPass());
  }

  /**
   * {@inheritDoc}
   */
  public function getPath(): string
  {
    // Modern structure: config/, templates/ and translations/ are at the root of the bundle
    return \dirname(__DIR__);
  }
}
