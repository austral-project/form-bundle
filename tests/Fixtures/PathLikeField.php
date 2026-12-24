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

use Austral\FormBundle\Field\TextField;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * Text field of another bundle, with its option and its constraint, without create() (PathField of seo-bundle).
 */
final class PathLikeField extends TextField
{
  /**
   * {@inheritDoc}
   */
  protected function configureOptions(OptionsResolver $resolver): void
  {
    parent::configureOptions($resolver);
    $resolver->setDefaults(['prefix' => '/']);
  }

  /**
   * {@inheritDoc}
   */
  public function getAutoConstraints(): array
  {
    return [new Regex(pattern: '/^[a-z-]+$/', message: 'path')];
  }
}
