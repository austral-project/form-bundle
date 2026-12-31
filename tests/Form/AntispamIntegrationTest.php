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

use Austral\FormBundle\Antispam\AntispamSigner;
use Austral\FormBundle\Constraint\DoctrineConstraintGuesser;
use Austral\FormBundle\Field\CollectionEmbedField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Form\Extension\PresentationTypeExtension;
use Austral\FormBundle\Form\Type\AustralFormType;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\FormBundle\Tests\Fixtures\AntispamServices;
use Austral\FormBundle\Tests\Fixtures\Article;
use Austral\FormBundle\Tests\Fixtures\Gallery;
use Austral\FormBundle\Tests\Fixtures\GalleryItem;
use Austral\FormBundle\Tests\Fixtures\YamlTranslator;
use Doctrine\Persistence\Proxy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Csrf\CsrfExtension;
use Symfony\Component\Form\Extension\HttpFoundation\HttpFoundationExtension;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Csrf\TokenStorage\TokenStorageInterface;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Validation;

/**
 * Forms protected by the option "antispam", as in an application: displayed, then submitted with the values of the page.
 */
final class AntispamIntegrationTest extends TestCase
{
  private const string ERROR = 'errors.antispam';

  private AntispamServices $services;

  /**
   * {@inheritDoc}
   */
  protected function setUp(): void
  {
    $this->services = new AntispamServices();
  }

  /**
   * The extension is on every Symfony form: without the option, nothing changes.
   *
   * @return void
   */
  public function testWithoutTheOptionNothingChanges(): void
  {
    $plain = Forms::createFormFactoryBuilder()
      ->addExtension(new ValidatorExtension(Validation::createValidator()))
      ->addTypeExtension(new PresentationTypeExtension())
      ->getFormFactory();
    foreach ([[], ['antispam' => false]] as $options)
    {
      $form = $this->form($options);
      $expected = $this->build($plain, 'contact', []);

      self::assertSame(array_keys($expected->createView()->children), array_keys($form->createView()->children));
      self::assertSame(array_keys($expected->createView()->vars), array_keys($form->createView()->vars));
      self::assertSame(array_keys($expected->getConfig()->getAttributes()), array_keys($form->getConfig()->getAttributes()));
      $form->submit(['email' => 'a@austral.test']);
      self::assertTrue($form->isValid());
    }
    self::assertCount(0, $this->services->events);
  }

  /**
   * enabled: false, for the tests of an application: the forms are submitted without the fields of the protection.
   *
   * @return void
   */
  public function testDisabledByTheConfiguration(): void
  {
    $this->services = new AntispamServices(['enabled' => false]);
    $form = $this->form(['antispam' => 'high']);

    self::assertArrayNotHasKey('antispam', $form->createView()->children);
    $form->submit(['email' => 'a@austral.test']);
    self::assertTrue($form->isValid());
  }

  /**
   * An error in the option is seen when the form is created.
   *
   * @return void
   */
  public function testAnInvalidOptionIsRefused(): void
  {
    $this->expectException(InvalidOptionsException::class);

    $this->form(['antispam' => 'extreme']);
  }

  /**
   * The contract of the view, read by the themes.
   *
   * @return void
   */
  public function testTheContractOfTheView(): void
  {
    $child = $this->form(['antispam' => true])->createView()->children['antispam'];

    self::assertContains('austral_antispam', $child->vars['block_prefixes']);
    $antispam = $child->vars['antispam'];
    self::assertSame(['display', 'token', 'honeypot', 'solution', 'provider'], array_keys($antispam));
    self::assertSame('invisible', $antispam['display']);
    self::assertSame('contact[_antispam_token]', $antispam['token']['name']);
    self::assertNotNull($this->services->signer->read(AntispamSigner::CONTEXT_TOKEN, $antispam['token']['value']));
    self::assertSame('contact[website_url]', $antispam['honeypot']['name']);
    self::assertSame('contact[_antispam_solution]', $antispam['solution']['name']);
    self::assertSame(['challenge_url' => '/_austral/form/antispam/challenge'], $antispam['provider']);
    self::assertCount(3, array_unique([$antispam['token']['id'], $antispam['honeypot']['id'], $antispam['solution']['id']]));

    $antispam = $this->form(['antispam' => ['level' => 'low', 'honeypot' => false]])->createView()->children['antispam']->vars['antispam'];
    self::assertNull($antispam['honeypot']);
    self::assertNull($antispam['solution']);
    self::assertSame([], $antispam['provider']);
  }

  /**
   * The fields of the protection are never in the data, and are not extra fields.
   *
   * @return void
   */
  public function testAGoodSubmission(): void
  {
    foreach (['low', 'medium', 'high'] as $level)
    {
      $form = $this->form(['antispam' => $level]);
      $form->submit(['email' => 'a@austral.test'] + $this->page($form->createView()));

      self::assertSame([], $this->errors($form), $level);
      self::assertTrue($form->isValid(), $level);
      self::assertSame(['email' => 'a@austral.test'], $form->getData(), $level);
      self::assertSame([], $form->getExtraData(), $level);
    }
    self::assertCount(0, $this->services->events);
  }

  /**
   * @return iterable<string, array{array<string, mixed>, int, string}>
   */
  public static function refusals(): iterable
  {
    yield 'honeypot filled' => [['website_url' => 'https://spam.test'], 3, 'honeypot'];
    yield 'too fast' => [[], 2, 'delay'];
    yield 'without token' => [['_antispam_token' => null], 3, 'token'];
    yield 'forged token' => [['_antispam_token' => 'forged.token'], 3, 'token'];
    yield 'token in an array' => [['_antispam_token' => ['a' => 'b']], 3, 'token'];
    yield 'expired token' => [[], 43200, 'token'];
    yield 'without solution' => [['_antispam_solution' => ''], 3, 'challenge'];
  }

  /**
   * One error on the form, the same for every layer; the submitted values are kept.
   *
   * @param array<string, mixed> $values Over the values of the page
   * @param int                  $wait   Seconds between the display and the submission
   * @param string               $layer
   *
   * @return void
   */
  #[DataProvider('refusals')]
  public function testARefusedSubmission(array $values, int $wait, string $layer): void
  {
    $form = $this->form(['antispam' => true]);
    $form->submit(['email' => 'a@austral.test'] + $values + $this->page($form->createView(), $wait));

    self::assertFalse($form->isValid());
    self::assertSame([self::ERROR], $this->errors($form));
    self::assertCount(1, $form->getErrors(), 'On the form itself.');
    self::assertSame([$layer], $this->services->layers());
    self::assertSame(['email' => 'a@austral.test'], $form->getData());
    self::assertSame('a@austral.test', $form->createView()['email']->vars['value']);
  }

  /**
   * @return void
   */
  public function testTheMessageIsTranslated(): void
  {
    foreach (['en' => 'The anti-robot check failed.', 'fr' => 'La vérification anti-robot a échoué.'] as $language => $message)
    {
      $form = $this->build($this->factory(translator: new YamlTranslator($language)), 'contact', ['antispam' => true]);
      $form->submit(['email' => 'a@austral.test']);

      $error = $form->getErrors()[0];
      self::assertInstanceOf(FormError::class, $error);
      self::assertStringStartsWith($message, $error->getMessage());
      self::assertSame(self::ERROR, $error->getMessageTemplate());
    }
  }

  /**
   * The page displayed after an error of a field keeps its token: sent again at once, only the solution is new.
   *
   * @return void
   */
  public function testTheTokenIsUsedAgainAfterAnErrorOfAField(): void
  {
    $form = $this->form(['antispam' => true]);
    $page = $this->page($form->createView());
    $form->submit(['email' => ''] + $page);
    self::assertCount(1, $form->get('email')->getErrors());
    self::assertCount(0, $form->getErrors(), 'Nothing about the protection.');

    $token = $form->createView()->children['antispam']->vars['antispam']['token']['value'];
    self::assertSame($page['_antispam_token'], $token);

    $replayed = $this->form(['antispam' => true]);
    $replayed->submit(['email' => 'a@austral.test'] + $page);
    self::assertSame([self::ERROR], $this->errors($replayed), 'Its solution is already used.');

    $second = $this->form(['antispam' => true]);
    $second->submit(['email' => 'a@austral.test', '_antispam_token' => $token, '_antispam_solution' => $this->services->answer($token)]);
    self::assertTrue($second->isValid());
  }

  /**
   * A token that is not valid is never written again in the page.
   *
   * @return void
   */
  public function testAnInvalidTokenIsReplaced(): void
  {
    $form = $this->form(['antispam' => true]);
    $page = $this->page($form->createView(), 43200);
    $form->submit(['email' => 'a@austral.test'] + $page);

    $token = $form->createView()->children['antispam']->vars['antispam']['token']['value'];
    self::assertNotSame($page['_antispam_token'], $token);
    self::assertNotNull($this->services->signer->read(AntispamSigner::CONTEXT_TOKEN, $token));
  }

  /**
   * @return void
   */
  public function testTheNumberOfSubmissionsIsLimited(): void
  {
    $valid = [];
    for ($submission = 0; $submission < 3; ++$submission)
    {
      $form = $this->form(['antispam' => ['level' => 'low', 'rate_limit' => ['limit' => 2]]]);
      $form->submit(['email' => 'a@austral.test'] + $this->page($form->createView()));
      $valid[] = $form->isValid();
    }

    self::assertSame([true, true, false], $valid);
    self::assertSame(['errors.antispam_rate_limit'], $this->errors($form), 'The visitor has to wait longer than for the other layers.');
    self::assertSame(['rate_limit'], $this->services->layers());
  }

  /**
   * The controls of the content read the fields of the visitor, not those of the protection.
   *
   * @return void
   */
  public function testTheContentOfTheForm(): void
  {
    $options = ['antispam' => ['content' => ['max_links' => 0, 'forbidden_words' => ['casino'], 'disposable_domains' => ['trash.test']]]];
    foreach (['a@austral.test' => true, 'a@trash.test' => false, 'casino' => false, 'www.spam.test' => false] as $email => $valid)
    {
      $form = $this->form($options);
      $form->submit(['email' => $email] + $this->page($form->createView()));
      self::assertSame($valid, $form->isValid(), $email);
    }
    self::assertSame(['content', 'content', 'content'], $this->services->layers());
  }

  /**
   * Without name, the fields have no prefix, and the block prefix of the type names the form.
   *
   * @return void
   */
  public function testAFormWithoutName(): void
  {
    $form = $this->form(['antispam' => true], '');
    $view = $form->createView();
    self::assertSame('_antispam_token', $view->children['antispam']->vars['antispam']['token']['name']);
    self::assertSame('website_url', $view->children['antispam']->vars['antispam']['honeypot']['name']);

    $form->handleRequest(Request::create('/', 'POST', ['email' => 'a@austral.test'] + $this->page($view)));
    self::assertTrue($form->isSubmitted());
    self::assertSame([], $this->errors($form));

    $form = $this->form(['antispam' => true], '');
    $form->handleRequest(Request::create('/', 'POST', ['email' => 'a@austral.test']));
    self::assertSame([self::ERROR], $this->errors($form));
    self::assertSame('form', $this->services->events[0]->getForm());
  }

  /**
   * Two forms of the same name do not share their tokens when their type or their data class is not the same.
   *
   * @return void
   */
  public function testTheTokenOfAnotherFormOfTheSameName(): void
  {
    $factory = $this->factory();
    $article = static fn (): FormInterface => $factory->createNamed('contact', FormType::class, new Article(), ['antispam' => 'low'])->add('title', TextType::class);
    $page = $this->page($article()->createView());

    $form = $article();
    $form->submit(['title' => 'Hello'] + $page);
    self::assertSame([], $this->errors($form));

    $form = $this->form(['antispam' => 'low']);
    $form->submit(['email' => 'a@austral.test'] + $page);
    self::assertSame([self::ERROR], $this->errors($form), 'Another data class.');

    $form = $this->australForm(new FormMapper('contact')->setAntispam('low')->add(TextField::create('email')));
    $form->submit(['email' => 'a@austral.test'] + $this->page($this->form(['antispam' => 'low'])->createView()));
    self::assertSame([self::ERROR], $this->errors($form), 'Another type.');

    self::assertSame(['token', 'token'], $this->services->layers());
    self::assertSame('contact', $this->services->events[0]->getForm(), 'The event has the name of the form only.');
  }

  /**
   * The same entity is a proxy of Doctrine on one request and not on the next one: it is the same form.
   *
   * @return void
   */
  public function testAProxyOfDoctrineIsTheSameForm(): void
  {
    $proxy = new class extends Article implements Proxy {
      /**
       * {@inheritDoc}
       */
      public function __load(): void
      {
      }

      /**
       * {@inheritDoc}
       */
      public function __isInitialized(): bool
      {
        return true;
      }
    };
    $factory = $this->factory();
    $view = $factory->createNamed('contact', FormType::class, $proxy, ['antispam' => true])->add('title', TextType::class)->createView();

    $form = $factory->createNamed('contact', FormType::class, new Article(), ['antispam' => true])->add('title', TextType::class);
    $form->submit(['title' => 'Hello'] + $this->page($view));

    self::assertSame([], $this->errors($form));
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function names(): iterable
  {
    yield 'with a name' => ['contact'];
    yield 'without name' => [''];
  }

  /**
   * @param string $name
   *
   * @return void
   */
  #[DataProvider('names')]
  public function testTheMethodGet(string $name): void
  {
    $options = ['antispam' => true, 'method' => 'GET'];
    $wrap = static fn (array $values): array => '' === $name ? $values : [$name => $values];

    $form = $this->form($options, $name);
    $form->handleRequest(Request::create('/'));
    self::assertFalse($form->isSubmitted(), 'The page is only displayed.');

    $form->handleRequest(Request::create('/', 'GET', $wrap(['email' => 'a@austral.test'] + $this->page($form->createView()))));
    self::assertTrue($form->isSubmitted());
    self::assertSame([], $this->errors($form));
    self::assertSame(['email' => 'a@austral.test'], $form->getData());

    $form = $this->form($options, $name);
    $form->handleRequest(Request::create('/', 'GET', $wrap(['email' => 'a@austral.test'])));
    self::assertSame([self::ERROR], $this->errors($form));
  }

  /**
   * FormMapper::setAntispam(), and the option given to the form over it.
   *
   * @return void
   */
  public function testTheMapper(): void
  {
    $mapper = new FormMapper('contact')->add(TextField::create('email'));
    self::assertFalse($mapper->getAntispam());
    self::assertArrayNotHasKey('antispam', $this->australForm($mapper)->createView()->children);

    self::assertSame($mapper, $mapper->setAntispam(['level' => 'medium', 'display' => 'checkbox']));
    self::assertSame(['level' => 'medium', 'display' => 'checkbox'], $mapper->getAntispam());
    $form = $this->australForm($mapper);
    $view = $form->createView();
    self::assertSame('checkbox', $view->children['antispam']->vars['antispam']['display']);
    $form->submit(['email' => 'a@austral.test'] + $this->page($view));
    self::assertSame([], $this->errors($form));
    self::assertSame(['email' => 'a@austral.test'], $form->getData());

    $form = $this->australForm($mapper);
    $form->submit(['email' => 'a@austral.test']);
    self::assertSame([self::ERROR], $this->errors($form));

    self::assertArrayNotHasKey('antispam', $this->australForm($mapper, options: ['antispam' => false])->createView()->children);
  }

  /**
   * Only the whole form is protected: neither a form in another one, nor the entries of a collection.
   *
   * @return void
   */
  public function testTheProtectionOfASubFormIsIgnored(): void
  {
    $form = $this->factory()->createNamedBuilder('order')
      ->add('contact', FormType::class, ['antispam' => true])
      ->getForm();
    $form->get('contact')->add('email', TextType::class);
    $view = $form->createView();
    self::assertArrayNotHasKey('antispam', $view->children);
    self::assertArrayNotHasKey('antispam', $view->children['contact']->children);
    $form->submit(['contact' => ['email' => 'a@austral.test']]);
    self::assertTrue($form->isValid());

    $entry = new FormMapper('item', GalleryItem::class)->setAntispam(true)->add(TextField::create('label'));
    $mapper = new FormMapper('gallery', Gallery::class)->add(CollectionEmbedField::create('items', ['entry' => ['mapper' => $entry]]));
    $gallery = new Gallery();
    $gallery->items = [new GalleryItem('First')];
    $form = $this->australForm($mapper, $gallery);
    self::assertArrayNotHasKey('antispam', $form->createView()->children['items']->children[0]->children);
    $form->submit(['items' => [['label' => 'Changed']]]);
    self::assertSame([], $this->errors($form));
    self::assertCount(0, $this->services->events);
  }

  /**
   * @return iterable<string, array{string, array<string, mixed>}>
   */
  public static function collisions(): iterable
  {
    yield 'the honeypot' => ['website_url', []];
    yield 'the honeypot of the form' => ['fax', ['honeypot_name' => 'fax']];
    yield 'the token' => ['_antispam_token', []];
    yield 'the view' => ['antispam', []];
  }

  /**
   * A field with the name of a field of the protection would be lost: refused when displayed, and when submitted.
   *
   * @param string               $field
   * @param array<string, mixed> $antispam
   *
   * @return void
   */
  #[DataProvider('collisions')]
  public function testAFieldWithANameOfTheProtection(string $field, array $antispam): void
  {
    foreach ([static fn (FormInterface $form): FormView => $form->createView(), static fn (FormInterface $form): FormInterface => $form->submit([])] as $use)
    {
      try
      {
        $use($this->form(['antispam' => $antispam])->add($field, TextType::class));
        self::fail('The field must be refused.');
      }
      catch (\LogicException $exception)
      {
        self::assertStringContainsString("\"{$field}\"", $exception->getMessage());
        self::assertStringContainsString('honeypot_name', $exception->getMessage());
      }
    }
  }

  /**
   * Another name for the honeypot frees "website_url" for a field of the form.
   *
   * @return void
   */
  public function testAnotherNameForTheHoneypot(): void
  {
    $form = $this->form(['antispam' => ['honeypot_name' => 'fax']])->add('website_url', TextType::class);
    $form->submit(['email' => 'a@austral.test', 'website_url' => 'https://www.austral.test'] + $this->page($form->createView()));

    self::assertSame([], $this->errors($form));
    self::assertSame(['email' => 'a@austral.test', 'website_url' => 'https://www.austral.test'], $form->getData());
  }

  /**
   * The two protections check their own field, without changing the other one.
   *
   * @return void
   */
  public function testWithTheCsrfProtection(): void
  {
    $csrf = $this->csrfTokenManager();
    $form = $this->build($this->factory($csrf), 'contact', ['antispam' => true]);
    $view = $form->createView();
    self::assertArrayHasKey('_token', $view->children);
    self::assertArrayHasKey('antispam', $view->children);
    $csrfToken = $view->children['_token']->vars['value'];

    $form->submit(['email' => 'a@austral.test', '_token' => $csrfToken] + $this->page($view));
    self::assertSame([], $this->errors($form));
    self::assertSame(['email' => 'a@austral.test'], $form->getData());

    $form = $this->build($this->factory($csrf), 'contact', ['antispam' => true]);
    $form->submit(['email' => 'a@austral.test', '_token' => 'wrong'] + $this->page($form->createView()));
    self::assertCount(1, $this->errors($form));
    self::assertNotContains(self::ERROR, $this->errors($form));

    $form = $this->build($this->factory($csrf), 'contact', ['antispam' => true]);
    $form->submit(['email' => 'a@austral.test', '_token' => $csrfToken]);
    self::assertSame([self::ERROR], $this->errors($form));
  }

  /**
   * A request larger than post_max_size has no data: refused, but it is not a robot.
   *
   * @return void
   */
  public function testASubmissionWithoutData(): void
  {
    $form = $this->form(['antispam' => true]);
    $form->submit(null);

    self::assertContains(self::ERROR, $this->errors($form));
    self::assertCount(0, $this->services->events);
    self::assertCount(0, $this->services->logs);
  }

  /**
   * The data of the form is a text: refused without error.
   *
   * @return void
   */
  public function testAFormSubmittedAsAText(): void
  {
    $form = $this->form(['antispam' => true]);
    $form->handleRequest(Request::create('/', 'POST', ['contact' => 'text']));

    self::assertFalse($form->isValid());
    self::assertSame(['token'], $this->services->layers());
  }

  /**
   * What the browser sends for the protection, after a delay: the fields of the page and the solution of its script.
   *
   * @param FormView $view
   * @param int      $wait Seconds
   *
   * @return array<string, string>
   */
  private function page(FormView $view, int $wait = 3): array
  {
    $antispam = $view->children['antispam']->vars['antispam'];
    $values = ['_antispam_token' => $antispam['token']['value']];
    if (null !== $antispam['honeypot'])
    {
      $name = str_replace("{$view->vars['full_name']}[", '', rtrim($antispam['honeypot']['name'], ']'));
      $values[$name] = '';
    }
    $this->services->clock->wait($wait);
    if (null !== $antispam['solution'])
    {
      $values['_antispam_solution'] = $this->services->answer($values['_antispam_token']);
    }

    return $values;
  }

  /**
   * A contact form of Symfony, with an email that cannot be empty.
   *
   * @param array<string, mixed> $options
   * @param string               $name
   *
   * @return FormInterface<mixed>
   */
  private function form(array $options, string $name = 'contact'): FormInterface
  {
    return $this->build($this->factory(), $name, $options);
  }

  /**
   * @param FormFactoryInterface $factory
   * @param string               $name
   * @param array<string, mixed> $options
   *
   * @return FormInterface<mixed>
   */
  private function build(FormFactoryInterface $factory, string $name, array $options): FormInterface
  {
    return $factory->createNamedBuilder($name, FormType::class, null, $options)
      ->add('email', TextType::class, ['constraints' => [new NotBlank()]])
      ->getForm();
  }

  /**
   * @param FormMapper           $mapper
   * @param object|null          $data
   * @param array<string, mixed> $options
   *
   * @return FormInterface<mixed>
   */
  private function australForm(FormMapper $mapper, ?object $data = null, array $options = []): FormInterface
  {
    return $this->factory()->createNamed($mapper->getName(), AustralFormType::class, $data, ['mapper' => $mapper] + $options);
  }

  /**
   * @param CsrfTokenManagerInterface|null $csrf
   * @param YamlTranslator|null            $translator
   *
   * @return FormFactoryInterface
   */
  private function factory(?CsrfTokenManagerInterface $csrf = null, ?YamlTranslator $translator = null): FormFactoryInterface
  {
    $builder = Forms::createFormFactoryBuilder()
      ->addExtension(new HttpFoundationExtension())
      ->addExtension(new ValidatorExtension(Validation::createValidator()))
      ->addType(new AustralFormType(new DoctrineConstraintGuesser()))
      ->addTypeExtension(new PresentationTypeExtension())
      ->addTypeExtension($this->services->extension($translator));
    if (null !== $csrf)
    {
      $builder->addExtension(new CsrfExtension($csrf));
    }

    return $builder->getFormFactory();
  }

  /**
   * The CSRF tokens in memory, without session.
   *
   * @return CsrfTokenManagerInterface
   */
  private function csrfTokenManager(): CsrfTokenManagerInterface
  {
    return new CsrfTokenManager(null, new class implements TokenStorageInterface {
      /**
       * @var array<string, string>
       */
      private array $tokens = [];

      /**
       * {@inheritDoc}
       */
      public function getToken(string $tokenId): string
      {
        return $this->tokens[$tokenId];
      }

      /**
       * {@inheritDoc}
       */
      public function setToken(string $tokenId, #[\SensitiveParameter] string $token): void
      {
        $this->tokens[$tokenId] = $token;
      }

      /**
       * {@inheritDoc}
       */
      public function removeToken(string $tokenId): ?string
      {
        $token = $this->tokens[$tokenId] ?? null;
        unset($this->tokens[$tokenId]);

        return $token;
      }

      /**
       * {@inheritDoc}
       */
      public function hasToken(string $tokenId): bool
      {
        return isset($this->tokens[$tokenId]);
      }
    }, '');
  }

  /**
   * The keys of all the errors of the form.
   *
   * @param FormInterface<mixed> $form
   *
   * @return list<string>
   */
  private function errors(FormInterface $form): array
  {
    $errors = [];
    foreach ($form->getErrors(true) as $error)
    {
      self::assertInstanceOf(FormError::class, $error);
      $errors[] = $error->getMessageTemplate();
    }

    return $errors;
  }
}
