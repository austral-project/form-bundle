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

namespace Austral\FormBundle\Antispam;

use Doctrine\Persistence\Proxy;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Antispam Listener.
 *
 * Checks the submission of one form, before its fields are submitted: the fields of the protection are removed from the
 * data, a refused form has one error on its root and keeps the submitted values. Not a service: created with each
 * protected form (AntispamTypeExtension), it remembers its token.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AntispamListener implements EventSubscriberInterface
{
  /**
   * Name of the child view of the protection.
   */
  public const string VIEW_NAME = 'antispam';

  public const string ERROR_MESSAGE = 'errors.antispam';

  /**
   * Layer rate_limit: the visitor has to wait longer. The other layers are not told apart.
   */
  public const string RATE_LIMIT_MESSAGE = 'errors.antispam_rate_limit';

  /**
   * Token submitted with the form, while it is valid.
   *
   * @var string|null
   */
  private ?string $token = null;

  /**
   * AntispamListener constructor
   *
   * @param AntispamVerifier         $verifier
   * @param AntispamOptions          $options
   * @param TranslatorInterface|null $translator
   */
  public function __construct(
    private readonly AntispamVerifier $verifier,
    private readonly AntispamOptions $options,
    private readonly ?TranslatorInterface $translator = null,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public static function getSubscribedEvents(): array
  {
    return [FormEvents::PRE_SUBMIT => 'preSubmit'];
  }

  /**
   * preSubmit
   *
   * @param FormEvent $event
   *
   * @return void
   */
  public function preSubmit(FormEvent $event): void
  {
    $form = $event->getForm();
    if (!$form->isRoot() || !$form->getConfig()->getCompound())
    {
      return;
    }
    $this->checkFieldNames($form);
    $data = $event->getData();
    $submitted = \is_array($data) ? $data : [];
    $token = $submitted[AntispamOptions::TOKEN_FIELD] ?? null;
    $this->token = null !== $this->verifier->readToken($this->getFormId($form), $this->options, $token) ? $token : null;

    // Null: the request is larger than post_max_size, it says nothing about the visitor (no event, no log)
    $layer = null === $data ? null : $this->verifier->verify($this->getFormId($form), $this->getFormName($form), $this->options, $submitted);
    if (null === $data || null !== $layer)
    {
      $message = AntispamLayer::RateLimit === $layer ? self::RATE_LIMIT_MESSAGE : self::ERROR_MESSAGE;
      $form->addError(new FormError($this->translator?->trans($message, [], 'validators') ?? $message, $message));
    }
    if (\is_array($data))
    {
      $event->setData(array_diff_key($data, array_flip($this->options->getFieldNames())));
    }
  }

  /**
   * getToken
   * The token of the page: a form displayed again after an error keeps its token, the visitor does not wait again for the
   * minimum delay.
   *
   * @param FormInterface<mixed> $form
   *
   * @return string
   */
  public function getToken(FormInterface $form): string
  {
    $this->checkFieldNames($form);

    return $this->token ?? $this->verifier->createToken($this->getFormId($form), $this->options);
  }

  /**
   * getFormName
   * Its name, or the block prefix of its type for a form without name.
   *
   * @param FormInterface<mixed> $form
   *
   * @return string
   */
  private function getFormName(FormInterface $form): string
  {
    return $form->getName() ?: $form->getConfig()->getType()->getBlockPrefix();
  }

  /**
   * getFormId
   * Two forms of the same name, but of another type or of another data class, share neither their tokens nor their limit.
   *
   * @param FormInterface<mixed> $form
   *
   * @return string
   */
  private function getFormId(FormInterface $form): string
  {
    $config = $form->getConfig();
    $dataClass = $config->getDataClass();
    // The data can be a proxy of Doctrine on one request and not on the next one
    if (null !== $dataClass && is_subclass_of($dataClass, Proxy::class))
    {
      $dataClass = get_parent_class($dataClass);
    }

    return $this->getFormName($form).'.'.substr(hash('sha256', $config->getType()->getInnerType()::class.'|'.$dataClass), 0, 12);
  }

  /**
   * checkFieldNames
   *
   * @param FormInterface<mixed> $form
   *
   * @return void
   *
   * @throws \LogicException
   */
  private function checkFieldNames(FormInterface $form): void
  {
    foreach ([self::VIEW_NAME, ...$this->options->getFieldNames()] as $name)
    {
      if ($form->has($name))
      {
        throw new \LogicException(\sprintf('The form "%s" has a field "%s", a name used by its antispam protection. Rename the field, or give another "honeypot_name" to the option "antispam" when it is the name of the honeypot.', $form->getName(), $name));
      }
    }
  }
}
