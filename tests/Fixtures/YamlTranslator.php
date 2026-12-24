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

namespace Austral\FormBundle\Tests\Fixtures;

use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Contracts\Translation\TranslatorTrait;

/**
 * Translator reading the files of translations/ in one language: the parameters and the plurals are those of Symfony
 * (TranslatorTrait), without symfony/translation, which the bundle does not require.
 */
final class YamlTranslator implements TranslatorInterface
{
  use TranslatorTrait {
    trans as private transMessage;
  }

  /**
   * constructor
   *
   * @param string $language
   */
  public function __construct(string $language)
  {
    $this->setLocale($language);
  }

  /**
   * trans
   * The message of the key in translations/<domain>.<locale>.yaml of the bundle, the key itself when it is not there.
   *
   * @param string|null             $id
   * @param array<array-key, mixed> $parameters
   * @param string|null             $domain
   * @param string|null             $locale
   *
   * @return string
   */
  public function trans(?string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
  {
    $file = \dirname(__DIR__, 2)."/translations/{$domain}.{$this->getLocale()}.yaml";
    $message = is_file($file) ? Yaml::parseFile($file) : null;
    foreach (explode('.', (string) $id) as $key)
    {
      $message = \is_array($message) ? $message[$key] ?? null : null;
    }

    return $this->transMessage(\is_string($message) ? $message : $id, $parameters, $domain, $locale);
  }
}
