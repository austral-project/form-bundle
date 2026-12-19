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

/**
 * Data class of the integration tests of the phone field: the number typed, the international number and the country.
 */
class Contact
{
  public ?string $phone = null;

  public ?string $phoneFull = null;

  public ?string $phoneCountry = null;

  /**
   * @var array<string, string|null>
   */
  public array $data = [];
}
