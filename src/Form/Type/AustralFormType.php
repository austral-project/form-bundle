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

use Austral\FormBundle\Constraint\ConstraintGuesserInterface;
use Austral\FormBundle\Event\FieldBuildEvent;
use Austral\FormBundle\Event\FormEvents;
use Austral\FormBundle\Field\Field;
use Austral\FormBundle\Layout\LayoutNode;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\FormBundle\View\LayoutViewBuilder;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormErrorIterator;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Austral Form Type.
 *
 * Builds a form from a FormMapper given in the option "mapper". The type has no state: one service serves every
 * form, the definition travels with the options.
 *
 *   $form = $formFactory->createNamed($mapper->getName(), AustralFormType::class, $data, ['mapper' => $mapper]);
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends AbstractType<mixed>
 */
final class AustralFormType extends AbstractType
{
  /**
   * Block prefix of every Austral form: the theme targets this single prefix.
   */
  public const string BLOCK_PREFIX = 'austral_form';

  /**
   * @param ConstraintGuesserInterface    $constraintGuesser
   * @param EventDispatcherInterface|null $dispatcher        Dispatches austral.form.field.build
   */
  public function __construct(
    private readonly ConstraintGuesserInterface $constraintGuesser,
    private readonly ?EventDispatcherInterface $dispatcher = null,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public function getBlockPrefix(): string
  {
    return self::BLOCK_PREFIX;
  }

  /**
   * {@inheritdoc}
   */
  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setRequired('mapper');
    $resolver->setAllowedTypes('mapper', FormMapper::class);
    $resolver->setDefaults([
      'data_class' => static fn (Options $options): ?string => $options['mapper']->getDataClass(),
      // Null when the mapper has no domain: an entry of a collection takes the domain of its parent form (FormType),
      // a form of its own gets FormMapper::DEFAULT_TRANSLATION_DOMAIN (buildView())
      'translation_domain' => static fn (Options $options): ?string => $options['mapper']->hasTranslationDomain() ? $options['mapper']->getTranslationDomain() : null,
      'validation_groups' => static fn (Options $options): ?array => $options['mapper']->getValidationGroups(),
      'antispam' => static fn (Options $options): bool|string|array => $options['mapper']->getAntispam(),
    ]);
    $resolver->setDefault('entry_vars', null);
    $resolver->setAllowedTypes('entry_vars', ['null', \Closure::class]);
    // "constraints" comes from the validator extension of the form component (always there in an application).
    if ($resolver->isDefined('constraints'))
    {
      $resolver->addNormalizer('constraints', function (Options $options, mixed $constraints): array {
        return array_merge(
          \is_array($constraints) ? $constraints : [$constraints],
          $this->constraintGuesser->guessClassConstraints($options['data_class'], $options['mapper']),
        );
      });
    }
  }

  /**
   * Adds the visible fields, in layout order. A field that is not visible (or inside a node that is not
   * visible) is not added: it can neither be rendered nor submitted, so its data is never changed.
   *
   * {@inheritdoc}
   */
  public function buildForm(FormBuilderInterface $builder, array $options): void
  {
    /** @var FormMapper $mapper */
    $mapper = $options['mapper'];
    foreach ($this->visibleFields($mapper) as $field)
    {
      if ($field->isDisplayOnly())
      {
        continue;
      }
      if (null === $field->getSymfonyType())
      {
        throw new \LogicException(\sprintf('The field "%s" (%s) has no Symfony form type.', $field->getName(), $field::class));
      }
      // Same class kept: building the form again adds nothing.
      foreach ($this->constraintGuesser->guessFieldConstraints($options['data_class'], $field) as $constraint)
      {
        $this->addGuessedConstraint($field, $constraint);
      }
      // A listener can configure the field (upload parameters...) before the field computes its own constraints.
      $this->dispatcher?->dispatch(new FieldBuildEvent($mapper, $field, $builder), FormEvents::FIELD_BUILD);
      if ($field->hasAutoConstraints())
      {
        foreach ($field->getAutoConstraints() as $constraint)
        {
          $field->addConstraint($constraint);
        }
      }
      $field->addToForm($builder, $field->getSymfonyOptions() + $this->constraintGuesser->guessFieldOptions($options['data_class'], $field) + ['austral' => $field->getPresentation()]);
    }
  }

  /**
   * On the <form> only (the root view): the attributes of the mapper (setAttr()), novalidate unless the mapper asks
   * for the HTML5 validation, and FormMapper::DEFAULT_TRANSLATION_DOMAIN when the mapper has no domain (the entries of
   * its collections take the domain of the form).
   *
   * {@inheritdoc}
   */
  public function buildView(FormView $view, FormInterface $form, array $options): void
  {
    if (null !== $view->parent)
    {
      return;
    }
    $view->vars['translation_domain'] ??= $options['mapper']->getTranslationDomain();
    $view->vars['attr'] = array_replace($view->vars['attr'], $options['mapper']->getAttr());
    if (!$options['mapper']->isHtml5Validate())
    {
      $view->vars['attr'] += ['novalidate' => 'novalidate'];
    }
  }

  /**
   * The layout needs the views of the children: finishView(), not buildView(). An entry of a collection also
   * gets form.vars.austral_entry, from the option "entry_vars" given by CollectionEmbedField (its position...).
   * A field that refuses an empty value (NotBlank) is shown as required, also without its option "required": the user
   * knows it before the form is sent. Only its view: the option also changes the choices of a select.
   *
   * {@inheritdoc}
   */
  public function finishView(FormView $view, FormInterface $form, array $options): void
  {
    $data = $form->getData();
    $data = \is_object($data) ? $data : null;
    foreach ($options['mapper']->getFields() as $name => $field)
    {
      if (!isset($view->children[$name]))
      {
        continue;
      }
      if (self::refusesEmptyValue($field))
      {
        $view->children[$name]->vars['required'] = true;
      }
      if (isset($view->children[$name]->vars['errors']) && $form->has($name))
      {
        $view->children[$name]->vars['errors'] = self::withoutSecondEmptyError($form->get($name));
      }
    }
    $view->vars['austral_layout'] = LayoutViewBuilder::build($options['mapper'], $view, $data);
    if (null !== $options['entry_vars'])
    {
      $view->vars['austral_entry'] = ($options['entry_vars'])($data);
    }
  }

  /**
   * refusesEmptyValue
   * A NotBlank of the field, for every submission: not the one of a validation group.
   *
   * @param Field $field
   *
   * @return bool
   */
  private static function refusesEmptyValue(Field $field): bool
  {
    return array_any(
      [...$field->getConstraints(), ...(array) ($field->getOption('form_options')['constraints'] ?? [])],
      static fn (mixed $constraint): bool => $constraint instanceof NotBlank && !$constraint->allowNull && \in_array(Constraint::DEFAULT_GROUP, $constraint->groups, true),
    );
  }

  /**
   * withoutSecondEmptyError
   * The errors of a field shown in the page: an empty value refused by a NotBlank (of the field or of its entity) and by
   * the NotNull deduced from its column has one message, not two. The errors of the form are unchanged.
   *
   * @param FormInterface<mixed> $form
   *
   * @return FormErrorIterator<FormError>
   */
  private static function withoutSecondEmptyError(FormInterface $form): FormErrorIterator
  {
    $code = static fn (FormError $error): ?string => $error->getCause() instanceof ConstraintViolationInterface ? $error->getCause()->getCode() : null;
    $errors = iterator_to_array($form->getErrors(), false);
    if (array_any($errors, static fn (FormError $error): bool => NotBlank::IS_BLANK_ERROR === $code($error)))
    {
      $errors = array_values(array_filter($errors, static fn (FormError $error): bool => NotNull::IS_NULL_ERROR !== $code($error)));
    }

    return new FormErrorIterator($form, $errors);
  }

  /**
   * Adds a deduced constraint: a constraint of the same class given by the developer is kept instead. A Length without
   * "max" says nothing about the maximum: the deduced Length(max) is added next to it.
   *
   * @param Field      $field
   * @param Constraint $constraint
   *
   * @return void
   */
  private function addGuessedConstraint(Field $field, Constraint $constraint): void
  {
    if (!$constraint instanceof Length || null === $constraint->max || !$field->hasConstraint($constraint::class))
    {
      $field->addConstraint($constraint);

      return;
    }
    foreach ($field->getConstraints() as $fieldConstraint)
    {
      if ($fieldConstraint instanceof Length && null !== $fieldConstraint->max)
      {
        return;
      }
    }
    $field->setConstraints([...$field->getConstraints(), $constraint]);
  }

  /**
   * @param FormMapper $mapper
   *
   * @return list<Field>
   */
  private function visibleFields(FormMapper $mapper): array
  {
    $fields = [];
    $walk = static function (LayoutNode $node) use (&$walk, &$fields, $mapper): void {
      if (!$node->isVisible())
      {
        return;
      }
      foreach ($node->getChildren() as $child)
      {
        if ($child instanceof LayoutNode)
        {
          $walk($child);
        }
        elseif (($field = $mapper->getField($child)) && $field->isVisible())
        {
          $fields[] = $field;
        }
      }
    };
    foreach ($mapper->getNodes() as $node)
    {
      $walk($node);
    }

    return $fields;
  }
}
