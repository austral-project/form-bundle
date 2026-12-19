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

namespace Austral\FormBundle\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;

/**
 * Austral Phone Type.
 *
 * The input of PhoneField: a TelType (input "tel"). On a view with a presentation (form.vars.austral), it completes
 * form.vars.austral.widget with what links the input to its hidden fields in the browser:
 *  - key: the id of the input, common to the three inputs (data-phone, data-phone-full, data-phone-country of the
 *    phone script of design-bundle);
 *  - full_id / country_id: the ids of the hidden fields (siblings of the input: the id of their parent then their
 *    name, as Symfony builds them), null without hidden field.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends AbstractType<mixed>
 */
final class PhoneType extends AbstractType
{
  /**
   * Block prefix of the input (block austral_phone_widget of a theme, tel_widget otherwise).
   */
  public const string BLOCK_PREFIX = 'austral_phone';

  /**
   * {@inheritdoc}
   */
  public function getParent(): string
  {
    return TelType::class;
  }

  /**
   * {@inheritdoc}
   */
  public function getBlockPrefix(): string
  {
    return self::BLOCK_PREFIX;
  }

  /**
   * After the presentation type extension (buildView): the key and the ids of the hidden fields in the widget.
   *
   * {@inheritdoc}
   */
  public function finishView(FormView $view, FormInterface $form, array $options): void
  {
    if (!\is_array($view->vars['austral'] ?? null))
    {
      return;
    }
    $id = (string) $view->vars['id'];
    $name = (string) $view->vars['name'];
    // Symfony: id of the parent, "_" and the name (the name alone at the root): the hidden fields share the prefix
    $prefix = str_ends_with($id, $name) ? substr($id, 0, \strlen($id) - \strlen($name)) : $id.'_';
    $widget = \is_array($view->vars['austral']['widget'] ?? null) ? $view->vars['austral']['widget'] : [];
    $fullField = \is_string($widget['full_field'] ?? null) ? $widget['full_field'] : null;
    $countryField = \is_string($widget['country_field'] ?? null) ? $widget['country_field'] : null;

    $view->vars['austral']['widget'] = array_replace($widget, [
      'key' => $id,
      'full_id' => null !== $fullField ? $prefix.$fullField : null,
      'country_id' => null !== $countryField ? $prefix.$countryField : null,
    ]);
  }
}
