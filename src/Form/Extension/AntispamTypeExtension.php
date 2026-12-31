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

namespace Austral\FormBundle\Form\Extension;

use Austral\FormBundle\Antispam\AntispamListener;
use Austral\FormBundle\Antispam\AntispamOptions;
use Austral\FormBundle\Antispam\AntispamOptionsResolver;
use Austral\FormBundle\Antispam\AntispamProviderInterface;
use Austral\FormBundle\Antispam\AntispamVerifier;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Antispam Type Extension.
 *
 * Option "antispam" of every form (false by default: nothing changes), used by the root form only, as csrf_protection.
 * A protected form has one more child view, "antispam", rendered by form_rest() or form_row(form.antispam). Its
 * form.vars.antispam is the view contract:
 *   - display:  "invisible" or "checkbox"
 *   - token:    id, name and value of a hidden field
 *   - honeypot: id and name of a text field hidden from the visitors, or null
 *   - solution: id and name of the hidden field filled by the script of the provider, null without challenge
 *   - provider: the variables of the provider (challenge_url for the proof of work), empty without challenge
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AntispamTypeExtension extends AbstractTypeExtension
{
  /**
   * Attribute of the form that holds its listener.
   */
  private const string LISTENER_ATTRIBUTE = 'austral_antispam_listener';

  /**
   * AntispamTypeExtension constructor
   *
   * @param AntispamOptionsResolver   $optionsResolver
   * @param AntispamVerifier          $verifier
   * @param AntispamProviderInterface $provider
   * @param TranslatorInterface|null  $translator
   */
  public function __construct(
    private readonly AntispamOptionsResolver $optionsResolver,
    private readonly AntispamVerifier $verifier,
    private readonly AntispamProviderInterface $provider,
    private readonly ?TranslatorInterface $translator = null,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public static function getExtendedTypes(): iterable
  {
    return [FormType::class];
  }

  /**
   * {@inheritDoc}
   */
  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setDefault('antispam', false);
    $resolver->setAllowedTypes('antispam', ['bool', 'string', 'array']);
    $resolver->setNormalizer('antispam', fn (Options $options, bool|string|array $value): ?AntispamOptions => $this->optionsResolver->resolve($value));
  }

  /**
   * {@inheritDoc}
   */
  public function buildForm(FormBuilderInterface $builder, array $options): void
  {
    if (null === $options['antispam'])
    {
      return;
    }
    $listener = new AntispamListener($this->verifier, $options['antispam'], $this->translator);
    $builder->setAttribute(self::LISTENER_ATTRIBUTE, $listener);
    $builder->addEventSubscriber($listener);
  }

  /**
   * {@inheritDoc}
   */
  public function finishView(FormView $view, FormInterface $form, array $options): void
  {
    $listener = $form->getConfig()->getAttribute(self::LISTENER_ATTRIBUTE);
    if (!$listener instanceof AntispamListener || null !== $view->parent || !$form->isRoot() || !$options['compound'])
    {
      return;
    }
    /** @var AntispamOptions $antispam */
    $antispam = $options['antispam'];
    $token = $listener->getToken($form);
    $child = $form->getConfig()->getFormFactory()->createNamed(AntispamListener::VIEW_NAME, FormType::class, null, [
      'block_prefix' => 'austral_antispam',
      'compound' => false,
      'mapped' => false,
      'required' => false,
      'label' => false,
    ])->createView($view);
    $field = static fn (string $name): array => [
      'id' => $child->vars['id'].'_'.trim($name, '_'),
      'name' => '' === $view->vars['full_name'] ? $name : "{$view->vars['full_name']}[{$name}]",
    ];
    $child->vars['antispam'] = [
      'display' => $antispam->display,
      'token' => $field(AntispamOptions::TOKEN_FIELD) + ['value' => $token],
      'honeypot' => null !== $antispam->honeypotName ? $field($antispam->honeypotName) : null,
      'solution' => $antispam->challenge ? $field(AntispamOptions::SOLUTION_FIELD) : null,
      'provider' => $antispam->challenge ? $this->provider->getViewVars($antispam) : [],
    ];
    $view->children[AntispamListener::VIEW_NAME] = $child;
  }
}
