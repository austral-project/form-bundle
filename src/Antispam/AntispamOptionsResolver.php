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

use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Antispam Options Resolver.
 *
 * Turns the option "antispam" of a form into its AntispamOptions. The option is false (no protection), true (the default
 * level), a level, or an array: the key "level" and any key of the level and of the settings of austral_form.antispam.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AntispamOptionsResolver
{
  /**
   * Greatest value of "max_number": more would keep the browser of the visitor busy for minutes.
   */
  public const int MAX_NUMBER_LIMIT = 100000000;

  /**
   * AntispamOptionsResolver constructor
   *
   * @param bool                                $enabled      False: no form is protected, whatever its option
   * @param string                              $defaultLevel Level of the option true
   * @param array<string, array<string, mixed>> $levels       Layers and max_number by level
   * @param array<string, mixed>                $settings     Default settings of the layers
   */
  public function __construct(
    private readonly bool $enabled,
    private readonly string $defaultLevel,
    private readonly array $levels,
    private readonly array $settings,
  ) {
  }

  /**
   * isInterval
   * A positive duration that symfony/rate-limiter understands ("10 minutes").
   *
   * @param mixed $interval
   *
   * @return bool
   */
  public static function isInterval(mixed $interval): bool
  {
    return \is_string($interval) && strtotime('+'.$interval, 0) > 0;
  }

  /**
   * isHoneypotName
   * Letters, digits, "_" and "-", and not a field of the protection.
   *
   * @param mixed $name
   *
   * @return bool
   */
  public static function isHoneypotName(mixed $name): bool
  {
    return \is_string($name)
      && 1 === preg_match('/^[a-zA-Z_][a-zA-Z0-9_-]*$/D', $name)
      && !\in_array($name, [AntispamOptions::TOKEN_FIELD, AntispamOptions::SOLUTION_FIELD], true);
  }

  /**
   * resolve
   * An option that is not valid is refused also when the protection is disabled.
   *
   * @param bool|string|array<array-key, mixed> $value
   *
   * @return AntispamOptions|null null when the form is not protected
   *
   * @throws InvalidOptionsException
   */
  public function resolve(bool|string|array $value): ?AntispamOptions
  {
    if (false === $value)
    {
      return null;
    }
    $value = match (true)
    {
      true === $value => [],
      \is_string($value) => ['level' => $value],
      default => $value,
    };
    $level = $value['level'] ?? $this->defaultLevel;
    unset($value['level']);
    if (!\is_string($level) || !isset($this->levels[$level]))
    {
      throw new InvalidOptionsException(\sprintf('The level of the option "antispam" must be one of "%s".', implode('", "', array_keys($this->levels))));
    }

    $options = $this->resolver($level)->resolve($value);
    if ($options['delay'] && $options['min_delay'] >= $options['token_ttl'])
    {
      throw new InvalidOptionsException('The option "antispam" is not valid: "min_delay" must be less than "token_ttl".');
    }

    $rateLimit = $this->rateLimit($options['rate_limit']);

    return !$this->enabled ? null : new AntispamOptions(
      display: $options['display'],
      honeypotName: $options['honeypot'] ? $options['honeypot_name'] : null,
      minDelay: $options['delay'] ? $options['min_delay'] : 0,
      tokenTtl: $options['token_ttl'],
      rateLimit: $rateLimit,
      challenge: $options['challenge'],
      maxNumber: $options['max_number'],
      challengeTtl: $options['challenge_ttl'],
      maxLinks: $options['content']['max_links'],
      forbiddenWords: array_values($options['content']['forbidden_words']),
      disposableDomains: array_values($options['content']['disposable_domains']),
    );
  }

  /**
   * resolver
   *
   * @param string $level
   *
   * @return OptionsResolver
   */
  private function resolver(string $level): OptionsResolver
  {
    $positive = static fn (int $value): bool => $value > 0;

    return new OptionsResolver()
      // The level only turns the rate limit on or off, its values are those of the settings (rateLimit())
      ->setDefaults(array_replace($this->settings, $this->levels[$level]))
      ->setAllowedTypes('honeypot', 'bool')
      ->setAllowedTypes('delay', 'bool')
      ->setAllowedTypes('rate_limit', ['bool', 'array'])
      ->setAllowedTypes('challenge', 'bool')
      ->setAllowedTypes('max_number', 'int')
      ->setAllowedValues('max_number', static fn (int $value): bool => $value > 0 && $value <= self::MAX_NUMBER_LIMIT)
      ->setAllowedValues('display', AntispamOptions::DISPLAYS)
      ->setAllowedTypes('min_delay', 'int')
      ->setAllowedValues('min_delay', static fn (int $value): bool => $value >= 0)
      ->setAllowedTypes('token_ttl', 'int')
      ->setAllowedValues('token_ttl', $positive)
      ->setAllowedTypes('challenge_ttl', 'int')
      ->setAllowedValues('challenge_ttl', $positive)
      ->setAllowedTypes('honeypot_name', 'string')
      ->setAllowedValues('honeypot_name', self::isHoneypotName(...))
      ->setAllowedTypes('content', 'array')
      ->setNormalizer('content', fn (Options $options, array $content): array => $this->content($content));
  }

  /**
   * rateLimit
   *
   * @param bool|array<array-key, mixed> $rateLimit true: the default limit, an array: over the default limit
   *
   * @return array{limit: int, interval: string}|null
   */
  private function rateLimit(bool|array $rateLimit): ?array
  {
    if (false === $rateLimit)
    {
      return null;
    }
    /** @var array{limit: int, interval: string} $resolved */
    $resolved = new OptionsResolver()
      ->setDefaults($this->settings['rate_limit'])
      ->setAllowedTypes('limit', 'int')
      ->setAllowedValues('limit', static fn (int $value): bool => $value > 0)
      ->setAllowedValues('interval', self::isInterval(...))
      ->resolve(true === $rateLimit ? [] : $rateLimit);

    return $resolved;
  }

  /**
   * content
   *
   * @param array<array-key, mixed> $content over the default controls
   *
   * @return array<string, mixed>
   */
  private function content(array $content): array
  {
    $texts = static fn (array $values): bool => array_all($values, static fn (string $value): bool => '' !== trim($value) && mb_check_encoding($value, 'UTF-8'));

    return new OptionsResolver()
      ->setDefaults($this->settings['content'])
      ->setAllowedTypes('max_links', ['null', 'int'])
      ->setAllowedValues('max_links', static fn (?int $value): bool => null === $value || $value >= 0)
      ->setAllowedTypes('forbidden_words', 'string[]')
      ->setAllowedValues('forbidden_words', $texts)
      ->setAllowedTypes('disposable_domains', 'string[]')
      ->setAllowedValues('disposable_domains', $texts)
      ->resolve($content);
  }
}
