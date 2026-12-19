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
use Austral\FormBundle\Field\Field;
use Austral\FormBundle\Field\PhoneField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Form\Extension\PresentationTypeExtension;
use Austral\FormBundle\Form\Type\AustralFormType;
use Austral\FormBundle\Form\Type\PhoneType;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\FormBundle\Tests\Fixtures\Contact;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Validation;

/**
 * The phone field in a real form: its input "tel", its hidden fields and their values.
 */
final class PhoneFieldIntegrationTest extends TestCase
{
  public function testWithoutOptionsASingleInput(): void
  {
    $form = $this->form(new Contact(), PhoneField::create('phone'));

    self::assertSame(['phone'], array_keys($form->all()));
    self::assertInstanceOf(PhoneType::class, $form->get('phone')->getConfig()->getType()->getInnerType());
    $view = $form->createView();
    self::assertContains('tel', $view['phone']->vars['block_prefixes']);
    self::assertContains(PhoneType::BLOCK_PREFIX, $view['phone']->vars['block_prefixes']);
    self::assertSame(['full_field' => null, 'country_field' => null, 'default_country' => null, 'key' => 'form_austral_phone', 'full_id' => null, 'country_id' => null], $view['phone']->vars['austral']['widget']);
  }

  public function testTheHiddenFieldsAreAdded(): void
  {
    $form = $this->form(new Contact(), PhoneField::create('phone', ['full_field' => 'phoneFull', 'country_field' => 'phoneCountry', 'default_country' => 'fr']));

    self::assertSame(['phone', 'phoneFull', 'phoneCountry'], array_keys($form->all()), 'Next to the input, in the same form.');
    self::assertInstanceOf(HiddenType::class, $form->get('phoneFull')->getConfig()->getType()->getInnerType());
    self::assertInstanceOf(HiddenType::class, $form->get('phoneCountry')->getConfig()->getType()->getInnerType());
  }

  public function testTheViewContract(): void
  {
    $view = $this->form(new Contact(), PhoneField::create('phone', ['full_field' => 'phoneFull', 'country_field' => 'phoneCountry', 'default_country' => 'fr']))->createView();

    $widget = $view['phone']->vars['austral']['widget'];
    self::assertSame('form_austral_phone', $widget['key']);
    self::assertSame('fr', $widget['default_country']);
    self::assertSame($view['phoneFull']->vars['id'], $widget['full_id']);
    self::assertSame($view['phoneCountry']->vars['id'], $widget['country_id']);
    self::assertNull($view['phoneFull']->vars['austral'], 'The hidden fields have no presentation: the theme renders them in the row of the field.');
  }

  public function testTheSubmittedValues(): void
  {
    $contact = new Contact();

    $form = $this->form($contact, PhoneField::create('phone', ['full_field' => 'phoneFull', 'country_field' => 'phoneCountry']));
    $form->submit(['phone' => '06 12 34 56 78', 'phoneFull' => '+33612345678', 'phoneCountry' => 'fr']);

    self::assertTrue($form->isValid());
    self::assertSame('06 12 34 56 78', $contact->phone);
    self::assertSame('+33612345678', $contact->phoneFull);
    self::assertSame('fr', $contact->phoneCountry);
  }

  public function testTheCurrentValues(): void
  {
    $contact = new Contact();
    $contact->phone = '06 12 34 56 78';
    $contact->phoneFull = '+33612345678';
    $contact->phoneCountry = 'fr';

    $view = $this->form($contact, PhoneField::create('phone', ['full_field' => 'phoneFull', 'country_field' => 'phoneCountry']))->createView();

    self::assertSame('06 12 34 56 78', $view['phone']->vars['value']);
    self::assertSame('+33612345678', $view['phoneFull']->vars['value']);
    self::assertSame('fr', $view['phoneCountry']->vars['value']);
  }

  public function testTheGetterAndTheSetterOfTheHiddenFields(): void
  {
    $contact = new Contact();
    $contact->data = ['full' => '+3222334455'];
    $accessors = static fn (string $key): array => [
      'getter' => static fn (Contact $contact): ?string => $contact->data[$key] ?? null,
      'setter' => static function (Contact $contact, mixed $value) use ($key): void {
        $contact->data[$key] = \is_string($value) && '' !== $value ? $value : null;
      },
    ];

    $form = $this->form($contact, PhoneField::create('phone', [
      'full_field' => 'phoneFull',
      'full_field_options' => $accessors('full'),
      'country_field' => 'phoneCountry',
      'country_field_options' => $accessors('country'),
    ]));
    self::assertSame('+3222334455', $form->createView()['phoneFull']->vars['value']);
    $form->submit(['phone' => '02 233 44 55', 'phoneFull' => '+3222334455', 'phoneCountry' => 'be']);

    self::assertTrue($form->isValid());
    self::assertSame(['full' => '+3222334455', 'country' => 'be'], $contact->data);
    self::assertNull($contact->phoneFull, 'Not the property of its name.');
  }

  public function testTheInvalidValues(): void
  {
    $form = $this->form(new Contact(), PhoneField::create('phone', ['full_field' => 'phoneFull', 'country_field' => 'phoneCountry']));
    $form->submit(['phone' => 'call me', 'phoneFull' => '0612345678', 'phoneCountry' => 'FRA']);

    self::assertFalse($form->isValid());
    self::assertSame('errors.phone.number', $form->get('phone')->getErrors()[0]->getMessageTemplate());
    self::assertSame('errors.phone.full', $form->get('phoneFull')->getErrors()[0]->getMessageTemplate());
    self::assertSame('errors.phone.country', $form->get('phoneCountry')->getErrors()[0]->getMessageTemplate());
    self::assertCount(0, $form->getErrors(), 'The errors of the hidden fields do not bubble.');
  }

  public function testEmptyValuesAreValid(): void
  {
    $contact = new Contact();
    $contact->phoneFull = '+33612345678';

    $form = $this->form($contact, PhoneField::create('phone', ['full_field' => 'phoneFull', 'country_field' => 'phoneCountry']));
    $form->submit(['phone' => '', 'phoneFull' => '', 'phoneCountry' => '']);

    self::assertTrue($form->isValid());
    self::assertNull($contact->phoneFull);
  }

  public function testNoConstraintsWithoutAutoConstraints(): void
  {
    $form = $this->form(new Contact(), PhoneField::create('phone', ['full_field' => 'phoneFull', 'auto_constraints' => false]));
    $form->submit(['phone' => 'call me', 'phoneFull' => 'abc']);

    self::assertTrue($form->isValid());
  }

  public function testAHiddenFieldCannotReplaceAField(): void
  {
    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('phoneFull');

    $this->form(new Contact(), TextField::create('phoneFull'), PhoneField::create('phone', ['full_field' => 'phoneFull']));
  }

  /**
   * @param Contact $contact
   * @param Field   ...$fields
   *
   * @return FormInterface<mixed>
   */
  private function form(Contact $contact, Field ...$fields): FormInterface
  {
    $mapper = new FormMapper('form_austral', Contact::class)->adds($fields);

    return Forms::createFormFactoryBuilder()
      ->addExtension(new ValidatorExtension(Validation::createValidator()))
      ->addType(new AustralFormType(new DoctrineConstraintGuesser()))
      ->addTypeExtension(new PresentationTypeExtension())
      ->getFormFactory()
      ->createNamed($mapper->getName(), AustralFormType::class, $contact, ['mapper' => $mapper]);
  }
}
