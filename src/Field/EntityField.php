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

use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Entity Field.
 *
 * EntityType shown as a select (Choices.js). With allow.create and allow.edit (true by default), the admin can open
 * the form of the module of the entity in a modal, to create an object (added and selected in the select) or to edit
 * a selected one. "admin_module" is the key of this module when it cannot be found from the entity class.
 * "create_url" and "edit_url" are filled by the admin when the field is built, not by the developer: "edit_url"
 * contains the token __id__, replaced by the script with the value of the selected option. Without URL, when the
 * allow option is false, or when the field is expanded (form_options.expanded: no select), nothing is added to the
 * field.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EntityField extends AbstractSelectField
{
  /**
   * @var class-string|null
   */
  protected ?string $symfonyType = EntityType::class;

  /**
   * @param string               $name
   * @param class-string         $entityClass
   * @param array<string, mixed> $options
   */
  public function __construct(string $name, string $entityClass, array $options = [])
  {
    parent::__construct($name, ['entity_class' => $entityClass] + $options);
  }

  /**
   * @param string               $name
   * @param class-string         $entityClass
   * @param array<string, mixed> $options
   *
   * @return self
   */
  public static function create(string $name, string $entityClass, array $options = []): self
  {
    return new self($name, $entityClass, $options);
  }

  /**
   * The entity class is the option "entity_class" ("class" is the CSS class of the field, as on every field).
   *
   * {@inheritdoc}
   */
  protected function configureOptions(OptionsResolver $resolver): void
  {
    parent::configureOptions($resolver);
    $resolver->setRequired('entity_class');
    $resolver->setAllowedTypes('entity_class', 'string');
    $resolver->setDefaults([
      'query_builder' => null,
      'choice_label' => null,
      'admin_module' => null,
      'create_url' => null,
      'edit_url' => null,
    ]);
    $resolver->setAllowedTypes('query_builder', ['null', 'callable', 'Doctrine\ORM\QueryBuilder'])
      ->setAllowedTypes('choice_label', ['null', 'string', 'callable'])
      ->setAllowedTypes('admin_module', ['null', 'string'])
      ->setAllowedTypes('create_url', ['null', 'string'])
      ->setAllowedTypes('edit_url', ['null', 'string']);

    $resolver->setOptions('allow', static function (OptionsResolver $allow): void {
      $allow->setDefaults(['create' => true, 'edit' => true])
        ->setAllowedTypes('create', 'bool')
        ->setAllowedTypes('edit', 'bool');
    });
  }

  /**
   * @return class-string
   */
  public function getEntityClass(): string
  {
    return $this->options['entity_class'];
  }

  /**
   * @return bool
   */
  public function isCreateEnabled(): bool
  {
    return $this->options['allow']['create'];
  }

  /**
   * @return bool
   */
  public function isEditEnabled(): bool
  {
    return $this->options['allow']['edit'];
  }

  /**
   * Key of the admin module of the entity, when it cannot be found from the entity class.
   *
   * @return string|null
   */
  public function getAdminModule(): ?string
  {
    return $this->options['admin_module'];
  }

  /**
   * URL of the create form in a modal, null when allow.create is false or when the field is expanded.
   *
   * @return string|null
   */
  public function getCreateUrl(): ?string
  {
    return $this->isCreateEnabled() && !$this->isExpanded() ? $this->options['create_url'] : null;
  }

  /**
   * URL of the edit form in a modal (token __id__ for the value of the selected option), null when allow.edit is
   * false or when the field is expanded.
   *
   * @return string|null
   */
  public function getEditUrl(): ?string
  {
    return $this->isEditEnabled() && !$this->isExpanded() ? $this->options['edit_url'] : null;
  }

  /**
   * {@inheritdoc}
   */
  public function getSymfonyOptions(): array
  {
    $options = parent::getSymfonyOptions();
    $options += ['class' => $this->options['entity_class']];
    foreach (['query_builder', 'choice_label'] as $key)
    {
      if (null !== $this->options[$key])
      {
        $options += [$key => $this->options[$key]];
      }
    }
    if (null !== ($createUrl = $this->getCreateUrl()))
    {
      $options['attr']['data-entity-create'] = $createUrl;
    }
    if (null !== ($editUrl = $this->getEditUrl()))
    {
      $options['attr']['data-entity-edit'] = $editUrl;
    }

    return $options;
  }

  /**
   * {@inheritdoc}
   */
  protected function getWidget(): array
  {
    return parent::getWidget() + [
      'create_url' => $this->getCreateUrl(),
      'edit_url' => $this->getEditUrl(),
    ];
  }

  /**
   * isExpanded
   * The field is shown as checkboxes or radio buttons (form_options.expanded), not as a select: same condition as
   * the attribute data-select.
   *
   * @return bool
   */
  private function isExpanded(): bool
  {
    return true === ($this->options['form_options']['expanded'] ?? false);
  }
}
