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
 * Austral Antispam Content Checker.
 *
 * Reads the submitted texts, at any level of the form: number of links, forbidden words, disposable emails. It does
 * nothing while none of these controls is set.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AntispamContentChecker
{
  /**
   * Levels of nested values read; a submission that has more is refused.
   */
  private const int MAX_DEPTH = 32;

  /**
   * Forbidden words by regular expression, whose size is limited.
   */
  private const int WORDS_BY_PATTERN = 200;

  /**
   * isAccepted
   *
   * @param array<array-key, mixed> $data    Submitted data, without the fields of the protection
   * @param AntispamOptions         $options
   *
   * @return bool
   */
  public function isAccepted(array $data, AntispamOptions $options): bool
  {
    if (null === $options->maxLinks && [] === $options->forbiddenWords && [] === $options->disposableDomains)
    {
      return true;
    }
    $texts = [];
    if (!$this->collect($data, $texts))
    {
      return false;
    }
    $links = 0;
    foreach ($texts as $text)
    {
      $links += (int) preg_match_all('~https?://|\bwww\.~i', (string) preg_replace('~https?://www\.~i', 'http://', $text));
      if ($this->hasForbiddenWord($text, $options->forbiddenWords) || $this->isDisposableEmail($text, $options->disposableDomains))
      {
        return false;
      }
    }

    return null === $options->maxLinks || $links <= $options->maxLinks;
  }

  /**
   * collect
   *
   * @param array<array-key, mixed> $data
   * @param list<string>            $texts
   * @param int                     $depth
   *
   * @return bool false when the data cannot be read: too many levels, or a text that is not UTF-8
   */
  private function collect(array $data, array &$texts, int $depth = 1): bool
  {
    foreach ($data as $value)
    {
      if (\is_array($value))
      {
        if ($depth >= self::MAX_DEPTH || !$this->collect($value, $texts, $depth + 1))
        {
          return false;
        }
      }
      elseif (\is_string($value))
      {
        if (!mb_check_encoding($value, 'UTF-8'))
        {
          return false;
        }
        $texts[] = $value;
      }
    }

    return true;
  }

  /**
   * hasForbiddenWord
   * Whole words only, whatever their case. A text that cannot be read is refused.
   *
   * @param string       $text
   * @param list<string> $words
   *
   * @return bool
   */
  private function hasForbiddenWord(string $text, array $words): bool
  {
    foreach (array_chunk($words, self::WORDS_BY_PATTERN) as $chunk)
    {
      $pattern = implode('|', array_map(static fn (string $word): string => preg_quote(trim($word), '/'), $chunk));
      if (0 !== preg_match('/(?<![\p{L}\p{M}\p{N}_])(?:'.$pattern.')(?![\p{L}\p{M}\p{N}_])/iu', $text))
      {
        return true;
      }
    }

    return false;
  }

  /**
   * isDisposableEmail
   * The text is an email of one of the domains, or of one of their subdomains. A text that cannot be read is refused.
   *
   * @param string       $text
   * @param list<string> $domains
   *
   * @return bool
   */
  private function isDisposableEmail(string $text, array $domains): bool
  {
    if ([] === $domains || 0 === ($found = preg_match('/\A[^\s@]++@([^\s@]++)\z/u', trim($text), $matches)))
    {
      return false;
    }
    if (false === $found)
    {
      return true;
    }
    $domain = '.'.mb_strtolower(rtrim($matches[1], '.'));

    return array_any($domains, static fn (string $disposable): bool => str_ends_with($domain, '.'.mb_strtolower(trim($disposable))));
  }
}
