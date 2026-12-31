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

namespace Austral\FormBundle\Tests\Theme;

use Austral\FormBundle\Constraint\DoctrineConstraintGuesser;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Form\Extension\PresentationTypeExtension;
use Austral\FormBundle\Form\Type\AustralFormType;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\FormBundle\Tests\Fixtures\AntispamServices;
use Austral\FormBundle\Tests\Fixtures\YamlTranslator;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\AppVariable;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormRenderer;
use Symfony\Component\Form\Forms;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

/**
 * The fields of the antispam protection rendered with Twig: what the browser sends and what the script reads.
 */
final class AntispamThemeTest extends TestCase
{
  /**
   * A simple Symfony form, the default display: nothing to do for the visitor.
   *
   * @return void
   */
  public function testInvisible(): void
  {
    $xpath = $this->render($this->form(['antispam' => true]));

    $token = $this->element($xpath, '//input[@name="contact[_antispam_token]"]');
    self::assertSame('hidden', $token->getAttribute('type'));
    self::assertNotSame('', $token->getAttribute('value'));

    $element = $this->element($xpath, '//austral-antispam');
    self::assertSame('idle', $element->getAttribute('data-state'));
    self::assertSame('invisible', $element->getAttribute('data-display'));
    self::assertSame('/_austral/form/antispam/challenge', $element->getAttribute('data-challenge-url'));
    self::assertSame($token->getAttribute('value'), $element->getAttribute('data-token'));

    $solution = $this->element($xpath, '//austral-antispam//input[@name="contact[_antispam_solution]"]');
    self::assertSame('hidden', $solution->getAttribute('type'));
    self::assertSame('', $solution->getAttribute('value'));
    self::assertTrue($solution->hasAttribute('data-antispam-solution'));
    self::assertSame('polite', $this->element($xpath, '//austral-antispam//*[@role="status"][@data-antispam-status]')->getAttribute('aria-live'));
    $texts = [];
    foreach ($xpath->query('//*[@data-antispam-status]//*[@data-antispam-message][@hidden]') as $message)
    {
      self::assertInstanceOf(\DOMElement::class, $message);
      $texts[$message->getAttribute('data-antispam-message')] = $message->textContent;
    }
    self::assertSame([
      'running' => 'Anti-robot check in progress…',
      'verified' => 'Anti-robot check done.',
      'error' => 'The anti-robot check failed. Please try again.',
      'required' => 'Tick this box to send the form.',
    ], $texts, 'All hidden: the script shows the one of the moment.');
    self::assertStringContainsString('JavaScript', $xpath->evaluate('string(//austral-antispam//noscript)'));
    self::assertSame(0, $xpath->query('//input[@type="checkbox"]')->length);
  }

  /**
   * Hidden from the visitors, the keyboard, the screen readers and the automatic filling, without inline style.
   *
   * @return void
   */
  public function testTheHoneypot(): void
  {
    $xpath = $this->render($this->form(['antispam' => 'low']));

    $honeypot = $this->element($xpath, '//*[@hidden][@aria-hidden="true"]//input[@name="contact[website_url]"]');
    self::assertSame('text', $honeypot->getAttribute('type'));
    self::assertSame('', $honeypot->getAttribute('value'));
    self::assertSame('-1', $honeypot->getAttribute('tabindex'));
    self::assertSame('off', $honeypot->getAttribute('autocomplete'));
    self::assertSame('Leave this field empty', $xpath->evaluate("string(//label[@for=\"{$honeypot->getAttribute('id')}\"])"));

    self::assertSame(0, $xpath->query('//austral-antispam')->length, 'No script for the level low.');
    self::assertSame(0, $xpath->query('//input[@name="contact[_antispam_solution]"]')->length);
  }

  /**
   * @return void
   */
  public function testCheckbox(): void
  {
    $xpath = $this->render($this->form(['antispam' => ['display' => 'checkbox']]), 'fr');

    self::assertSame('checkbox', $this->element($xpath, '//austral-antispam')->getAttribute('data-display'));
    $checkbox = $this->element($xpath, '//austral-antispam//input[@type="checkbox"][@data-antispam-checkbox]');
    self::assertFalse($checkbox->hasAttribute('name'), 'Not submitted.');
    self::assertFalse($checkbox->hasAttribute('checked'));
    self::assertSame('Je ne suis pas un robot', $xpath->evaluate("string(//label[@for=\"{$checkbox->getAttribute('id')}\"])"));
    self::assertSame($this->element($xpath, '//*[@role="status"]')->getAttribute('id'), $checkbox->getAttribute('aria-describedby'));
  }

  /**
   * No inline style, script or event: a strict Content Security Policy accepts the page; every id is unique.
   *
   * @return void
   */
  public function testNothingInlineAndUniqueIds(): void
  {
    $xpath = $this->render($this->form(['antispam' => ['display' => 'checkbox']]));

    self::assertSame(0, $xpath->query('//@style | //style | //script | //@*[starts-with(name(), "on")]')->length);
    $ids = array_map(static fn (\DOMNode $node): string => (string) $node->nodeValue, iterator_to_array($xpath->query('//@id')));
    self::assertSame(array_unique($ids), $ids);
  }

  /**
   * An Austral form with its layout: the fields are rendered once, without a row or an error of their own.
   *
   * @return void
   */
  public function testAnAustralForm(): void
  {
    $mapper = new FormMapper('form_austral')->setAntispam(true)->add(TextField::create('email'));
    $form = $this->factory()->createNamed('form_austral', AustralFormType::class, null, ['mapper' => $mapper]);

    $xpath = $this->render($form);

    foreach (['email', '_antispam_token', '_antispam_solution', 'website_url'] as $name)
    {
      self::assertSame(1, $xpath->query("//form//input[@name=\"form_austral[{$name}]\"]")->length, $name);
    }
  }

  /**
   * The application replaces the block of the challenge for its provider: the token and the honeypot stay.
   *
   * @return void
   */
  public function testTheChallengeOfAnotherProvider(): void
  {
    $view = $this->form(['antispam' => true])->createView();
    $view->children['antispam']->vars['antispam']['provider'] = ['site_key' => 'key'];

    $xpath = $this->load($this->twig('en', ['antispam-provider.html.twig'])->createTemplate('{{ form(form) }}')->render(['form' => $view]));

    self::assertSame(0, $xpath->query('//austral-antispam')->length);
    self::assertSame('key', $this->element($xpath, '//*[@data-site-key]')->getAttribute('data-site-key'));
    foreach (['_antispam_token', '_antispam_solution', 'website_url'] as $name)
    {
      $this->element($xpath, "//input[@name=\"contact[{$name}]\"]");
    }
  }

  /**
   * The name of a form can come from the application, the texts from its translations: both are escaped.
   *
   * @return void
   */
  public function testTheValuesAreEscaped(): void
  {
    $view = $this->form(['antispam' => ['display' => 'checkbox']])->createView();
    $hostile = '"><script>alert(1)</script>';
    $antispam = &$view->children['antispam']->vars['antispam'];
    foreach (['token', 'honeypot', 'solution'] as $field)
    {
      $antispam[$field]['name'] = $field.$hostile;
      $antispam[$field]['id'] = $field.$hostile;
    }
    $antispam['token']['value'] = $hostile;
    $antispam['provider']['challenge_url'] = $hostile;
    $view->children['antispam']->vars['id'] = $hostile;

    $xpath = $this->load($this->twig('en')->createTemplate('{{ form_row(form.antispam) }}')->render(['form' => $view]));

    self::assertSame(0, $xpath->query('//script')->length);
    self::assertSame($hostile, $this->element($xpath, '//austral-antispam')->getAttribute('data-challenge-url'));
    self::assertSame($hostile, $this->element($xpath, '//austral-antispam')->getAttribute('data-token'));
  }

  /**
   * @param array<string, mixed> $options
   *
   * @return FormInterface<mixed>
   */
  private function form(array $options): FormInterface
  {
    return $this->factory()->createNamedBuilder('contact', FormType::class, null, $options)
      ->add('email', TextType::class)
      ->getForm();
  }

  /**
   * @return FormFactoryInterface
   */
  private function factory(): FormFactoryInterface
  {
    return Forms::createFormFactoryBuilder()
      ->addType(new AustralFormType(new DoctrineConstraintGuesser()))
      ->addTypeExtension(new PresentationTypeExtension())
      ->addTypeExtension(new AntispamServices()->extension())
      ->getFormFactory();
  }

  /**
   * @param FormInterface<mixed> $form
   * @param string               $language
   *
   * @return \DOMXPath
   */
  private function render(FormInterface $form, string $language = 'en'): \DOMXPath
  {
    return $this->load($this->twig($language)->createTemplate('{{ form(form) }}')->render(['form' => $form->createView()]));
  }

  /**
   * The themes in the order of an application: Symfony, the bundle, then the theme of the Austral forms.
   *
   * @param string       $language
   * @param list<string> $themes   Themes of the application, last
   *
   * @return Environment
   */
  private function twig(string $language, array $themes = []): Environment
  {
    $bridge = \dirname((string) new \ReflectionClass(AppVariable::class)->getFileName());
    $twig = new Environment(new FilesystemLoader([
      $bridge.'/Resources/views/Form',
      __DIR__.'/../../templates/form',
      __DIR__.'/../Fixtures/templates',
    ]), ['strict_variables' => true]);
    $twig->addExtension(new FormExtension());
    $twig->addExtension(new TranslationExtension(new YamlTranslator($language)));
    $engine = new TwigRendererEngine(['form_div_layout.html.twig', 'antispam.html.twig', 'austral-layout.html.twig', ...$themes], $twig);
    $twig->addRuntimeLoader(new FactoryRuntimeLoader([FormRenderer::class => static fn (): FormRenderer => new FormRenderer($engine)]));

    return $twig;
  }

  /**
   * @param string $html
   *
   * @return \DOMXPath
   */
  private function load(string $html): \DOMXPath
  {
    $document = new \DOMDocument();
    libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>');
    libxml_clear_errors();

    return new \DOMXPath($document);
  }

  /**
   * The only element of the query.
   *
   * @param \DOMXPath $xpath
   * @param string    $query
   *
   * @return \DOMElement
   */
  private function element(\DOMXPath $xpath, string $query): \DOMElement
  {
    $nodes = $xpath->query($query);
    self::assertInstanceOf(\DOMNodeList::class, $nodes);
    self::assertCount(1, $nodes, $query);
    $element = $nodes->item(0);
    self::assertInstanceOf(\DOMElement::class, $element);

    return $element;
  }
}
