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

namespace Austral\FormBundle\Tests\Antispam;

use Austral\FormBundle\Antispam\AntispamContentChecker;
use Austral\FormBundle\Tests\Fixtures\AntispamServices;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The controls of the submitted texts, set by the form or the configuration.
 */
final class AntispamContentCheckerTest extends TestCase
{
  /**
   * @return iterable<string, array{array<string, mixed>, array<array-key, mixed>, bool}>
   */
  public static function contents(): iterable
  {
    yield 'links: the maximum' => [['max_links' => 2], ['message' => 'https://a.test and HTTP://b.test'], true];
    yield 'links: too many' => [['max_links' => 2], ['message' => 'https://a.test https://b.test www.c.test'], false];
    yield 'links: in the whole form' => [['max_links' => 1], ['subject' => 'https://a.test', 'items' => [['text' => 'https://b.test']]], false];
    yield 'links: http://www. is one link' => [['max_links' => 1], ['message' => 'https://www.a.test'], true];
    yield 'links: none allowed' => [['max_links' => 0], ['message' => 'www.a.test'], false];
    yield 'links: a text without link' => [['max_links' => 0], ['message' => 'Hello, awww. A http error.'], true];

    $words = ['forbidden_words' => ['casino', 'été', 'free money', 'c++', 'a.b']];
    yield 'words: whatever the case' => [$words, ['message' => 'Best CASINO!'], false];
    yield 'words: accents' => [$words, ['message' => 'Un bel ÉTÉ.'], false];
    yield 'words: several words' => [$words, ['message' => 'Get Free Money now'], false];
    yield 'words: signs' => [$words, ['message' => 'I know C++, well'], false];
    yield 'words: a sign is not a pattern' => [$words, ['message' => 'axb'], true];
    yield 'words: inside a longer word' => [$words, ['message' => 'Casinos, occasino, répété, étés, casino_2'], true];
    yield 'words: before an accented letter' => [$words, ['message' => 'casinoé écasino'], true];
    yield 'words: in a nested text' => [$words, ['items' => [['deep' => ['text' => 'casino']]]], false];
    yield 'words: not the names of the fields' => [$words, ['casino' => 'Hello'], true];

    yield 'words: a long list' => [['forbidden_words' => [...array_map(static fn (int $number): string => "word{$number}", range(1, 1000)), 'casino']], ['message' => 'Best casino'], false];

    $domains = ['disposable_domains' => ['trash.test', 'Été.test']];
    yield 'emails: the domain' => [$domains, ['email' => 'a@trash.test'], false];
    yield 'emails: its case, spaces around' => [$domains, ['email' => ' A@TRASH.Test '], false];
    yield 'emails: a subdomain' => [$domains, ['email' => 'a@eu.mail.trash.test'], false];
    yield 'emails: the final dot' => [$domains, ['email' => 'a@trash.test.'], false];
    yield 'emails: an accented domain' => [$domains, ['email' => 'a@éTÉ.test'], false];
    yield 'emails: another domain with the same end' => [$domains, ['email' => 'a@nottrash.test'], true];
    yield 'emails: the domain as a subdomain' => [$domains, ['email' => 'a@trash.test.example.test'], true];

    yield 'a text that is not UTF-8' => [$words, ['message' => "casino \xff"], false];
    yield 'other values' => [$words, ['number' => 12, 'null' => null, 'boolean' => true], true];
    yield 'no text' => [$words, [], true];
  }

  /**
   * @param array<string, mixed>    $content  Controls of the form
   * @param array<array-key, mixed> $data     Submitted data
   * @param bool                    $accepted
   *
   * @return void
   */
  #[DataProvider('contents')]
  public function testContents(array $content, array $data, bool $accepted): void
  {
    $options = new AntispamServices()->options(['content' => $content]);

    self::assertSame($accepted, new AntispamContentChecker()->isAccepted($data, $options));
  }

  /**
   * Too many levels are refused, not left unread.
   *
   * @return void
   */
  public function testTheDepthIsLimited(): void
  {
    $options = new AntispamServices()->options(['content' => ['max_links' => 0]]);

    self::assertTrue(new AntispamContentChecker()->isAccepted($this->nested(10, 'text'), $options));
    self::assertFalse(new AntispamContentChecker()->isAccepted($this->nested(10, 'https://a.test'), $options));
    self::assertFalse(new AntispamContentChecker()->isAccepted($this->nested(1000, 'text'), $options));
  }

  /**
   * By default, nothing is read.
   *
   * @return void
   */
  public function testNothingIsCheckedByDefault(): void
  {
    self::assertTrue(new AntispamContentChecker()->isAccepted(['message' => "https://a.test casino \xff", 'deep' => $this->nested(1000, 'text')], new AntispamServices()->options()));
  }

  /**
   * @param int    $levels
   * @param string $text
   *
   * @return array<array-key, mixed>
   */
  private function nested(int $levels, string $text): array
  {
    $data = [$text];
    for ($level = 1; $level < $levels; ++$level)
    {
      $data = [$data];
    }

    return $data;
  }
}
