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

namespace Austral\FormBundle\Tests\Form;

use Austral\FormBundle\Constraint\ConstraintGuesserInterface;
use Austral\FormBundle\Constraint\DoctrineConstraintGuesser;
use Austral\FormBundle\Field\Field;
use Austral\FormBundle\Form\Extension\PresentationTypeExtension;
use Austral\FormBundle\Form\Type\AustralFormType;
use Austral\FormBundle\Layout\Fieldset;
use Austral\FormBundle\Layout\Group;
use Austral\FormBundle\Layout\LayoutNode;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\FormBundle\Tests\Fixtures\Article;
use Austral\FormBundle\Tests\Fixtures\TemplateLikeField;
use Austral\FormBundle\Tests\Fixtures\TextLikeField;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Exception\MissingOptionsException;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Validation;

final class AustralFormTypeTest extends TestCase
{
  public function testMapperIsRequired(): void
  {
    $this->expectException(MissingOptionsException::class);

    $this->factory()->create(AustralFormType::class);
  }

  public function testMapperMustBeAFormMapper(): void
  {
    $this->expectException(InvalidOptionsException::class);

    $this->factory()->create(AustralFormType::class, null, ['mapper' => 'form']);
  }

  public function testNamedFormKeepsTheHtmlNames(): void
  {
    $mapper = new FormMapper('form_austral', Article::class)->add(TextLikeField::create('title'));

    $view = $this->create($mapper, new Article())->createView();

    self::assertSame('form_austral', $view->vars['full_name']);
    self::assertSame('form_austral[title]', $view['title']->vars['full_name']);
    self::assertSame('form_austral_title', $view['title']->vars['id']);
  }

  public function testBlockPrefix(): void
  {
    $view = $this->create(new FormMapper('form_austral'))->createView();

    self::assertContains(AustralFormType::BLOCK_PREFIX, $view->vars['block_prefixes']);
    self::assertSame('_form_austral', $view->vars['unique_block_prefix']);
  }

  public function testOptionsFromTheMapper(): void
  {
    $mapper = new FormMapper('form_austral', Article::class)
      ->setTranslationDomain('austral')
      ->setValidationGroups(['Default', 'admin']);

    $config = $this->create($mapper)->getConfig();

    self::assertSame(Article::class, $config->getDataClass());
    self::assertSame('austral', $config->getOption('translation_domain'));
    self::assertSame(['Default', 'admin'], $config->getOption('validation_groups'));
  }

  public function testWithoutDomainTheFormUsesTheDefaultOne(): void
  {
    $form = $this->create(new FormMapper('form_austral', Article::class));

    self::assertNull($form->getConfig()->getOption('translation_domain'), 'Null: the entries of a collection take the domain of their form.');
    self::assertSame(FormMapper::DEFAULT_TRANSLATION_DOMAIN, $form->createView()->vars['translation_domain']);
  }

  public function testOptionsGivenToTheFormWin(): void
  {
    $mapper = new FormMapper('form_austral', Article::class)->setTranslationDomain('austral');

    $form = $this->create($mapper, null, ['translation_domain' => 'messages', 'data_class' => null]);

    self::assertSame('messages', $form->getConfig()->getOption('translation_domain'));
    self::assertNull($form->getConfig()->getDataClass());
  }

  public function testNoValidateUnlessHtml5Validation(): void
  {
    $mapper = new FormMapper('form_austral');
    self::assertSame(['class' => 'form', 'novalidate' => 'novalidate'], $this->create($mapper, null, ['attr' => ['class' => 'form']])->createView()->vars['attr']);

    $mapper->setHtml5Validate(true);
    self::assertSame([], $this->create($mapper)->createView()->vars['attr']);
  }

  public function testTheAttributesOfTheMapperOnTheFormOnly(): void
  {
    $mapper = new FormMapper('form_austral')
      ->setHtml5Validate(true)
      ->setAttr(['class' => 'from-mapper', 'data-reload-trigger' => false]);

    self::assertSame(['class' => 'from-mapper', 'data-x' => '1', 'data-reload-trigger' => false], $this->create($mapper, null, ['attr' => ['class' => 'form', 'data-x' => '1']])->createView()->vars['attr'], 'The attributes of the mapper win.');
  }

  public function testFieldsAddedWithTheirSymfonyOptions(): void
  {
    $mapper = new FormMapper('form_austral', Article::class)
      ->add(TextLikeField::create('title', ['label' => 'Title', 'required' => true, 'attr' => ['maxlength' => 120]]));

    $title = $this->create($mapper)->get('title')->getConfig();

    self::assertInstanceOf(TextType::class, $title->getType()->getInnerType());
    self::assertSame('Title', $title->getOption('label'));
    self::assertTrue($title->getOption('required'));
    self::assertSame(['maxlength' => 120], $title->getOption('attr'));
    self::assertSame([NotNull::class], self::classes($title->getOption('constraints')));
  }

  public function testPresentationInTheViewOfEachField(): void
  {
    $mapper = new FormMapper('form_austral')->add(TextLikeField::create('title', ['picto' => 'austral-picto/text', 'size' => 'col--6']));

    $austral = $this->create($mapper)->createView()['title']->vars['austral'];

    self::assertSame('austral-picto/text', $austral['picto']);
    self::assertSame('col--6', $austral['size']);
    self::assertSame('textLikeField', $austral['field_class']);
    self::assertSame(array_keys(PresentationTypeExtension::DEFAULTS), array_keys($austral));
  }

  public function testFieldsAddedInLayoutOrder(): void
  {
    $mapper = new FormMapper('form_austral');
    $mapper->addFieldset('second')->add(TextLikeField::create('c'))->setOrder(2);
    $mapper->addFieldset('first')->add(TextLikeField::create('b'))->add(TextLikeField::create('a'), -1)->setOrder(1);

    self::assertSame(['a', 'b', 'c'], array_keys($this->create($mapper)->all()));
  }

  public function testDisplayOnlyFieldIsNotPartOfTheForm(): void
  {
    $mapper = new FormMapper('form_austral')
      ->add(TextLikeField::create('title'))
      ->add(TemplateLikeField::create('information', '@AustralForm/information.html.twig'));

    self::assertSame(['title'], array_keys($this->create($mapper)->all()));
  }

  public function testInvisibleFieldIsNotPartOfTheForm(): void
  {
    $mapper = new FormMapper('form_austral')
      ->add(TextLikeField::create('title'))
      ->add(TextLikeField::create('slug', ['visible' => static fn (): bool => false]));

    self::assertSame(['title'], array_keys($this->create($mapper)->all()));
  }

  /**
   * An invisible field can be neither rendered nor submitted: its data stays as it is.
   */
  public function testInvisibleFieldKeepsItsData(): void
  {
    $mapper = new FormMapper('form_austral', Article::class)
      ->add(TextLikeField::create('title'))
      ->add(TextLikeField::create('slug', ['visible' => false]));
    $article = new Article();
    $article->slug = 'kept';

    $this->create($mapper, $article)->submit(['title' => 'Hello', 'slug' => 'changed']);

    self::assertSame('Hello', $article->title);
    self::assertSame('kept', $article->slug);
  }

  public function testFieldsOfAnInvisibleNodeAreNotPartOfTheForm(): void
  {
    $mapper = new FormMapper('form_austral');
    $mapper->addFieldset('main')->add(TextLikeField::create('title'))
      ->addGroup('dev')->setVisible(false)->add(TextLikeField::create('slug'));
    $mapper->addFieldset('seo')->setVisible(static fn (LayoutNode $node): bool => false)->add(TextLikeField::create('summary'));

    self::assertSame(['title'], array_keys($this->create($mapper)->all()));
  }

  public function testFieldWithoutSymfonyType(): void
  {
    $mapper = new FormMapper('form_austral')->add(new class('title') extends Field {});

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('The field "title"');

    $this->create($mapper);
  }

  public function testGuessedFieldConstraintsAdded(): void
  {
    $mapper = new FormMapper('form_austral', Article::class)->add(TextLikeField::create('title'));
    $guesser = $this->guesser(field: [new Length(max: 120)]);

    $title = $this->create($mapper, null, [], $guesser)->get('title');

    self::assertSame([Length::class], self::classes($title->getConfig()->getOption('constraints')));
    self::assertSame([[Article::class, 'title']], $guesser->fieldCalls);
  }

  public function testGuessedConstraintDoesNotReplaceTheOneOfTheField(): void
  {
    $field = TextLikeField::create('title')->addConstraint(new Length(max: 50));
    $mapper = new FormMapper('form_austral', Article::class)->add($field);

    $constraints = $this->create($mapper, null, [], $this->guesser(field: [new Length(max: 120)]))->get('title')->getConfig()->getOption('constraints');

    self::assertCount(1, $constraints);
    self::assertInstanceOf(Length::class, $constraints[0]);
    self::assertSame(50, $constraints[0]->max);
  }

  /**
   * A Length without max says nothing about the maximum: the limit of the column stays, the constraint of the
   * developer is not changed, and building the form again adds nothing.
   *
   * @return void
   */
  public function testTheLimitOfTheColumnIsKeptNextToALengthWithoutMax(): void
  {
    $minimum = new Length(min: 3, minMessage: 'min');
    $mapper = new FormMapper('form_austral', Article::class)->add(TextLikeField::create('title', ['constraints' => [$minimum]]));
    $guesser = $this->guesser(field: [new Length(max: 5, maxMessage: 'max')]);

    foreach (['first build', 'second build'] as $build)
    {
      $form = $this->create($mapper, new Article(), [], $guesser);
      $constraints = $form->get('title')->getConfig()->getOption('constraints');
      self::assertSame([Length::class, Length::class], self::classes($constraints), $build);
      self::assertSame($minimum, $constraints[0], $build);
      self::assertSame([3, null], [$minimum->min, $minimum->max], $build);
      self::assertSame([null, 5], [$constraints[1]->min, $constraints[1]->max], $build);

      $form->submit(['title' => 'too long']);
      self::assertSame(['max'], $this->messages($form->get('title')), $build);
    }

    $form = $this->create($mapper, new Article(), [], $guesser);
    $form->submit(['title' => 'ab']);
    self::assertSame(['min'], $this->messages($form->get('title')));

    $form = $this->create($mapper, new Article(), [], $guesser);
    $form->submit(['title' => 'good']);
    self::assertTrue($form->isValid());
  }

  /**
   * The max of the developer wins over the one of the column, wherever it is among its constraints.
   *
   * @return void
   */
  public function testTheMaxOfTheDeveloperWins(): void
  {
    foreach ([[new Length(min: 3, max: 50)], [new Length(min: 3), new Length(max: 50)]] as $constraints)
    {
      $mapper = new FormMapper('form_austral', Article::class)->add(TextLikeField::create('title', ['constraints' => $constraints]));
      $guesser = $this->guesser(field: [new Length(max: 5)]);

      $this->create($mapper, null, [], $guesser);
      self::assertSame($constraints, $this->create($mapper, null, [], $guesser)->get('title')->getConfig()->getOption('constraints'));
    }
  }

  public function testBuildingTheFormTwiceAddsNothing(): void
  {
    $mapper = new FormMapper('form_austral', Article::class)->add(TextLikeField::create('title', ['required' => true]));
    $guesser = $this->guesser(field: [new Length(max: 120), new NotNull()]);

    $this->create($mapper, null, [], $guesser);
    $title = $this->create($mapper, null, [], $guesser)->get('title');

    self::assertSame([Length::class, NotNull::class], self::classes($title->getConfig()->getOption('constraints')));
  }

  public function testGuessedNotNullMakesTheFieldRequired(): void
  {
    $mapper = new FormMapper('form_austral', Article::class)->add(TextLikeField::create('title'));

    $title = $this->create($mapper, null, [], $this->guesser(field: [new NotNull()]))->get('title');

    self::assertTrue($title->getConfig()->getOption('required'));
    self::assertTrue($mapper->getField('title')?->isRequired());
  }

  public function testAFieldThatRefusesAnEmptyValueIsShownAsRequired(): void
  {
    $fields = [
      'title' => ['constraints' => [new NotBlank()]],
      'content' => ['form_options' => ['constraints' => [new NotBlank()]]],
      'summary' => ['constraints' => [new NotBlank(allowNull: true)]],
      'code' => ['constraints' => [new NotBlank(groups: ['publish'])]],
      'note' => [],
    ];
    $mapper = new FormMapper('form_austral');
    foreach ($fields as $name => $options)
    {
      $mapper->add(TextLikeField::create($name, $options));
    }
    $form = $this->create($mapper);
    $view = $form->createView();

    self::assertSame(['title', 'content'], array_values(array_filter(array_keys($fields), static fn (string $name): bool => $view[$name]->vars['required'])));
    self::assertFalse($form->get('title')->getConfig()->getOption('required'), 'The view only: the option is not changed.');
  }

  public function testGuessedClassConstraintsAddedToTheRootForm(): void
  {
    $mapper = new FormMapper('form_austral', Article::class);
    $guesser = $this->guesser(class: [new NotBlank()]);

    $constraints = $this->create($mapper, null, ['constraints' => new NotNull()], $guesser)->getConfig()->getOption('constraints');

    self::assertSame([NotNull::class, NotBlank::class], self::classes($constraints));
  }

  public function testAnEmptyFieldShowsOneMessage(): void
  {
    $mapper = new FormMapper('form_austral', Article::class)
      ->add(TextLikeField::create('title', ['required' => true])->addConstraint(new NotBlank()));
    $form = $this->create($mapper, new Article());
    $form->submit(['title' => '']);

    self::assertCount(2, $form->get('title')->getErrors(), 'NotBlank, then the NotNull deduced.');
    $errors = iterator_to_array($form->createView()->children['title']->vars['errors'], false);
    self::assertCount(1, $errors);
    self::assertSame(new NotBlank()->message, $errors[0]->getMessageTemplate());
  }

  public function testSubmitAndValidation(): void
  {
    $mapper = new FormMapper('form_austral', Article::class)
      ->add(TextLikeField::create('title', ['required' => true]))
      ->add(TextLikeField::create('summary'));
    $article = new Article();

    $form = $this->create($mapper, $article);
    $form->submit(['title' => '', 'summary' => 'Text']);

    self::assertTrue($form->isSynchronized());
    self::assertFalse($form->isValid());
    self::assertSame('Text', $article->summary);
    self::assertSame('errors.not_null', $form->get('title')->getErrors()[0]->getMessageTemplate());

    $form = $this->create($mapper, $article);
    $form->submit(['title' => 'Hello', 'summary' => 'Text']);
    self::assertTrue($form->isValid());
    self::assertSame('Hello', $article->title);
  }

  public function testLayoutContract(): void
  {
    $mapper = new FormMapper('form_austral', Article::class);
    $mapper->addFieldset('General information', 'fieldsets.general')
      ->setCollapse()
      ->setLabelParameters(['%type%' => 'article'])
      ->setLabelParametersResolver(static fn (Fieldset $fieldset, ?object $data): array => ['%title%' => $data instanceof Article ? $data->title : null])
      ->add(TextLikeField::create('title'))
      ->addGroup('Dates', false)
        ->setDirection(Group::DIRECTION_COLUMN)
        ->setSize(Group::SIZE_COL_6)
        ->add(TextLikeField::create('publishedAt'))
        ->end()
      ->add(TemplateLikeField::create('information', 'information.html.twig', ['template_vars' => ['level' => 'info']]))
      ->addModal('Link editor', 'summary', ['button' => ['label' => 'Edit']])
        ->add(TextLikeField::create('summary'));
    $mapper->addFieldset('hidden')->setVisible(false)->add(TextLikeField::create('slug'));
    $article = new Article();
    $article->title = 'Hello';

    $layout = $this->create($mapper, $article)->createView()->vars['austral_layout'];

    self::assertCount(1, $layout);
    [$fieldset] = $layout;
    self::assertSame([
      'type' => 'fieldset',
      'id' => 'form_austral-fieldset-general-information',
      'name' => 'General information',
      'label' => 'fieldsets.general',
      'attr' => [],
      'position' => Fieldset::POSITION_MASTER,
      'theme' => Fieldset::THEME_SECONDARY,
      'collapse' => true,
      'show_label' => true,
      'label_parameters' => ['%type%' => 'article', '%title%' => 'Hello'],
    ], array_diff_key($fieldset, ['children' => true]));

    [$title, $group, $template, $modal] = $fieldset['children'];
    self::assertSame('title', $title);
    self::assertSame([
      'type' => 'group',
      'id' => 'form_austral-group-dates',
      'name' => 'Dates',
      'label' => false,
      'attr' => [],
      'children' => ['publishedAt'],
      'direction' => Group::DIRECTION_COLUMN,
      'size' => Group::SIZE_COL_6,
      'style' => Group::STYLE_NONE,
    ], $group);
    self::assertIsArray($template);
    self::assertSame('template', $template['type']);
    self::assertSame('form_austral-template-information', $template['id']);
    self::assertSame('information.html.twig', $template['template']);
    self::assertSame(['level' => 'info'], $template['template_vars']);
    self::assertSame('templateLikeField', $template['austral']['field_class']);
    self::assertIsArray($modal);
    self::assertSame('modal', $modal['type']);
    self::assertSame('form_austral-modal-link-editor', $modal['id']);
    self::assertSame('summary', $modal['fieldname']);
    self::assertSame(['summary'], $modal['children']);
    self::assertSame('Edit', $modal['button']['label']);
    self::assertSame('austral-picto/edit', $modal['button']['picto']);
  }

  public function testLayoutSkipsInvisibleFields(): void
  {
    $mapper = new FormMapper('form_austral')
      ->add(TextLikeField::create('title'))
      ->add(TextLikeField::create('slug', ['visible' => false]))
      ->add(TemplateLikeField::create('information', 'information.html.twig', ['visible' => false]));

    $layout = $this->create($mapper)->createView()->vars['austral_layout'];

    self::assertSame('form_austral-fieldset-default', $layout[0]['id']);
    self::assertFalse($layout[0]['label']);
    self::assertFalse($layout[0]['show_label']);
    self::assertSame(['title'], $layout[0]['children']);
  }

  public function testTheDefaultFieldsetCanBeRenderedWithoutItsFrame(): void
  {
    $mapper = new FormMapper('form_austral')
      ->setDefaultFieldsetWrapped(false)
      ->add(TextLikeField::create('title'));
    $mapper->addFieldset('seo', 'SEO')->add(TextLikeField::create('slug'));

    self::assertFalse($mapper->isDefaultFieldsetWrapped());
    $layout = $this->create($mapper)->createView()->vars['austral_layout'];

    self::assertSame(['type' => 'rows', 'id' => 'form_austral-fieldset-default', 'name' => 'default', 'children' => ['title']], $layout[0]);
    self::assertSame('fieldset', $layout[1]['type'], 'A fieldset of its own keeps its frame.');
    self::assertTrue(new FormMapper('form_austral')->isDefaultFieldsetWrapped(), 'Wrapped by default.');
  }

  public function testLayoutRendersTheDevFieldsetFirst(): void
  {
    $mapper = new FormMapper('form_austral')->add(TextLikeField::create('title'));
    $mapper->addFieldset('content')->add(TextLikeField::create('body'));
    $mapper->addDevFieldset()->add(TextLikeField::create('keyname'));

    $layout = $this->create($mapper)->createView()->vars['austral_layout'];

    self::assertSame(['form_austral-fieldset-devconfig', 'form_austral-fieldset-default', 'form_austral-fieldset-content'], array_column($layout, 'id'), 'Added last (as by a listener), the dev fieldset is rendered first; the others keep their order.');
    self::assertTrue($layout[0]['collapse']);
  }

  public function testLayoutIdsFollowTheNameOfTheForm(): void
  {
    $mapper = new FormMapper('form_austral')->add(TextLikeField::create('title'));

    $view = $this->factory()->createNamed('seo_url_12', AustralFormType::class, null, ['mapper' => $mapper])->createView();

    self::assertSame('seo_url_12-fieldset-default', $view->vars['austral_layout'][0]['id']);
  }

  /**
   * @param FormMapper                      $mapper
   * @param object|null                     $data
   * @param array<string, mixed>            $options
   * @param ConstraintGuesserInterface|null $guesser
   *
   * @return FormInterface<mixed>
   */
  private function create(FormMapper $mapper, ?object $data = null, array $options = [], ?ConstraintGuesserInterface $guesser = null): FormInterface
  {
    return $this->factory($guesser)->createNamed($mapper->getName(), AustralFormType::class, $data, ['mapper' => $mapper] + $options);
  }

  /**
   * @param ConstraintGuesserInterface|null $guesser
   *
   * @return FormFactoryInterface
   */
  private function factory(?ConstraintGuesserInterface $guesser = null): FormFactoryInterface
  {
    return Forms::createFormFactoryBuilder()
      ->addExtension(new ValidatorExtension(Validation::createValidator()))
      ->addType(new AustralFormType($guesser ?? new DoctrineConstraintGuesser()))
      ->addTypeExtension(new PresentationTypeExtension())
      ->getFormFactory();
  }

  /**
   * Guesser that returns the given constraints and records its calls.
   *
   * @param list<Constraint> $field
   * @param list<Constraint> $class
   *
   * @return ConstraintGuesserInterface&object{fieldCalls: list<array{string|null, string}>}
   */
  private function guesser(array $field = [], array $class = []): ConstraintGuesserInterface
  {
    return new class($field, $class) implements ConstraintGuesserInterface {
      /**
       * @var list<array{string|null, string}>
       */
      public array $fieldCalls = [];

      /**
       * @param list<Constraint> $field
       * @param list<Constraint> $class
       */
      public function __construct(
        private readonly array $field,
        private readonly array $class,
      ) {
      }

      public function guessFieldConstraints(?string $dataClass, Field $field): array
      {
        $this->fieldCalls[] = [$dataClass, $field->getName()];

        return $this->field;
      }

      public function guessFieldOptions(?string $dataClass, Field $field): array
      {
        return [];
      }

      public function guessClassConstraints(?string $dataClass, FormMapper $mapper): array
      {
        return $this->class;
      }
    };
  }

  /**
   * The messages of the errors of a field.
   *
   * @param FormInterface<mixed> $form
   *
   * @return list<string>
   */
  private function messages(FormInterface $form): array
  {
    $messages = [];
    foreach ($form->getErrors() as $error)
    {
      self::assertInstanceOf(FormError::class, $error);
      $messages[] = $error->getMessage();
    }

    return $messages;
  }

  /**
   * @param mixed $constraints
   *
   * @return list<string>
   */
  private static function classes(mixed $constraints): array
  {
    return array_map(static fn (object $constraint): string => $constraint::class, (array) $constraints);
  }
}
