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

use Austral\FormBundle\Antispam\AntispamOptions;
use Austral\FormBundle\Antispam\AntispamOptionsResolver;
use Psr\Log\LogLevel;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * Austral Form Configuration.
 *
 * austral_form:
 *   antispam: default values of the protection of the forms, used by the forms whose option "antispam" is not false.
 *             Every key from "display" to "content", and the keys of a level, can be changed for one form in the array
 *             of its option.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class Configuration implements ConfigurationInterface
{
  public const array LOG_LEVELS = [LogLevel::DEBUG, LogLevel::INFO, LogLevel::NOTICE, LogLevel::WARNING, LogLevel::ERROR, LogLevel::CRITICAL, LogLevel::ALERT, LogLevel::EMERGENCY];

  /**
   * {@inheritDoc}
   */
  public function getConfigTreeBuilder(): TreeBuilder
  {
    $treeBuilder = new TreeBuilder('austral_form');
    $treeBuilder->getRootNode()
      ->addDefaultsIfNotSet()
      ->children()
        ->arrayNode('antispam')
          ->addDefaultsIfNotSet()
          ->children()
            ->booleanNode('enabled')->defaultTrue()->info('false: no form is protected, whatever its option (tests)')->end()
            ->scalarNode('secret')->defaultNull()->info('Signs the tokens and the challenges; null: kernel.secret')->end()
            ->scalarNode('cache_pool')->cannotBeEmpty()->defaultValue('cache.app')->info('Pool of the limits and of the used challenges; shared between the servers when there are several')->end()
            ->scalarNode('provider')->defaultNull()->info('Id of a service AntispamProviderInterface (Turnstile...); null: the proof of work of the bundle')->end()
            ->enumNode('default_level')->values(AntispamOptions::LEVELS)->defaultValue('medium')->info('Level of a form whose option "antispam" is true')->end()
            ->enumNode('log_level')->values(self::LOG_LEVELS)->defaultValue(LogLevel::NOTICE)->info('Level of the refused submissions in the channel austral_antispam')->end()
            ->append($this->rateLimitNode('challenge_rate_limit', 30, '1 minute', 'Challenges given to an IP, all forms together'))
            ->enumNode('display')->values(AntispamOptions::DISPLAYS)->defaultValue(AntispamOptions::DISPLAY_INVISIBLE)->info('Display of the challenge')->end()
            ->integerNode('min_delay')->min(0)->defaultValue(3)->info('Seconds between the display of the form and its submission')->end()
            ->integerNode('token_ttl')->min(1)->defaultValue(43200)->info('Seconds during which a displayed form can be submitted')->end()
            ->integerNode('challenge_ttl')->min(1)->defaultValue(600)->info('Seconds during which a challenge can be used, once')->end()
            ->scalarNode('honeypot_name')
              ->cannotBeEmpty()
              ->defaultValue('website_url')
              ->info('Name of the honeypot; it cannot be the name of a field of the form')
              ->validate()
                ->ifTrue(static fn (mixed $name): bool => !AntispamOptionsResolver::isHoneypotName($name))
                ->thenInvalid('The name of the honeypot has letters, digits, "_" and "-" only, and is not a field of the protection: %s.')
              ->end()
            ->end()
            ->append($this->rateLimitNode('rate_limit', 10, '10 minutes', 'Submissions of an IP, by form'))
            ->arrayNode('content')
              ->info('Controls of the submitted texts, none by default')
              ->addDefaultsIfNotSet()
              ->children()
                ->integerNode('max_links')->min(0)->defaultNull()->info('Links in the whole form; null: no limit')->end()
              ->end()
              ->append($this->textsNode('forbidden_words', 'Whole words, whatever their case'))
              ->append($this->textsNode('disposable_domains', 'Domains of emails refused, with their subdomains'))
            ->end()
            ->arrayNode('levels')
              ->info('Layers of each level')
              ->addDefaultsIfNotSet()
              ->append($this->levelNode('low', false, 500000))
              ->append($this->levelNode('medium', true, 500000))
              ->append($this->levelNode('high', true, 1500000))
            ->end()
          ->end()
          ->validate()
            ->ifTrue(static fn (array $antispam): bool => $antispam['min_delay'] >= $antispam['token_ttl'])
            ->thenInvalid('"austral_form.antispam.min_delay" must be less than "token_ttl".')
          ->end()
        ->end()
      ->end();

    return $treeBuilder;
  }

  /**
   * rateLimitNode
   *
   * @param string $name
   * @param int    $limit
   * @param string $interval
   * @param string $info
   *
   * @return ArrayNodeDefinition
   */
  private function rateLimitNode(string $name, int $limit, string $interval, string $info): ArrayNodeDefinition
  {
    $node = new TreeBuilder($name)->getRootNode();
    $node
      ->info($info)
      ->addDefaultsIfNotSet()
      ->children()
        ->integerNode('limit')->min(1)->defaultValue($limit)->end()
        ->scalarNode('interval')
          ->defaultValue($interval)
          ->validate()
            ->ifTrue(static fn (mixed $value): bool => !AntispamOptionsResolver::isInterval($value))
            ->thenInvalid('Not a duration such as "10 minutes": %s.')
          ->end()
        ->end()
      ->end();

    return $node;
  }

  /**
   * textsNode
   *
   * @param string $name
   * @param string $info
   *
   * @return ArrayNodeDefinition
   */
  private function textsNode(string $name, string $info): ArrayNodeDefinition
  {
    $node = new TreeBuilder($name)->getRootNode();
    $node
      ->info($info)
      ->scalarPrototype()
        ->validate()
          ->ifTrue(static fn (mixed $value): bool => (!\is_string($value) && !\is_int($value)) || '' === trim((string) $value) || !mb_check_encoding((string) $value, 'UTF-8'))
          ->thenInvalid('Not a text: %s.')
        ->end()
        // YAML reads 404 as a number
        ->validate()
          ->always(static fn (string|int $value): string => trim((string) $value))
        ->end()
      ->end();

    return $node;
  }

  /**
   * levelNode
   *
   * @param string $name
   * @param bool   $challenge
   * @param int    $maxNumber
   *
   * @return ArrayNodeDefinition
   */
  private function levelNode(string $name, bool $challenge, int $maxNumber): ArrayNodeDefinition
  {
    $node = new TreeBuilder($name)->getRootNode();
    $node
      ->addDefaultsIfNotSet()
      ->children()
        ->booleanNode('honeypot')->defaultTrue()->end()
        ->booleanNode('delay')->defaultTrue()->end()
        ->booleanNode('rate_limit')->defaultTrue()->end()
        ->booleanNode('challenge')->defaultValue($challenge)->info('Solution of the provider, needs JavaScript')->end()
        ->integerNode('max_number')->min(1)->max(AntispamOptionsResolver::MAX_NUMBER_LIMIT)->defaultValue($maxNumber)->info('Greatest number to find: the time of the proof of work')->end()
      ->end();

    return $node;
  }
}
