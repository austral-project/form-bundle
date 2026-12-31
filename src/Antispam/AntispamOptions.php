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
 * Austral Antispam Options.
 *
 * The protection of one form: its option "antispam" completed by the configuration (AntispamOptionsResolver).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class AntispamOptions
{
  /**
   * Names of the fields of the protection in the submitted data, next to the honeypot.
   */
  public const string TOKEN_FIELD = '_antispam_token';
  public const string SOLUTION_FIELD = '_antispam_solution';

  public const array LEVELS = ['low', 'medium', 'high'];

  public const string DISPLAY_INVISIBLE = 'invisible';
  public const string DISPLAY_CHECKBOX = 'checkbox';
  public const array DISPLAYS = [self::DISPLAY_INVISIBLE, self::DISPLAY_CHECKBOX];

  /**
   * AntispamOptions constructor
   *
   * @param string                                   $display           One of DISPLAYS
   * @param string|null                              $honeypotName      Null: no honeypot
   * @param int                                      $minDelay          Seconds between the display and the submission, 0: no delay
   * @param int                                      $tokenTtl          Seconds during which the form can be submitted
   * @param array{limit: int, interval: string}|null $rateLimit         Submissions by IP, null: no limit
   * @param bool                                     $challenge         The provider checks a solution (proof of work by default)
   * @param int                                      $maxNumber         Greatest number to find in the proof of work
   * @param int                                      $challengeTtl      Seconds during which a challenge can be solved and sent
   * @param int|null                                 $maxLinks          Links allowed in the submitted texts, null: no limit
   * @param list<string>                             $forbiddenWords
   * @param list<string>                             $disposableDomains Domains refused in the submitted emails
   */
  public function __construct(
    public string $display,
    public ?string $honeypotName,
    public int $minDelay,
    public int $tokenTtl,
    public ?array $rateLimit,
    public bool $challenge,
    public int $maxNumber,
    public int $challengeTtl,
    public ?int $maxLinks,
    public array $forbiddenWords,
    public array $disposableDomains,
  ) {
  }

  /**
   * getFieldNames
   * The keys added to the submitted data by the protection: they never reach the form.
   *
   * @return list<string>
   */
  public function getFieldNames(): array
  {
    return array_values(array_filter([
      self::TOKEN_FIELD,
      $this->challenge ? self::SOLUTION_FIELD : null,
      $this->honeypotName,
    ], static fn (?string $name): bool => null !== $name));
  }
}
