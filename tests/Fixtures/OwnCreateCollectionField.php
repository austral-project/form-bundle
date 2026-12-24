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

use Austral\FormBundle\Field\CollectionEmbedField;

/**
 * Collection that declares its own create(): self, as the fields of the applications do.
 */
final class OwnCreateCollectionField extends CollectionEmbedField
{
  /**
   * create
   *
   * @param string               $name
   * @param array<string, mixed> $options
   *
   * @return self
   */
  public static function create(string $name, array $options = []): self
  {
    return new self($name, ['required' => true] + $options);
  }
}
