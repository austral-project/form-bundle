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

namespace Austral\FormBundle\Mapper;

use Austral\Contracts\Action\Action;
use Austral\FormBundle\Field\CollectionEmbedField;
use Austral\FormBundle\Field\Field;
use Austral\FormBundle\Layout\Fieldset;
use Austral\FormBundle\Layout\Group;
use Austral\FormBundle\Layout\LayoutNode;
use Austral\FormBundle\Layout\Modal;
use Random\RandomException;

/**
 * Austral Form Mapper.
 *
 * Definition of one form: its fields (a single index by name), its layout and its actions (links and buttons of
 * the page of the form, rendered by the application). A FormMapper is not a service:
 * create one per form (FormMapperFactory).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FormMapper
{
  /**
   * Fieldset that receives the fields added directly to the mapper.
   */
  public const string DEFAULT_FIELDSET = 'default';

  /**
   * Fieldset of development (addDevFieldset()), always rendered first among the root nodes.
   */
  public const string DEV_FIELDSET = 'devConfig';

  /**
   * Translation domain of a form whose mapper has none and which is not inside another form.
   */
  public const string DEFAULT_TRANSLATION_DOMAIN = 'form';

  /**
   * @var array<string, Field>
   */
  private array $fields = [];

  /**
   * Root nodes by id.
   *
   * @var array<string, LayoutNode>
   */
  private array $nodes = [];

  /**
   * Null: the domain of the parent form (an entry of a collection), "form" for a form of its own.
   *
   * @var string|null
   */
  private ?string $translationDomain = null;

  /**
   * @var list<string>|null
   */
  private ?array $validationGroups = null;

  /**
   * @var bool
   */
  private bool $html5Validate = false;

  /**
   * The default fieldset (fields added directly to the mapper) is rendered as a fieldset; false: its rows only, without
   * the frame of a fieldset (a sub-form whose fields are not presented in a section of their own).
   *
   * @var bool
   */
  private bool $defaultFieldsetWrapped = true;

  /**
   * Attributes of the <form> (root view), e.g. the data-reload-trigger of design-bundle ('data-reload-trigger' => false
   * removes it).
   *
   * @var array<string, mixed>
   */
  private array $attr = [];

  /**
   * Option "antispam" of the form (AntispamTypeExtension), used by the root form only.
   *
   * @var bool|string|array<string, mixed>
   */
  private bool|string|array $antispam = false;

  /**
   * Actions of the form (links and buttons of the page of the form), by name.
   *
   * @var array<string, array{action: Action, position: int}>
   */
  private array $actions = [];

  /**
   * @param string            $name      Name of the form (prefix of the HTML names)
   * @param class-string|null $dataClass Defaults to the class of $data
   * @param object|null       $data
   */
  public function __construct(
    private string $name = 'form',
    private ?string $dataClass = null,
    private ?object $data = null,
  ) {
    $this->dataClass ??= $data ? $data::class : null;
  }

  /**
   * @return string
   */
  public function getName(): string
  {
    return $this->name;
  }

  /**
   * @param string $name
   *
   * @return $this
   */
  public function setName(string $name): self
  {
    $this->name = $name;

    return $this;
  }

  /**
   * @return class-string|null
   */
  public function getDataClass(): ?string
  {
    return $this->dataClass;
  }

  /**
   * @param class-string|null $dataClass
   *
   * @return $this
   */
  public function setDataClass(?string $dataClass): self
  {
    $this->dataClass = $dataClass;

    return $this;
  }

  /**
   * @return object|null
   */
  public function getObject(): ?object
  {
    return $this->data;
  }

  /**
   * @param object|null $data
   *
   * @return $this
   */
  public function setObject(?object $data): self
  {
    $this->data = $data;
    if ($data && null === $this->dataClass)
    {
      $this->dataClass = $data::class;
    }

    return $this;
  }

  /**
   * getTranslationDomain
   * The domain given by setTranslationDomain(), else DEFAULT_TRANSLATION_DOMAIN.
   *
   * @return string
   */
  public function getTranslationDomain(): string
  {
    return $this->translationDomain ?? self::DEFAULT_TRANSLATION_DOMAIN;
  }

  /**
   * hasTranslationDomain
   * A domain was given by setTranslationDomain(): without one, an entry of a collection uses the domain of its
   * parent form.
   *
   * @return bool
   */
  public function hasTranslationDomain(): bool
  {
    return null !== $this->translationDomain;
  }

  /**
   * @param string $translationDomain
   *
   * @return $this
   */
  public function setTranslationDomain(string $translationDomain): self
  {
    $this->translationDomain = $translationDomain;

    return $this;
  }

  /**
   * @return list<string>|null
   */
  public function getValidationGroups(): ?array
  {
    return $this->validationGroups;
  }

  /**
   * @param list<string>|null $validationGroups
   *
   * @return $this
   */
  public function setValidationGroups(?array $validationGroups): self
  {
    $this->validationGroups = $validationGroups;

    return $this;
  }

  /**
   * @return bool
   */
  public function isHtml5Validate(): bool
  {
    return $this->html5Validate;
  }

  /**
   * @param bool $html5Validate
   *
   * @return $this
   */
  public function setHtml5Validate(bool $html5Validate): self
  {
    $this->html5Validate = $html5Validate;

    return $this;
  }

  /**
   * @return bool
   */
  public function isDefaultFieldsetWrapped(): bool
  {
    return $this->defaultFieldsetWrapped;
  }

  /**
   * @param bool $defaultFieldsetWrapped false: the rows of the default fieldset are rendered without its frame
   *
   * @return $this
   */
  public function setDefaultFieldsetWrapped(bool $defaultFieldsetWrapped): self
  {
    $this->defaultFieldsetWrapped = $defaultFieldsetWrapped;

    return $this;
  }

  /**
   * @return array<string, mixed>
   */
  public function getAttr(): array
  {
    return $this->attr;
  }

  /**
   * Attributes of the <form>, added to (and replacing) the attr given to the form type; false removes an attribute.
   *
   * @param array<string, mixed> $attr
   *
   * @return $this
   */
  public function setAttr(array $attr): self
  {
    $this->attr = $attr;

    return $this;
  }

  /**
   * getAntispam
   *
   * @return bool|string|array<string, mixed>
   */
  public function getAntispam(): bool|string|array
  {
    return $this->antispam;
  }

  /**
   * setAntispam
   * Protects the form against the robots. Ignored for the entries of a collection: the whole form is protected.
   *
   * @param bool|string|array<string, mixed> $antispam true (default level), "low", "medium", "high", or an array of
   *                                                   settings with an optional key "level"
   *
   * @return $this
   */
  public function setAntispam(bool|string|array $antispam): self
  {
    $this->antispam = $antispam;

    return $this;
  }

  /**
   * Adds a fieldset at the root, or returns the fieldset of the same name.
   *
   * @param string            $name
   * @param string|false|null $label    Translation key; the name when null, no title when false
   * @param string            $position Fieldset::POSITION_*
   *
   * @return Fieldset
   */
  public function addFieldset(string $name, string|false|null $label = null, string $position = Fieldset::POSITION_MASTER): Fieldset
  {
    $id = Fieldset::TYPE.'-'.LayoutNode::slug($name);
    $fieldset = $this->nodes[$id] ?? null;
    if ($fieldset instanceof Fieldset)
    {
      return $fieldset;
    }
    $fieldset = new Fieldset($name, $this, $label, $position);
    $this->nodes[$id] = $fieldset;

    return $fieldset;
  }

  /**
   * addDevFieldset
   *
   * Adds the fieldset of development at the root (name DEV_FIELDSET, label "fieldset.dev.config", position master,
   * collapsed), or returns it unchanged when it exists. It is always rendered first, whatever the moment it is added
   * (getNodes()). Its visibility is left to the caller (form-bundle knows no role), e.g. ->setVisible($isRoot).
   *
   * @return Fieldset
   */
  public function addDevFieldset(): Fieldset
  {
    $fieldset = $this->getFieldset(self::DEV_FIELDSET);
    if ($fieldset instanceof Fieldset)
    {
      return $fieldset;
    }

    return $this->addFieldset(self::DEV_FIELDSET, 'fieldset.dev.config')->setCollapse(true);
  }

  /**
   * Adds a field to the default fieldset (position bottom, without title).
   *
   * @param Field|null $field
   * @param int|null   $order
   *
   * @return $this
   *
   * @throws RandomException
   */
  public function add(?Field $field, ?int $order = null): self
  {
    $this->defaultFieldset()->add($field, $order);

    return $this;
  }

  /**
   * @param iterable<Field|null> $fields
   *
   * @return $this
   *
   * @throws RandomException
   */
  public function adds(iterable $fields): self
  {
    $this->defaultFieldset()->adds($fields);

    return $this;
  }

  /**
   * Adds a group to the default fieldset.
   *
   * @param string            $name
   * @param string|false|null $label
   *
   * @return Group
   *
   * @throws RandomException
   */
  public function addGroup(string $name, string|false|null $label = null): Group
  {
    return $this->defaultFieldset()->addGroup($name, $label);
  }

  /**
   * Adds a modal at the root, or returns the modal of the same name.
   *
   * @param string               $name
   * @param string|null          $fieldname
   * @param array<string, mixed> $options
   *
   * @return Modal
   */
  public function addModal(string $name, ?string $fieldname = null, array $options = []): Modal
  {
    $id = Modal::TYPE.'-'.LayoutNode::slug($name);
    $modal = $this->nodes[$id] ?? null;
    if ($modal instanceof Modal)
    {
      return $modal;
    }
    $modal = new Modal($name, $this, null, $fieldname, $options);
    $this->nodes[$id] = $modal;

    return $modal;
  }

  /**
   * @return $this
   */
  public function end(): self
  {
    return $this;
  }

  /**
   * @param string $name
   *
   * @return Fieldset|null
   */
  public function getFieldset(string $name): ?Fieldset
  {
    $fieldset = $this->nodes[Fieldset::TYPE.'-'.LayoutNode::slug($name)] ?? null;

    return $fieldset instanceof Fieldset ? $fieldset : null;
  }

  /**
   * @return list<Fieldset>
   */
  public function getFieldsets(): array
  {
    return array_values(array_filter($this->nodes, static fn (LayoutNode $node): bool => $node instanceof Fieldset));
  }

  /**
   * Finds a node by id anywhere in the layout ("fieldset-…", "group-…", "modal-…").
   *
   * @param string $id
   *
   * @return LayoutNode|null
   */
  public function findNode(string $id): ?LayoutNode
  {
    if (isset($this->nodes[$id]))
    {
      return $this->nodes[$id];
    }
    foreach ($this->nodes as $node)
    {
      if ($found = $node->findNode($id))
      {
        return $found;
      }
    }

    return null;
  }

  /**
   * Root nodes in display order: same rule as the children of a node (explicit order, otherwise insertion order), the
   * fieldset of development (DEV_FIELDSET) first, whatever its order and the moment it was added.
   *
   * @return list<LayoutNode>
   */
  public function getNodes(): array
  {
    $dev = $this->getFieldset(self::DEV_FIELDSET);
    $nodes = [];
    foreach (array_values($this->nodes) as $index => $node)
    {
      $nodes[] = [$node, $node->getOrder() ?? $index, $index];
    }
    usort($nodes, static fn (array $a, array $b): int => [$a[0] !== $dev, $a[1], $a[2]] <=> [$b[0] !== $dev, $b[1], $b[2]]);

    return array_map(static fn (array $node): LayoutNode => $node[0], $nodes);
  }

  /**
   * Called by the layout nodes: a field with the same name is removed from the layout and replaced.
   *
   * @internal
   *
   * @param Field $field
   *
   * @return void
   */
  public function registerField(Field $field): void
  {
    if (isset($this->fields[$field->getName()]))
    {
      $this->remove($field->getName());
    }
    $field->setFormMapper($this);
    $this->fields[$field->getName()] = $field;
  }

  /**
   * @param string $name
   *
   * @return Field|null
   */
  public function getField(string $name): ?Field
  {
    return $this->fields[$name] ?? null;
  }

  /**
   * @param string $name
   *
   * @return bool
   */
  public function hasField(string $name): bool
  {
    return isset($this->fields[$name]);
  }

  /**
   * @return array<string, Field>
   */
  public function getFields(): array
  {
    return $this->fields;
  }

  /**
   * Mappers of the entries of the collections of this form (and of their variants), not recursive.
   *
   * @return list<FormMapper>
   */
  public function getSubMappers(): array
  {
    $mappers = [];
    foreach ($this->fields as $field)
    {
      if ($field instanceof CollectionEmbedField)
      {
        array_push($mappers, ...$field->getMappers());
      }
    }

    return $mappers;
  }

  /**
   * Removes a field from the form and from the layout.
   *
   * @param string $name
   *
   * @return $this
   */
  public function remove(string $name): self
  {
    if (isset($this->fields[$name]))
    {
      $this->fields[$name]->setFormMapper(null);
      unset($this->fields[$name]);
    }
    foreach ($this->nodes as $node)
    {
      $node->removeField($name);
    }

    return $this;
  }

  /**
   * addAction
   * Adds an action of the form (a link or a button of the page of the form). An action with the same name is
   * replaced. The mapper does not check any right: only the option "granted" of the action (a bool or a callable
   * called with the object of the form) decides whether it is shown, e.g. 'granted' => $module->isGranted('preview')
   * in the admin; an action added without it is always shown.
   *
   * @param Action $action
   * @param int    $position Smaller first; same position: order of addition
   *
   * @return $this
   */
  public function addAction(Action $action, int $position = 0): self
  {
    unset($this->actions[$action->getName()]);
    $this->actions[$action->getName()] = ['action' => $action, 'position' => $position];

    return $this;
  }

  /**
   * hasAction
   * Whether the form has an action of this name (added by addAction(), not removed).
   *
   * @param string $name Name of the action
   *
   * @return bool
   */
  public function hasAction(string $name): bool
  {
    return isset($this->actions[$name]);
  }

  /**
   * removeAction
   * Removes the action of this name, if any (e.g. a default action of the page of the form).
   *
   * @param string $name Name of the action
   *
   * @return $this
   */
  public function removeAction(string $name): self
  {
    unset($this->actions[$name]);

    return $this;
  }

  /**
   * getActions
   * The actions sorted by position, then by order of addition (usort is stable). They are not filtered: the
   * renderer builds their views (Action::buildView()), null for an action that is not granted.
   *
   * @return list<Action>
   */
  public function getActions(): array
  {
    $actions = array_values($this->actions);
    usort($actions, static fn (array $a, array $b): int => $a['position'] <=> $b['position']);

    return array_map(static fn (array $entry): Action => $entry['action'], $actions);
  }

  /**
   * @return Fieldset
   */
  private function defaultFieldset(): Fieldset
  {
    return $this->addFieldset(self::DEFAULT_FIELDSET, false, Fieldset::POSITION_BOTTOM)->setTheme(Fieldset::THEME_PRIMARY)->setShowLabel(false);
  }
}
