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

namespace Austral\FormBundle\Field;

use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Wysiwyg Field.
 *
 * Textarea enhanced by the editor of the admin: "wysiwyg_options" is its configuration (camelCase, as the
 * editor names it), given as JSON in data-wysiwyg-options. "tagStyles" lists the CSS properties allowed per tag,
 * added to the defaults of the editor (e.g. 'tagStyles' => ['p|div' => 'background-color']).
 *
 * "variables" lists the variables the editor can insert as %key% (button of the toolbar of design-bundle): a list
 * of ['key' => ..., 'label' => ..., 'group' => ...] (label: the key by default, group: none by default), false for
 * no variables, or null (default) to accept the variables given by the bundles (setVariables(), e.g. from a
 * listener of austral.form.field.build). Only the keys, labels and groups are given to the page, never a value.
 *
 * "linkSelector" (false by default) adds the button "Internal link" to the toolbar of design-bundle: it asks the
 * component that offers the links to choose (e.g. the selector of the internal links of content-block-bundle) for a
 * link, inserted in the text.
 *
 * "buttonLink" (false by default) adds the button "Button" to the toolbar of design-bundle, true or the URL of an
 * inserted button (a variable: '%url%'): a link becomes a button, written <a href="..." data-button="">, drawn by the page
 * or the email that shows the text.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class WysiwygField extends Field
{
  /**
   * @var string Characters allowed in the key of a variable (between the % of the text)
   */
  public const string VARIABLE_KEY_PATTERN = '/^[A-Za-z0-9_.-]+$/';

  /**
   * @var class-string|null
   */
  protected ?string $symfonyType = TextareaType::class;

  /**
   * @param string               $name
   * @param array<string, mixed> $options
   *
   * @return self
   */
  public static function create(string $name, array $options = []): self
  {
    return new self($name, $options);
  }

  /**
   * {@inheritdoc}
   */
  protected function configureOptions(OptionsResolver $resolver): void
  {
    parent::configureOptions($resolver);
    $resolver->setOptions('wysiwyg_options', static function (OptionsResolver $wysiwyg): void {
      $wysiwyg->setDefaults([
        'minHeight' => 250,
        'toolbar' => [
          ['actions', ['undo', 'redo']],
          ['style', ['bold', 'italic', 'underline', 'clear', 'strikethrough', 'superscript', 'subscript']],
          ['para', ['ul', 'ol', 'paragraph', 'hr']],
          ['links', ['austral-links']],
          ['options', ['codeview', 'fullscreen']],
        ],
        'popover' => [
          'link' => ['austral-links', 'unlink'],
        ],
        'autoLink' => true,
        'icons' => [
          'undo' => 'austral-picto-corner-rearward',
          'redo' => 'austral-picto-corner-forward',
          'italic' => 'austral-picto-italic',
          'bold' => 'austral-picto-bold',
          'link' => 'austral-picto-link',
          'unlink' => 'austral-picto-link-2',
          'underline' => 'austral-picto-underline',
          'strikethrough' => 'austral-picto-strike',
          'superscript' => 'austral-picto-superior',
          'orderedlist' => 'austral-picto-list-ol',
          'unorderedlist' => 'austral-picto-list-ul',
          'minus' => 'austral-picto-minus',
          'code' => 'austral-picto-code',
          'arrowsAlt' => 'austral-picto-maximize',
          'alignLeft' => 'austral-picto-align-left',
          'alignRight' => 'austral-picto-align-right',
          'alignJustify' => 'austral-picto-align-justify',
          'alignCenter' => 'austral-picto-align-center',
          'outdent' => 'austral-picto-indent-less',
          'indent' => 'austral-picto-indent-more',
        ],
        'tagStyles' => [],
        'variables' => null,
        'linkSelector' => false,
        'buttonLink' => false,
      ])
        ->setAllowedTypes('minHeight', ['null', 'int'])
        ->setAllowedTypes('toolbar', 'array')
        ->setAllowedTypes('popover', 'array')
        ->setAllowedTypes('autoLink', 'bool')
        ->setAllowedTypes('icons', 'array')
        ->setAllowedTypes('tagStyles', 'array')
        ->setAllowedTypes('linkSelector', 'bool')
        ->setAllowedTypes('buttonLink', ['bool', 'string'])
        ->setAllowedTypes('variables', ['null', 'bool', 'array'])
        ->setNormalizer('variables', static function (Options $options, mixed $variables): array|false|null {
          if (true === $variables)
          {
            throw new InvalidOptionsException('The option "variables" of the Wysiwyg field must be a list, false or null.');
          }
          if (!\is_array($variables))
          {
            return $variables;
          }
          $normalized = [];
          foreach ($variables as $variable)
          {
            $key = \is_array($variable) ? ($variable['key'] ?? null) : null;
            if (!\is_string($key) || 1 !== preg_match(self::VARIABLE_KEY_PATTERN, $key))
            {
              throw new InvalidOptionsException('Each variable of the Wysiwyg field needs a "key" made of letters, digits, ".", "_" or "-".');
            }
            $label = $variable['label'] ?? $key;
            $group = $variable['group'] ?? null;
            $normalized[] = [
              'key' => $key,
              'label' => \is_scalar($label) ? (string) $label : $key,
              'group' => \is_scalar($group) ? (string) $group : null,
            ];
          }

          return $normalized;
        });
    });
  }

  /**
   * acceptsVariables
   * Whether the field takes the variables given by the bundles: true while "variables" is null.
   *
   * @return bool
   */
  public function acceptsVariables(): bool
  {
    return null === $this->options['wysiwyg_options']['variables'];
  }

  /**
   * setVariables
   * Sets the variables of the editor, the other options of the editor being kept.
   *
   * @param array<int, array{key: string, label?: string, group?: string|null}>|false|null $variables
   *
   * @return $this
   */
  public function setVariables(array|false|null $variables): static
  {
    $wysiwygOptions = $this->options['wysiwyg_options'];
    $wysiwygOptions['variables'] = $variables;

    return $this->setOptions(['wysiwyg_options' => $wysiwygOptions]);
  }

  /**
   * {@inheritdoc}
   */
  public function getSymfonyOptions(): array
  {
    $options = parent::getSymfonyOptions();
    $options['attr']['data-wysiwyg'] = true;
    $wysiwygOptions = $this->options['wysiwyg_options'];
    // An empty PHP array is a JSON list ([]): without tagStyles, the editor keeps its defaults.
    if ([] === $wysiwygOptions['tagStyles'])
    {
      unset($wysiwygOptions['tagStyles']);
    }
    // No list of variables (null, false or empty): no button in the editor.
    if (!\is_array($wysiwygOptions['variables']) || [] === $wysiwygOptions['variables'])
    {
      unset($wysiwygOptions['variables']);
    }
    // Without the link selector: no button in the editor.
    if (!$wysiwygOptions['linkSelector'])
    {
      unset($wysiwygOptions['linkSelector']);
    }
    // Without URL (false or empty): no button "button" in the editor.
    if (!$wysiwygOptions['buttonLink'])
    {
      unset($wysiwygOptions['buttonLink']);
    }
    $options['attr']['data-wysiwyg-options'] = json_encode($wysiwygOptions, \JSON_THROW_ON_ERROR);

    return $options;
  }
}
