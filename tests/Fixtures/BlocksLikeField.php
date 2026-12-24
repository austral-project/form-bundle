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
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Count;

/**
 * Collection of another bundle, with its option and its constraint, without create() (ContentBlockField).
 */
final class BlocksLikeField extends CollectionEmbedField
{
  /**
   * {@inheritDoc}
   */
  protected function configureOptions(OptionsResolver $resolver): void
  {
    parent::configureOptions($resolver);
    $resolver->setDefaults(['area' => 'main']);
  }

  /**
   * {@inheritDoc}
   */
  public function getAutoConstraints(): array
  {
    return [new Count(max: 1, maxMessage: 'blocks')];
  }
}
