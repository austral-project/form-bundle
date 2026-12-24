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

use Austral\FormBundle\Constraint\DoctrineConstraintGuesser;
use Austral\FormBundle\Field\PasswordField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Form\Extension\PresentationTypeExtension;
use Austral\FormBundle\Form\Type\AustralFormType;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\FormBundle\Tests\Fixtures\Article;
use Austral\FormBundle\Tests\Fixtures\YamlTranslator;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\ObjectManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Validation;

/**
 * The messages read by the visitor: the deduced constraints, the validator and the files of translations/ together.
 */
final class TranslatedMessagesTest extends TestCase
{
  /**
   * @return iterable<string, array{string, string, int, string}>
   */
  public static function titles(): iterable
  {
    yield 'en: empty' => ['en', '', 80, 'This value is required.'];
    yield 'fr: empty' => ['fr', '', 80, 'Cette valeur est obligatoire.'];
    yield 'en: limit 1' => ['en', 'ab', 1, 'This text is too long: 1 character at most.'];
    yield 'fr: limit 1' => ['fr', 'ab', 1, 'Ce texte est trop long : 1 caractère au maximum.'];
    yield 'en: limit 80' => ['en', str_repeat('a', 81), 80, 'This text is too long: 80 characters at most.'];
    yield 'fr: limit 80' => ['fr', str_repeat('a', 81), 80, 'Ce texte est trop long : 80 caractères au maximum.'];
  }

  /**
   * A required field left empty, a text longer than its column.
   *
   * @param string $language
   * @param string $title
   * @param int    $length   Length of the column
   * @param string $message
   *
   * @return void
   */
  #[DataProvider('titles')]
  public function testTheMessagesOfAColumn(string $language, string $title, int $length, string $message): void
  {
    $mapper = new FormMapper('form_austral', Article::class)->add(TextField::create('title'));

    self::assertSame([$message], $this->submit($mapper, ['title' => $title], $language, $length));
  }

  /**
   * @return iterable<string, array{string, string, string, string}>
   */
  public static function passwords(): iterable
  {
    yield 'en: too weak' => ['en', 'weak', 'weak', 'The password must be at least 8 characters long, contain 1 uppercase, 1 lowercase and 1 number.'];
    yield 'fr: too weak' => ['fr', 'weak', 'weak', 'Le mot de passe doit comporter au moins 8 caractères, contenir 1 majuscule, 1 minuscule et 1 chiffre.'];
    yield 'en: different' => ['en', 'Password1', 'Password2', 'The two passwords are not identical.'];
    yield 'fr: different' => ['fr', 'Password1', 'Password2', 'Les deux mots de passe ne sont pas identiques.'];
  }

  /**
   * The keys made by PasswordField with its usual name.
   *
   * @param string $language
   * @param string $first
   * @param string $second
   * @param string $message
   *
   * @return void
   */
  #[DataProvider('passwords')]
  public function testTheMessagesOfThePassword(string $language, string $first, string $second, string $message): void
  {
    $mapper = new FormMapper('form_austral')->add(PasswordField::create('plainPassword'));

    self::assertSame([$message], $this->submit($mapper, ['plainPassword' => ['first' => $first, 'second' => $second]], $language));
  }

  /**
   * The messages of the form once submitted, the title of Article being a string column not nullable.
   *
   * @param FormMapper           $mapper
   * @param array<string, mixed> $values
   * @param string               $language
   * @param int                  $length
   *
   * @return list<string>
   */
  private function submit(FormMapper $mapper, array $values, string $language, int $length = 80): array
  {
    $metadata = new ClassMetadata(Article::class);
    $metadata->mapField(['fieldName' => 'title', 'type' => 'string', 'length' => $length, 'nullable' => false]);
    $manager = $this->createStub(ObjectManager::class);
    $manager->method('getClassMetadata')->willReturn($metadata);
    $registry = $this->createStub(ManagerRegistry::class);
    $registry->method('getManagerForClass')->willReturn($manager);
    $validator = Validation::createValidatorBuilder()
      ->setTranslator(new YamlTranslator($language))
      ->setTranslationDomain('validators')
      ->getValidator();

    $form = Forms::createFormFactoryBuilder()
      ->addExtension(new ValidatorExtension($validator))
      ->addType(new AustralFormType(new DoctrineConstraintGuesser($registry)))
      ->addTypeExtension(new PresentationTypeExtension())
      ->getFormFactory()
      ->createNamed($mapper->getName(), AustralFormType::class, null, ['mapper' => $mapper]);
    $form->submit($values);

    $messages = [];
    foreach ($form->getErrors(true) as $error)
    {
      self::assertInstanceOf(FormError::class, $error);
      $messages[] = $error->getMessage();
    }

    return $messages;
  }
}
