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

namespace Austral\FormBundle\Tests\DependencyInjection;

use Austral\FormBundle\Antispam\AntispamContentChecker;
use Austral\FormBundle\Antispam\AntispamLimiter;
use Austral\FormBundle\Antispam\AntispamOptions;
use Austral\FormBundle\Antispam\AntispamOptionsResolver;
use Austral\FormBundle\Antispam\AntispamProviderInterface;
use Austral\FormBundle\Antispam\AntispamSigner;
use Austral\FormBundle\Antispam\AntispamVerifier;
use Austral\FormBundle\Antispam\ProofOfWorkProvider;
use Austral\FormBundle\AustralFormBundle;
use Austral\FormBundle\Constraint\ConstraintGuesserInterface;
use Austral\FormBundle\Constraint\DoctrineConstraintGuesser;
use Austral\FormBundle\Controller\AntispamChallengeController;
use Austral\FormBundle\DependencyInjection\AustralFormExtension;
use Austral\FormBundle\Form\Extension\AntispamTypeExtension;
use Austral\FormBundle\Form\Extension\PresentationTypeExtension;
use Austral\FormBundle\Form\Type\AustralFormType;
use Austral\FormBundle\Form\Type\PhoneType;
use Austral\FormBundle\Handler\FormHandler;
use Austral\FormBundle\Mapper\FormMapperFactory;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

/**
 * The services are defined explicitly: a missing or misnamed argument only shows up when the container
 * is compiled or the service is created. This test loads the extension, compiles the container and
 * creates every service of the bundle.
 */
final class ContainerTest extends TestCase
{
  /**
   * Public aliases: the supported way to get a service from the container. The form types and the type
   * extensions are found by the form registry through their tags, never fetched.
   */
  private const array PUBLIC_ALIASES = [
    'austral.form.constraint_guesser' => DoctrineConstraintGuesser::class,
    'austral.form.handler' => FormHandler::class,
    'austral.form.mapper_factory' => FormMapperFactory::class,
  ];

  /**
   * @return iterable<string, array{class-string}>
   */
  public static function serviceIds(): iterable
  {
    foreach (self::bundleServices() as $class)
    {
      yield $class => [$class];
    }
  }

  /**
   * @param class-string $class
   */
  #[DataProvider('serviceIds')]
  public function testEveryServiceCanBeCreated(string $class): void
  {
    self::assertInstanceOf($class, $this->compiledContainer()->get($class));
  }

  public function testTheBundleDefinesNoOtherService(): void
  {
    $ids = [];
    foreach (self::loadExtension()->getDefinitions() as $id => $definition)
    {
      if (str_starts_with($id, 'Austral\\FormBundle\\'))
      {
        $ids[] = $id;
      }
    }
    sort($ids);

    $expected = self::bundleServices();
    sort($expected);

    self::assertSame($expected, $ids);
  }

  public function testOnlyTheDocumentedAliasesArePublic(): void
  {
    $container = self::loadExtension();

    foreach ($container->getDefinitions() as $id => $definition)
    {
      if (str_starts_with($id, 'Austral\\FormBundle\\'))
      {
        self::assertFalse($definition->isPublic(), \sprintf('The service "%s" must be private.', $id));
        self::assertFalse($definition->isAutowired(), \sprintf('The service "%s" must not be autowired.', $id));
        self::assertFalse($definition->isAutoconfigured(), \sprintf('The service "%s" must not be autoconfigured.', $id));
      }
    }

    $aliases = [];
    foreach ($container->getAliases() as $id => $alias)
    {
      if (str_starts_with($id, 'austral.form'))
      {
        $aliases[$id] = (string) $alias;
        self::assertTrue($alias->isPublic(), \sprintf('The alias "%s" must be public.', $id));
      }
    }
    ksort($aliases);

    self::assertSame(self::PUBLIC_ALIASES, $aliases);
  }

  public function testTheGuesserInterfaceIsAnAlias(): void
  {
    $container = self::loadExtension();

    self::assertTrue($container->hasAlias(ConstraintGuesserInterface::class));
    self::assertSame(DoctrineConstraintGuesser::class, (string) $container->getAlias(ConstraintGuesserInterface::class));
  }

  public function testTheFormTypeAndItsExtensionAreTagged(): void
  {
    $container = self::loadExtension();

    self::assertSame([[]], $container->getDefinition(AustralFormType::class)->getTag('form.type'));
    self::assertSame([[]], $container->getDefinition(PresentationTypeExtension::class)->getTag('form.type_extension'));
    self::assertSame([[]], $container->getDefinition(AntispamTypeExtension::class)->getTag('form.type_extension'));
    self::assertSame([[]], $container->getDefinition(PhoneType::class)->getTag('form.type'));
  }

  public function testTheAntispamServicesAreTagged(): void
  {
    $container = self::loadExtension();

    foreach ([AntispamVerifier::class, ProofOfWorkProvider::class] as $class)
    {
      self::assertSame([['channel' => 'austral_antispam']], $container->getDefinition($class)->getTag('monolog.logger'), $class);
    }
    self::assertSame([[]], $container->getDefinition(AntispamChallengeController::class)->getTag('controller.service_arguments'));
  }

  /**
   * Without configuration: the proof of work and the cache of the application.
   */
  public function testTheAntispamProtectionByDefault(): void
  {
    $container = self::loadExtension();

    self::assertSame(ProofOfWorkProvider::class, (string) $container->getAlias(AntispamProviderInterface::class));
    self::assertFalse($container->getAlias(AntispamProviderInterface::class)->isPublic());
    self::assertSame('cache.app', (string) $container->getAlias('austral_form.antispam.cache_pool'));
    self::assertSame('notice', $container->getParameter('austral_form.antispam.log_level'));
    self::assertSame(['limit' => 30, 'interval' => '1 minute'], $container->getParameter('austral_form.antispam.challenge_rate_limit'));

    $resolver = $this->compiledContainer()->get(AntispamOptionsResolver::class);
    self::assertInstanceOf(AntispamOptionsResolver::class, $resolver);
    self::assertNull($resolver->resolve(false));
    self::assertEquals(new AntispamOptions('invisible', 'website_url', 3, 43200, ['limit' => 10, 'interval' => '10 minutes'], true, 500000, 600, null, [], []), $resolver->resolve(true));
    self::assertSame(1500000, $resolver->resolve('high')?->maxNumber);
    self::assertFalse($resolver->resolve('low')?->challenge);
  }

  public function testTheAntispamProtectionConfigured(): void
  {
    $config = ['antispam' => [
      'secret' => 'own secret',
      'cache_pool' => 'cache.antispam',
      'provider' => 'app.turnstile',
      'default_level' => 'low',
      'log_level' => 'info',
      'display' => 'checkbox',
      'min_delay' => 5,
      'token_ttl' => 100,
      'challenge_ttl' => 50,
      'honeypot_name' => 'fax',
      'rate_limit' => ['limit' => 2],
      'challenge_rate_limit' => ['interval' => '1 hour'],
      'content' => ['max_links' => 1, 'forbidden_words' => [404, ' casino '], 'disposable_domains' => ['trash.test']],
      'levels' => ['low' => ['challenge' => true, 'max_number' => 9]],
    ]];
    $container = self::loadExtension(config: $config);

    self::assertSame('app.turnstile', (string) $container->getAlias(AntispamProviderInterface::class));
    self::assertSame('cache.antispam', (string) $container->getAlias('austral_form.antispam.cache_pool'));
    self::assertSame('own secret', $container->getParameter('austral_form.antispam.secret'));
    self::assertSame('info', $container->getParameter('austral_form.antispam.log_level'));
    self::assertSame(['interval' => '1 hour', 'limit' => 30], $container->getParameter('austral_form.antispam.challenge_rate_limit'));

    $resolver = $this->compiledContainer(array_replace_recursive($config, ['antispam' => ['cache_pool' => 'cache.app', 'provider' => null]]))->get(AntispamOptionsResolver::class);
    self::assertInstanceOf(AntispamOptionsResolver::class, $resolver);
    self::assertEquals(new AntispamOptions('checkbox', 'fax', 5, 100, ['limit' => 2, 'interval' => '10 minutes'], true, 9, 50, 1, ['404', 'casino'], ['trash.test']), $resolver->resolve(true));
  }

  /**
   * The secret of the application by default; without any secret, the container is compiled and only a protected form
   * fails.
   */
  public function testTheSecretOfTheAntispamProtection(): void
  {
    foreach ([['kernel secret', null, 'kernel secret'], ['kernel secret', 'own', 'own'], ['', null, ''], [null, null, ''], [null, 'own', 'own']] as [$kernel, $own, $expected])
    {
      $container = self::loadExtension(config: null === $own ? [] : ['antispam' => ['secret' => $own]]);
      $container->getParameterBag()->remove('kernel.secret');
      if (null !== $kernel)
      {
        $container->setParameter('kernel.secret', $kernel);
      }
      self::makePublic($container);
      $container->compile();

      $signer = $container->get(AntispamSigner::class);
      self::assertInstanceOf(AntispamSigner::class, $signer);
      self::assertSame($expected, new \ReflectionProperty(AntispamSigner::class, 'secret')->getValue($signer));
    }
  }

  /**
   * The limits are exact when submissions are simultaneous.
   */
  public function testTheLimiterUsesTheLockOfTheApplication(): void
  {
    $lockFactory = new \ReflectionProperty(AntispamLimiter::class, 'lockFactory')->getValue($this->compiledContainer()->get(AntispamLimiter::class));
    self::assertInstanceOf(LockFactory::class, $lockFactory);
  }

  /**
   * enabled: false, for the tests of an application.
   */
  public function testTheAntispamProtectionDisabled(): void
  {
    $resolver = $this->compiledContainer(['antispam' => ['enabled' => false]])->get(AntispamOptionsResolver::class);

    self::assertInstanceOf(AntispamOptionsResolver::class, $resolver);
    self::assertNull($resolver->resolve(true));
  }

  /**
   * @return iterable<string, array{array<string, mixed>}>
   */
  public static function invalidAntispamConfigurations(): iterable
  {
    yield 'unknown key' => [['min_dealy' => 3]];
    yield 'unknown default level' => [['default_level' => 'extreme']];
    yield 'unknown level' => [['levels' => ['extreme' => []]]];
    yield 'unknown display' => [['display' => 'popup']];
    yield 'unknown log level' => [['log_level' => 'loud']];
    yield 'empty cache pool' => [['cache_pool' => '']];
    yield 'negative delay' => [['min_delay' => -1]];
    yield 'delay longer than the token' => [['min_delay' => 60, 'token_ttl' => 60]];
    yield 'challenge without duration' => [['challenge_ttl' => 0]];
    yield 'honeypot name with brackets' => [['honeypot_name' => 'a[b]']];
    yield 'honeypot name of the token' => [['honeypot_name' => '_antispam_token']];
    yield 'limit 0' => [['rate_limit' => ['limit' => 0]]];
    yield 'interval without unit' => [['challenge_rate_limit' => ['interval' => '10']]];
    yield 'negative number of links' => [['content' => ['max_links' => -1]]];
    yield 'empty word' => [['content' => ['forbidden_words' => ['']]]];
    yield 'blank word' => [['content' => ['forbidden_words' => [' ']]]];
    yield 'domain that is not a text' => [['content' => ['disposable_domains' => [true]]]];
    yield 'max_number too large' => [['levels' => ['high' => ['max_number' => 100000001]]]];
  }

  /**
   * @param array<string, mixed> $antispam
   */
  #[DataProvider('invalidAntispamConfigurations')]
  public function testAnInvalidAntispamConfigurationIsRefused(array $antispam): void
  {
    $this->expectException(InvalidConfigurationException::class);

    self::loadExtension(config: ['antispam' => $antispam]);
  }

  /**
   * The theme of the protection is before those of the application, which can replace its blocks.
   */
  public function testTheAntispamThemeIsAdded(): void
  {
    $container = new ContainerBuilder();
    new AustralFormExtension()->prepend($container);
    self::assertSame([], $container->getExtensionConfig('twig'), 'Without Twig: nothing.');

    $container->registerExtension(new class extends Extension {
      public function load(array $configs, ContainerBuilder $container): void
      {
      }

      public function getAlias(): string
      {
        return 'twig';
      }
    });
    $container->loadFromExtension('twig', ['form_themes' => ['form/app.html.twig']]);
    new AustralFormExtension()->prepend($container);

    self::assertSame([['form_themes' => ['@AustralForm/form/antispam.html.twig']], ['form_themes' => ['form/app.html.twig']]], $container->getExtensionConfig('twig'));
  }

  /**
   * The lock of the limits is enabled before the configuration of the application, which can change it.
   */
  public function testTheLockOfFrameworkBundleIsEnabled(): void
  {
    $container = new ContainerBuilder();
    $container->registerExtension(new class extends Extension {
      public function load(array $configs, ContainerBuilder $container): void
      {
      }

      public function getAlias(): string
      {
        return 'framework';
      }
    });
    $container->loadFromExtension('framework', ['lock' => 'redis://redis']);
    new AustralFormExtension()->prepend($container);

    self::assertSame([['lock' => true], ['lock' => 'redis://redis']], $container->getExtensionConfig('framework'));
  }

  public function testTheFormTypeDispatchesTheFieldEvents(): void
  {
    $formType = $this->compiledContainer()->get(AustralFormType::class);

    self::assertInstanceOf(EventDispatcher::class, new \ReflectionProperty(AustralFormType::class, 'dispatcher')->getValue($formType));
  }

  /**
   * Doctrine, the translator, the router, the logger and the clock are optional: without Doctrine, the guesser only
   * applies the "required" rule.
   */
  public function testWithoutTheOptionalServices(): void
  {
    $container = self::loadExtension(false);
    self::makePublic($container);
    $container->compile();

    $guesser = $container->get(DoctrineConstraintGuesser::class);
    self::assertInstanceOf(DoctrineConstraintGuesser::class, $guesser);
    self::assertNull(new \ReflectionProperty(DoctrineConstraintGuesser::class, 'registry')->getValue($guesser));
    self::assertInstanceOf(AntispamTypeExtension::class, $container->get(AntispamTypeExtension::class));
    self::assertInstanceOf(AntispamChallengeController::class, $container->get(AntispamChallengeController::class));
  }

  public function testWithDoctrine(): void
  {
    $guesser = $this->compiledContainer()->get(DoctrineConstraintGuesser::class);

    self::assertInstanceOf(ManagerRegistry::class, new \ReflectionProperty(DoctrineConstraintGuesser::class, 'registry')->getValue($guesser));
  }

  /**
   * @return list<class-string>
   */
  private static function bundleServices(): array
  {
    return [
      DoctrineConstraintGuesser::class,
      AustralFormType::class,
      PhoneType::class,
      PresentationTypeExtension::class,
      FormMapperFactory::class,
      FormHandler::class,
      AntispamOptionsResolver::class,
      AntispamSigner::class,
      AntispamLimiter::class,
      AntispamContentChecker::class,
      ProofOfWorkProvider::class,
      AntispamVerifier::class,
      AntispamTypeExtension::class,
      AntispamChallengeController::class,
    ];
  }

  /**
   * The services that the bundle needs from the application are added as minimal definitions.
   *
   * @param bool                 $optional Also add Doctrine
   * @param array<string, mixed> $config   austral_form
   *
   * @return ContainerBuilder
   */
  private static function loadExtension(bool $optional = true, array $config = []): ContainerBuilder
  {
    $container = new ContainerBuilder();
    $container->setParameter('kernel.secret', 'secret');
    $container->setDefinition('event_dispatcher', new Definition(EventDispatcher::class));
    $container->setDefinition('request_stack', new Definition(RequestStack::class));
    $container->setDefinition('cache.app', new Definition(ArrayAdapter::class));
    $container->setDefinition('lock.factory', new Definition(LockFactory::class, [new Definition(InMemoryStore::class)]));
    if ($optional)
    {
      $container->setDefinition('doctrine', new Definition(ManagerRegistry::class)->setSynthetic(true)->setPublic(true));
    }
    new AustralFormBundle()->build($container);
    new AustralFormExtension()->load([$config], $container);

    return $container;
  }

  /**
   * @param array<string, mixed> $config austral_form
   *
   * @return ContainerBuilder
   */
  private function compiledContainer(array $config = []): ContainerBuilder
  {
    $container = self::loadExtension(config: $config);
    self::makePublic($container);
    $container->compile();
    // The registry is only stored by the guesser: a stub is enough.
    $container->set('doctrine', $this->createStub(ManagerRegistry::class));

    return $container;
  }

  /**
   * @param ContainerBuilder $container
   *
   * @return void
   */
  private static function makePublic(ContainerBuilder $container): void
  {
    foreach ($container->getDefinitions() as $id => $definition)
    {
      if (str_starts_with($id, 'Austral\\FormBundle\\'))
      {
        $definition->setPublic(true);
      }
    }
  }
}
