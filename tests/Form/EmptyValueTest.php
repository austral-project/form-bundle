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

use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\FormBundle\Constraint\DoctrineConstraintGuesser;
use Austral\FormBundle\Field\DateField;
use Austral\FormBundle\Field\Field;
use Austral\FormBundle\Field\NumberField;
use Austral\FormBundle\Field\PasswordField;
use Austral\FormBundle\Field\SelectField;
use Austral\FormBundle\Field\SymfonyField;
use Austral\FormBundle\Field\TextareaField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Form\Extension\PresentationTypeExtension;
use Austral\FormBundle\Form\Type\AustralFormType;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\FormBundle\Tests\Fixtures\Ticket;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\ObjectManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Validation;

/**
 * A value emptied in the form of an entity whose setters refuse null (make:entity).
 */
final class EmptyValueTest extends TestCase
{
  /**
   * @return iterable<string, array{Field, string}>
   */
  public static function requiredFields(): iterable
  {
    yield 'text' => [TextField::create('title'), 'getTitle'];
    yield 'text, required' => [TextField::create('title', ['required' => true]), 'getTitle'];
    yield 'textarea' => [TextareaField::create('title'), 'getTitle'];
    yield 'email' => [SymfonyField::create('title', EmailType::class), 'getTitle'];
    yield 'number' => [NumberField::create('position', ['integer' => true]), 'getPosition'];
    yield 'date' => [DateField::create('openedAt'), 'getOpenedAt'];
    yield 'choice' => [SelectField::create('status', ['Open' => 'open', 'Closed' => 'closed']), 'getStatus'];
    // Optional or not, there is no empty number, date or choice
    yield 'optional number' => [NumberField::create('position', ['integer' => true, 'required' => false]), 'getPosition'];
    yield 'optional choice' => [SelectField::create('status', ['Open' => 'open'], ['required' => false]), 'getStatus'];
    yield 'optional password' => [PasswordField::create('title', ['repeat' => false, 'required' => false]), 'getTitle'];
  }

  /**
   * @param Field  $field
   * @param string $getter
   *
   * @return void
   */
  #[DataProvider('requiredFields')]
  public function testAnEmptyRequiredValueIsAnErrorOfTheField(Field $field, string $getter): void
  {
    $ticket = $this->ticket();
    $value = $ticket->{$getter}();

    $form = $this->submit($ticket, $field, '');

    self::assertFalse($form->isValid());
    self::assertSame(['errors.not_null'], $this->messages($form->get($field->getName())));
    self::assertSame($value, $ticket->{$getter}(), 'The object is not changed.');
    self::assertTrue($field->isRequired());
  }

  /**
   * @return void
   */
  public function testAValueIsStillWritten(): void
  {
    $ticket = $this->ticket();

    self::assertTrue($this->submit($ticket, TextField::create('title'), 'Changed')->isValid());
    self::assertTrue($this->submit($ticket, NumberField::create('position', ['integer' => true]), '0')->isValid());
    self::assertTrue($this->submit($ticket, DateField::create('openedAt'), '02/01/2027')->isValid());
    self::assertTrue($this->submit($ticket, SelectField::create('status', ['Closed' => 'closed']), 'closed')->isValid());

    self::assertSame(['Changed', 0, '2027-01-02', 'closed'], [$ticket->getTitle(), $ticket->getPosition(), $ticket->getOpenedAt()?->format('Y-m-d'), $ticket->getStatus()]);
  }

  /**
   * @return iterable<string, array{Field}>
   */
  public static function optionalTexts(): iterable
  {
    yield 'text' => [TextField::create('title', ['required' => false])];
    yield 'textarea' => [TextareaField::create('title', null, ['required' => false])];
    yield 'form_options' => [TextField::create('title', ['form_options' => ['required' => false]])];
    yield 'setRequired()' => [TextField::create('title')->setRequired(false)];
  }

  /**
   * @param Field $field
   *
   * @return void
   */
  #[DataProvider('optionalTexts')]
  public function testAnEmptyOptionalTextIsStoredAsAnEmptyText(Field $field): void
  {
    $ticket = $this->ticket();

    $form = $this->submit($ticket, $field, '');

    self::assertTrue($form->isValid());
    self::assertSame('', $ticket->getTitle());
    self::assertFalse($field->isRequired());
  }

  /**
   * @return void
   */
  public function testANullableColumnReceivesNull(): void
  {
    foreach ([[], ['required' => false]] as $options)
    {
      $ticket = $this->ticket();

      self::assertTrue($this->submit($ticket, TextField::create('comment', $options), '')->isValid());
      self::assertNull($ticket->getComment());
    }
  }

  /**
   * @return void
   */
  public function testTheOptionsOfTheProjectWin(): void
  {
    $ticket = $this->ticket();

    self::assertTrue($this->submit($ticket, TextField::create('title', ['form_options' => ['empty_data' => 'Untitled']]), '')->isValid());
    self::assertSame('Untitled', $ticket->getTitle());

    self::assertTrue($this->submit($ticket, TextField::create('title', ['required' => false, 'form_options' => ['empty_data' => 'Optional']]), '')->isValid());
    self::assertSame('Optional', $ticket->getTitle());

    $setter = static function (Ticket $ticket, ?string $title): void {
      $ticket->setTitle($title ?? 'From the setter');
    };
    $this->submit($ticket, TextField::create('title', ['setter' => $setter]), '');
    self::assertSame('From the setter', $ticket->getTitle());
  }

  /**
   * @return void
   */
  public function testTheConstraintOfTheProjectWins(): void
  {
    foreach ([[], ['required' => false]] as $options)
    {
      $ticket = $this->ticket();
      $form = $this->submit($ticket, TextField::create('title', ['constraints' => [new NotNull(message: 'A title, please')]] + $options), '');

      self::assertSame(['A title, please'], $this->messages($form->get('title')));
      self::assertSame('Title', $ticket->getTitle());
    }
  }

  /**
   * Without the constraint that gives the error, a null that is not written would be lost without a word.
   *
   * @return void
   */
  public function testWithoutNotNullTheNullIsNotHidden(): void
  {
    $guesser = $this->guesser();

    self::assertSame([], $guesser->guessFieldOptions(Ticket::class, TextField::create('title')));
    self::assertSame([], $guesser->guessFieldOptions(Ticket::class, TextField::create('title', ['auto_constraints' => false, 'required' => true])));
    self::assertSame(['setter'], array_keys($guesser->guessFieldOptions(Ticket::class, TextField::create('title')->addConstraint(new NotNull()))));
    self::assertSame([], $guesser->guessFieldOptions(null, TextField::create('title')->addConstraint(new NotNull())));
  }

  /**
   * The text of a translated entity is in its translation, read and written through the master.
   *
   * @return void
   */
  public function testTheColumnsOfTheTranslationAreKnown(): void
  {
    $master = $this->createStub(TranslateMasterInterface::class)::class;
    $guesser = $this->guesser($master);

    $classes = array_map(static fn (Constraint $constraint): string => $constraint::class, $guesser->guessFieldConstraints($master, TextareaField::create('title')));
    self::assertContains(NotNull::class, $classes);
    self::assertSame(['empty_data' => ''], $guesser->guessFieldOptions($master, TextField::create('title', ['required' => false])));
    self::assertSame([], $guesser->guessFieldConstraints($master, TextareaField::create('unknown')));

    // The unique text of the translation is not a field of the master: UniqueEntity would fail on it
    self::assertSame([], $guesser->guessClassConstraints($master, new FormMapper('form', $master)->add(TextField::create('status'))));
  }

  /**
   * ticket
   *
   * @return Ticket
   */
  private function ticket(): Ticket
  {
    return new Ticket()
      ->setTitle('Title')
      ->setPosition(3)
      ->setOpenedAt(new \DateTime('2026-12-24'))
      ->setStatus('open')
      ->setComment('Comment');
  }

  /**
   * submit
   *
   * @param Ticket $ticket
   * @param Field  $field
   * @param string $value
   *
   * @return FormInterface<mixed>
   */
  private function submit(Ticket $ticket, Field $field, string $value): FormInterface
  {
    $mapper = new FormMapper('form', Ticket::class)->add($field);
    $form = Forms::createFormFactoryBuilder()
      ->addExtension(new ValidatorExtension(Validation::createValidator()))
      ->addType(new AustralFormType($this->guesser()))
      ->addTypeExtension(new PresentationTypeExtension())
      ->getFormFactory()
      ->createNamed('form', AustralFormType::class, $ticket, ['mapper' => $mapper]);
    $form->submit([$field->getName() => $value]);

    return $form;
  }

  /**
   * messages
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
   * Mapping of Ticket: every column not nullable, except the comment; status unique. Ticket is the translation of the
   * master, when there is one.
   *
   * @param class-string|null $master
   *
   * @return DoctrineConstraintGuesser
   */
  private function guesser(?string $master = null): DoctrineConstraintGuesser
  {
    $metadata = new ClassMetadata(Ticket::class);
    $metadata->mapField(['fieldName' => 'title', 'type' => 'string', 'length' => 120, 'nullable' => false]);
    $metadata->mapField(['fieldName' => 'position', 'type' => 'integer', 'nullable' => false]);
    $metadata->mapField(['fieldName' => 'openedAt', 'type' => 'date', 'nullable' => false]);
    $metadata->mapField(['fieldName' => 'status', 'type' => 'string', 'length' => 20, 'nullable' => false, 'unique' => null !== $master]);
    $metadata->mapField(['fieldName' => 'comment', 'type' => 'text', 'nullable' => true]);
    $metadatas = [Ticket::class => $metadata];
    if (null !== $master)
    {
      $metadatas[$master] = new ClassMetadata($master);
      $metadatas[$master]->mapOneToMany(['fieldName' => 'translates', 'targetEntity' => Ticket::class, 'mappedBy' => 'master']);
    }

    $manager = $this->createStub(ObjectManager::class);
    $manager->method('getClassMetadata')->willReturnCallback(static fn (string $class): ClassMetadata => $metadatas[$class]);
    $registry = $this->createStub(ManagerRegistry::class);
    $registry->method('getManagerForClass')->willReturn($manager);

    return new DoctrineConstraintGuesser($registry);
  }
}
