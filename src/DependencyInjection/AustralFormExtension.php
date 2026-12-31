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

namespace Austral\FormBundle\DependencyInjection;

use Austral\FormBundle\Antispam\AntispamProviderInterface;
use Austral\FormBundle\Antispam\ProofOfWorkProvider;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

/**
 * Austral Form Extension.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @final
 */
class AustralFormExtension extends Extension implements PrependExtensionInterface
{
  /**
   * {@inheritDoc}
   */
  public function prepend(ContainerBuilder $container): void
  {
    // Before the themes of the application, which can replace its blocks: any Symfony form can be protected
    if ($container->hasExtension('twig'))
    {
      $container->prependExtensionConfig('twig', ['form_themes' => ['@AustralForm/form/antispam.html.twig']]);
    }
    // lock.factory, for the limits: FrameworkBundle leaves it disabled when symfony/lock comes with a dev dependency only.
    // The application changes it in framework.lock
    if ($container->hasExtension('framework'))
    {
      $container->prependExtensionConfig('framework', ['lock' => true]);
    }
  }

  /**
   * {@inheritdoc}
   *
   * @throws \Exception
   */
  public function load(array $configs, ContainerBuilder $container): void
  {
    $antispam = $this->processConfiguration(new Configuration(), $configs)['antispam'];
    $container->setParameter('austral_form.antispam.enabled', $antispam['enabled']);
    // Without it, AntispamSecretPass gives the secret of the application
    if (null !== $antispam['secret'])
    {
      $container->setParameter('austral_form.antispam.secret', $antispam['secret']);
    }
    $container->setParameter('austral_form.antispam.default_level', $antispam['default_level']);
    $container->setParameter('austral_form.antispam.log_level', $antispam['log_level']);
    $container->setParameter('austral_form.antispam.challenge_rate_limit', $antispam['challenge_rate_limit']);
    $container->setParameter('austral_form.antispam.levels', $antispam['levels']);
    $container->setParameter('austral_form.antispam.settings', array_intersect_key($antispam, array_flip(['display', 'min_delay', 'token_ttl', 'challenge_ttl', 'honeypot_name', 'rate_limit', 'content'])));

    $loader = new YamlFileLoader($container, new FileLocator(\dirname(__DIR__, 2).'/config'));
    $loader->load('services.yaml');
    $container->setAlias('austral_form.antispam.cache_pool', $antispam['cache_pool']);
    $container->setAlias(AntispamProviderInterface::class, $antispam['provider'] ?? ProofOfWorkProvider::class);
  }

  /**
   * @return string
   */
  public function getNamespace(): string
  {
    return 'https://austral.dev/schema/dic/austral_form_mapper';
  }
}
