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

namespace Austral\FormBundle\Field;

use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Code Field.
 *
 * Textarea enhanced by the code editor of the admin (colors, line numbers). The code is kept as it is typed: not
 * trimmed (its first indentation is part of it), only its line endings become "\n" (a browser sends "\r\n").
 *
 * "language" is the language of the code, a name known by the editor of design-bundle (php, yaml, twig...); null or
 * another name: a text without colors. "language_field" is the name of another field of the same form whose value is
 * the language: the colors follow it.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class CodeField extends Field
{
  /**
   * @var class-string|null
   */
  protected ?string $symfonyType = TextareaType::class;

  /**
   * create
   *
   * @param string               $name
   * @param array<string, mixed> $options
   *
   * @return self
   */
  public static function create(string $name, array $options = []): self
  {
    return new self($name, $options);
  }

  /**
   * {@inheritdoc}
   */
  protected function configureOptions(OptionsResolver $resolver): void
  {
    parent::configureOptions($resolver);
    $resolver->setDefaults([
      'language' => null,
      'language_field' => null,
    ]);
    $resolver->setAllowedTypes('language', ['null', 'string'])
      ->setAllowedTypes('language_field', ['null', 'string'])
      ->setNormalizer('language_field', function (Options $options, ?string $name): ?string {
        if (null !== $name && ('' === trim($name) || $name === $this->name))
        {
          throw new InvalidOptionsException(\sprintf('The option "language_field" of the field "%s" must be the name of another field.', $this->name));
        }

        return $name;
      });
  }

  /**
   * getLanguage
   *
   * @return string|null
   */
  public function getLanguage(): ?string
  {
    return $this->options['language'];
  }

  /**
   * getLanguageField
   * Name of the field of the same form that has the language, null without it.
   *
   * @return string|null
   */
  public function getLanguageField(): ?string
  {
    return $this->options['language_field'];
  }

  /**
   * {@inheritdoc}
   */
  public function getSymfonyOptions(): array
  {
    $options = parent::getSymfonyOptions() + ['trim' => false];
    $options['attr'] += ['spellcheck' => 'false'];
    $options['attr']['data-code-editor'] = $this->options['language'] ?? '';
    if (null !== $this->options['language_field'])
    {
      $options['attr']['data-code-editor-language-field'] = $this->options['language_field'];
    }

    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function addToForm(FormBuilderInterface $builder, array $options): void
  {
    parent::addToForm($builder, $options);
    $builder->get($this->name)->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
      $code = $event->getData();
      if (\is_string($code))
      {
        $event->setData(str_replace(["\r\n", "\r"], "\n", $code));
      }
    });
  }
}
