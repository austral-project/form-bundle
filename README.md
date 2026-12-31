# Austral Form

[![Version](https://img.shields.io/packagist/v/austral/form-bundle?label=version)](https://packagist.org/packages/austral/form-bundle)
[![CI](https://github.com/austral-project/form-bundle/actions/workflows/ci.yml/badge.svg?branch=4.x)](https://github.com/austral-project/form-bundle/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/austral/form-bundle/php?version=4.x-dev)](https://packagist.org/packages/austral/form-bundle)
[![Symfony](https://img.shields.io/badge/symfony-7.4-black)](https://symfony.com/releases/7.4)
[![License](https://img.shields.io/github/license/austral-project/form-bundle)](LICENSE)

Form builder and mapper for Austral

> This bundle is part of [Austral](https://github.com/austral-project), a modular back office and CMS for Symfony.

form-bundle describes a form with a fluent API (fieldsets, groups, modals and Austral fields), builds it as a
Symfony form and handles it. It does not style anything: the form exposes a **view contract** that a theme
renders. A minimal theme is provided; the admin theme and the Twig components are in design-bundle.

## Requirements

- PHP 8.4 or higher
- Symfony 7.4

## Installation

```bash
composer require austral/form-bundle
```

If you do not use Symfony Flex, register the bundle in `config/bundles.php`:

```php
return [
    // ...
    Austral\FormBundle\AustralFormBundle::class => ['all' => true],
];
```

The configuration is optional: it only sets the [antispam protection](#antispam-protection), off by default for every
form. To render the forms with the minimal theme:

```yaml
# config/packages/twig.yaml
twig:
    form_themes: ['@AustralForm/form/austral-layout.html.twig']
```

## Usage

### Describe the form

```php
use Austral\FormBundle\Field;
use Austral\FormBundle\Layout\Fieldset;
use Austral\FormBundle\Layout\Group;
use Austral\FormBundle\Mapper\FormMapper;

$mapper = $mapperFactory->create('form_austral', Page::class, $page, function (FormMapper $mapper) use ($security): void {
    $mapper->addFieldset('fieldset.content')
        ->add(Field\TextField::create('title', ['required' => true, 'picto' => 'austral-picto-text']))
        ->add(Field\WysiwygField::create('content'))
        ->addGroup('dates')
            ->setDirection(Group::DIRECTION_ROW)
            ->add(Field\DateField::create('publishedAt'))
            ->add(Field\SwitchField::create('isPublished'))
            ->end()
        ->end();

    $mapper->addFieldset('fieldset.seo', null, Fieldset::POSITION_RIGHT)
        ->setVisible(fn (): bool => $security->isGranted('ROLE_SEO'))
        ->add(Field\TextField::create('refTitle'));
});
```

`$mapperFactory` is the service `austral.form.mapper_factory`. A `FormMapper` is not a service: create one per
form. Fields added to the mapper itself go to a default fieldset at the bottom, without label.

`addDevFieldset()` adds the fieldset of development (`FormMapper::DEV_FIELDSET`, label `fieldset.dev.config`,
collapsed), or returns it when it exists. It is always rendered first, even when it is added after the other fieldsets
(by a listener). form-bundle knows no role: give its visibility yourself.

```php
$mapper->addDevFieldset()
    ->setVisible($security->isGranted('ROLE_ROOT'))
    ->add(Field\TextField::create('keyname'));
```

The `<form>` itself: `setAttr()` gives its attributes (they replace the `attr` given to the form type, `false` removes
one), `setHtml5Validate(true)` removes its `novalidate`. The theme of design-bundle sends a form with its ReloadTrigger
module (`data-reload-trigger`) by default:

```php
$mapper->setAttr(['data-reload-trigger' => false]);                                     // a classic submit
$mapper->setAttr(['data-reload-trigger-options' => json_encode(['refresh' => ['default' => '#content']])]);
```

### Actions

The mapper also holds the actions of the page of the form (links and buttons), `Action` of
[austral/contracts](https://github.com/austral-project/contracts). form-bundle does not render them: the page of the
form does (the headband of the form of admin-bundle, which adds its default actions before the configuration).

```php
use Austral\Contracts\Action\Action;

$mapper->addAction(new Action('preview', [
    'url' => $previewUrl,
    'picto' => 'austral-picto/eye',
    'target' => '_blank',
    'granted' => $security->isGranted('ROLE_PAGE_PREVIEW'),
]), 10);

$mapper->hasAction('duplicate');  // added before, not removed
$mapper->removeAction('duplicate');
$mapper->getActions();            // sorted by position, then by order of addition
```

- An action with the same name replaces the previous one, at its new position.
- The mapper checks no right: only the option `granted` of an action (bool or closure of the object of the form)
  decides whether it is shown. `getActions()` is not filtered: `buildView($object)` returns `null` for an action that
  is not granted.

### Build and handle it

```php
use Austral\FormBundle\Form\Type\AustralFormType;

$form = $formFactory->createNamed($mapper->getName(), AustralFormType::class, $page, ['mapper' => $mapper]);

$result = $formHandler->process($form, $request, fn () => $entityManager->flush());
if ($result->isSaved()) {
    // ...
}
```

`createNamed()` keeps the HTML names of the mapper (`form_austral[title]`) and allows several Austral forms on
the same page. `$formHandler` is the service `austral.form.handler`; `process()` returns a `FormResult`
(`getStatus()`: `not_submitted`, `error` or `success`).

### Fields

| Field | Symfony type | Notes |
|-------|--------------|-------|
| `TextField` | `TextType` | |
| `TextareaField` | `TextareaType` | height: `HEIGHT_AUTO`, `HEIGHT_MIDDLE`, `HEIGHT_BIG` |
| `WysiwygField` | `TextareaType` | `wysiwyg_options`: configuration of the editor; `variables`: variables inserted as `%key%` (`false`: none, `null`: those of the bundles); `linkSelector` (`false`): the button "Internal link", which asks the component that offers the links (the selector of content-block-bundle) for a link inserted in the text; `buttonLink` (`false`): the button "Button", which turns a link into a button (`<a data-button>`); `true`, or the URL of an inserted button (`'%url%'`) |
| `CodeField` | `TextareaType` | code editor (colors, line numbers): `language` (`php`, `yaml`, `twig`...), `language_field`: another field of the form which has the language; the code is not trimmed, its line endings become `\n` |
| `NumberField` | `NumberType`, `IntegerType` | option `integer`; buttons − / + (`counter`, on by default), `min`, `max`, `step` |
| `SwitchField` | `CheckboxType` | colors; `appearance`: switch or checkbox |
| `ChoiceField` | `ChoiceType` (expanded) | radios or checkboxes in a list, colors by choice |
| `SwitcherField` | `ChoiceType` (expanded) | radios side by side (switcher), colors by choice; `theme`: solid, soft, underline; `switcher_size`: full, compact |
| `SelectField` | `ChoiceType`, `EnumType` | Choices.js (`select_options`), tags, option `enum` |
| `EntityField` | `EntityType` | `entity_class`, `query_builder`, `choice_label`; create / edit an object in a modal (`allow`, `admin_module`, `create_url`, `edit_url`) |
| `DateField` | `DateType` | single text input, date picker |
| `TimeField` | `TimeType` | single text input, timepicker |
| `ColorField` | `TextType` | color picker |
| `PasswordField` | `RepeatedType`, `PasswordType` | `repeat`, `match` (Regex) |
| `PhoneField` | `PhoneType` (`TelType`) | input `tel`; `full_field` / `country_field`: hidden fields of the international number and of the country; `default_country` |
| `UploadField` | `FileType` | size, MIME types, image sizes, croppers |
| `CollectionEmbedField` | `CollectionType` | entries built from a mapper, variants |
| `SymfonyField` | any | any Symfony form type in the Austral layout |
| `TemplateField` | — | display only: a template at its place in the layout |

Options of every field: `label` (default `fields.<name>.entitled`, `false` for none), `required`, `attr`,
`row_attr` (attributes of the row of the field, the `row_attr` of Symfony: `['class' => 'my-row', 'data-x' => '1']`),
`constraints`, `mapped`, `getter`, `setter`, `placeholder`, `picto`, `helper`, `size`, `class`,
`container_class`, `label_position`, `before` / `after` (HTML, template or Twig component, in the box of the field), `outside` (the same, under the box, in the row of the field), `template`,
`template_vars`, `visible` (boolean, closure, or `[callable, ...arguments]`), `auto_constraints` and
`form_options` (given as they are to the Symfony type, they win over the shortcuts). An unknown option throws.

A field that is not visible, or inside a node that is not visible, is not added to the form: it is neither
rendered nor submitted, so its data is never changed.

### Choices that follow another field

The choices of a `SelectField` can depend on another value of the same form: `dynamic_choices` gives them for the
data of the parent form (the object, then the submitted array), and `select_options.source` loads them again in the
browser when the field `from` changes. The URL returns `[{"value": "…", "label": "…"}]`.

```php
Field\SelectField::create('city', ['All' => 'all'], [
  'dynamic_choices' => fn (mixed $data): array => $this->cities($data instanceof Address ? $data->getCountry() : ($data['country'] ?? null)),
  'select_options' => ['source' => ['url' => '/cities?country={value}', 'from' => 'country']],
]);
```

### Create or edit an entity in a modal

Next to an `EntityField`, the admin can open the form of the admin module of the entity in a modal: a button to
create an object (added and selected in the select once saved) and a button to edit a selected one. `allow.create`
and `allow.edit` are `true` by default. `admin_module` is the key of the module when several modules manage the
entity class.

```php
Field\EntityField::create('tags', Tag::class, ['multiple' => true, 'allow' => ['create' => false]]);
Field\EntityField::create('author', User::class, ['admin_module' => 'editor']);
```

form-bundle checks no right and builds no URL: the admin fills `create_url` / `edit_url` when the field is built
(`austral.form.field.build`). `edit_url` contains the token `__id__`, replaced by the script with the value of the
selected option. With a URL and its `allow` option on, the select gets `data-entity-create` / `data-entity-edit`, and
`form.vars.austral.widget` has `create_url` / `edit_url`. Without URL, nothing is rendered. An expanded field
(`form_options.expanded`: checkboxes or radios) has no button: both URLs are `null`.

### Numbers

`NumberField` is a `NumberType`, or an `IntegerType` with `integer`. With `counter` (`true` by default, for an integer
as for a decimal number), the theme of design-bundle renders a button − before the input and a button + after it:
they remove / add `step` (`1` by default, also for a decimal number: the `scale` of `NumberType`, in `form_options`,
does not change it), without going under `min` or over `max` (`int`, `float` or `null`: no bound). `counter: false`
renders the input alone. The slots `before` / `after` of the field stay, between the buttons and the input. With
`auto_constraints`, `min` / `max` are checked on the server too (`Range`). For an integer field, `min`, `max` and
`step` are whole numbers; `max` is not under `min`, `step` is greater than 0.

```php
Field\NumberField::create('quantity', ['integer' => true, 'min' => 1, 'max' => 10]);
Field\NumberField::create('rating', ['min' => 0, 'max' => 5, 'step' => 0.5]);
Field\NumberField::create('price', ['counter' => false, 'form_options' => ['scale' => 2]]);
```

### Phone numbers

`PhoneField` is an input `tel` (`PhoneType`, block prefix `austral_phone`) for the number typed. With `full_field`
and `country_field`, it adds two hidden fields (`HiddenType`) next to it, in the same form: the international number
(E.164, `+33612345678`) and the country of the number (ISO 3166-1 alpha-2, lowercase, `fr`). The phone script of
design-bundle (intl-tel-input) fills them in the browser. Each one is mapped on the property of its name, or read and
written by the options given in `full_field_options` / `country_field_options` (any option of `HiddenType`: `getter`,
`setter`, `property_path`, `attr`...). Without these options, the field is a single input. `default_country` (two
letters, `null` by default) is the country shown when the field has no country yet.

```php
Field\PhoneField::create('phone', [
  'full_field' => 'phoneFull',
  'country_field' => 'phoneCountry',
  'default_country' => 'fr',
]);
```

The hidden fields keep their errors (no bubbling): the themes show them in the row of the field, where they render
the hidden fields too. A form that already has a field with the name of a hidden field throws a `LogicException`.

With `auto_constraints`, the values are checked without library of phone numbers (no new dependency): the number
typed has digits, spaces and `+ ( ) . / -` only (30 characters at most, `errors.phone.number`), the international
number is `+` and 2 to 15 digits (`errors.phone.full`), the country two lowercase letters (`errors.phone.country`).
Empty values are valid. Whether the number exists in its country is not checked: the script of design-bundle does it
in the browser. The messages are translated in the domain `validators` (en, fr).

### Automatic constraints

With `auto_constraints` (default), a field receives constraints deduced from the Doctrine mapping of the data
class (`DoctrineConstraintGuesser`): `NotNull` for a required field or a column that is not nullable, `Length`
for a string column, `Type` / `DateTime` and `UniqueEntity` for a text field. Some fields add their own, computed
after the `field.build` event: `File` and `Image` for `UploadField`, `Regex` for `PasswordField` and `PhoneField`, `Range` for a `NumberField` with `min` / `max`. A `NotNull`
constraint makes the field required. A `Length` given without `max` keeps the maximum length of the column. For the
data class of a translated entity (austral/entity-translate-bundle), the columns of its translation are read too.

What an empty value becomes, for a column that is not nullable (the setters of `make:entity` refuse `null`):

| Field | Empty value |
|---|---|
| nothing said about `required`, or `required: true` | error `errors.not_null`, the object keeps its value |
| text field with `required: false` (or `form_options.required: false`) on a text column | stored as `''` |
| number, date, choice, password with `required: false` | error `errors.not_null`: there is no empty value for them |

A nullable column receives `null`. The option `setter`, `form_options.empty_data` and the constraints of the project win.

The messages are translated in the domain `validators` (en, fr); an application overrides them in its own
`translations/validators.*.yaml`. A `PasswordField` whose name is not `plainPassword` needs its own keys:
`errors.<name>.regex` and `field.error.<name>.repeat`.

### Collections

```php
$itemMapper = new FormMapper('item', GalleryItem::class);
$itemMapper->addFieldset('item')
    ->setLabelParametersResolver(fn (Fieldset $fieldset, ?object $item): array => ['%label%' => $item?->getLabel()])
    ->add(Field\TextField::create('label'));

$mapper->add(Field\CollectionEmbedField::create('items', [
    'entry' => ['mapper' => $itemMapper],
    'sortable' => ['value' => 'position', 'editable' => true],
    'button' => 'button.new.item',
]));
```

Each entry is an Austral form with its own layout, constraints and events. With `addVariant()`, a
`CollectionEmbedField` is a container of several collections (one by type), each one usually with a getter and
a setter filtering the same property.

### Custom fields

```php
final class PathField extends TextField
{
    protected function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver->setDefault('prefix', '/');
    }

    protected function getWidget(): array
    {
        return ['prefix' => $this->options['prefix']];
    }
}
```

A field extends `Field` (or `TextField`, `CollectionEmbedField`), sets `$symfonyType` and can override
`configureOptions()`, `getSymfonyOptions()`, `getWidget()` (display data, `form.vars.austral.widget`),
`getAutoConstraints()` and `addToForm()` (to add form listeners).

## Antispam protection

Any Symfony form can be protected against the robots, without external service. The protection is off by default
(`antispam: false`). Its layers, in the order they are checked:

| Layer | Refuses | `low` | `medium` | `high` |
|-------|---------|-------|----------|--------|
| `honeypot` | a hidden field that is filled | yes | yes | yes |
| `token` | a form that was not displayed by the site, or too long ago (`token_ttl`) | yes | yes | yes |
| `delay` | a form sent too soon after its display (`min_delay`) | yes | yes | yes |
| `rate_limit` | too many submissions of an IP, by form (an IPv6 counts for its /64 network) | yes | yes | yes |
| `content` | too many links, a forbidden word, a disposable email | when set | when set | when set |
| `challenge` | no valid solution of the proof of work, or a solution already used | no | yes | yes, longer |

`low` needs no JavaScript. `medium` and `high` need the [route](#route-of-the-challenge) and the
[script](#script). A refused form has one error on its root (`errors.antispam`, or `errors.antispam_rate_limit` for the layer
`rate_limit`, domain `validators`), and keeps the values typed.

### Protect a form

The option `antispam` exists on every form type. It is read on the root form only: it does nothing on a sub-form.

```php
final class ContactType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['antispam' => true]);
    }
}
```

An Austral form takes it from its mapper:

```php
$mapper->setAntispam('high');
```

| Value | Protection |
|-------|------------|
| `false` | none (default) |
| `true` | the level `default_level` (`medium`) |
| `'low'`, `'medium'`, `'high'` | this level |
| an array | the key `level` (optional), and any setting to change for this form |

```php
$mapper->setAntispam([
    'level' => 'medium',
    'display' => 'checkbox',
    'min_delay' => 5,
    'rate_limit' => ['limit' => 3, 'interval' => '1 hour'], // false: no limit
    'content' => ['max_links' => 2],
]);
```

The array accepts the keys of a level (`honeypot`, `delay`, `rate_limit`, `challenge`, `max_number`) and `display`,
`min_delay`, `token_ttl`, `challenge_ttl`, `honeypot_name` and `content`. A list given in `content` replaces the one of
the configuration. An unknown key or a value that is not valid throws.

A protected form cannot have a field with the name of its honeypot, nor a field named `antispam`, `_antispam_token` or
(with a challenge) `_antispam_solution`: it throws a `LogicException`. Give another `honeypot_name` when `website_url` is
one of your fields.

### Configuration

All the keys are optional, these are the default values:

```yaml
# config/packages/austral_form.yaml
austral_form:
  antispam:
    enabled: true                 # false: no form is protected, whatever its option
    secret: ~                     # signs the tokens and the challenges; null: the secret of the application (kernel.secret)
    cache_pool: cache.app         # Symfony cache pool of the limits and of the used challenges
    provider: ~                   # id of a service AntispamProviderInterface; null: the proof of work
    default_level: medium         # level of the option true: low, medium or high
    log_level: notice             # level of the refused submissions in the channel austral_antispam
    challenge_rate_limit:         # challenges given to an IP, all forms together
      limit: 30
      interval: 1 minute

    # Settings of every form, that a form can change in its option
    display: invisible            # invisible, or checkbox: the visitor ticks a box to start the proof of work
    min_delay: 3                  # seconds between the display and the submission; less than token_ttl
    token_ttl: 43200              # seconds during which a displayed form can be sent (12 hours)
    challenge_ttl: 600            # seconds during which a challenge can be used, once
    honeypot_name: website_url    # must not be the name of a field of the form
    rate_limit:                   # submissions of an IP, by form
      limit: 10
      interval: 10 minutes
    content:                      # nothing is checked by default
      max_links: ~                # links in the whole form; null: no limit
      forbidden_words: []         # whole words, whatever their case
      disposable_domains: []      # domains of emails, with their subdomains

    # Layers of each level; max_number: greatest number to find, the time of the proof of work
    levels:
      low: { honeypot: true, delay: true, rate_limit: true, challenge: false, max_number: 500000 }
      medium: { honeypot: true, delay: true, rate_limit: true, challenge: true, max_number: 500000 }
      high: { honeypot: true, delay: true, rate_limit: true, challenge: true, max_number: 1500000 }

when@test:
  austral_form:
    antispam:
      enabled: false
```

### Route of the challenge

The browser asks for its proof of work at `/_austral/form/antispam/challenge` (`austral_form_antispam_challenge`).
Import the route for the levels `medium` and `high`:

```yaml
# config/routes/austral_form.yaml
austral_form:
    resource: '@AustralFormBundle/config/routes.yaml'
```

It uses no session and its answer is never cached. It must stay public in the `access_control` of the application.

### Script

The script is the npm package `@austral/form`, installed from `vendor` and built by the project (webpack 5, Webpack
Encore). It has no dependency.

```json
{
  "devDependencies": {
    "@austral/form": "file:vendor/austral/form-bundle"
  }
}
```

```js
// in an entry loaded by the pages of the protected forms
import "@austral/form/antispam";
```

It defines the element `<austral-antispam>`, rendered in the form: a form added to the page later (AJAX) starts by
itself. The proof of work runs in a worker, as soon as the visitor uses the form (`invisible`) or ticks the box
(`checkbox`). A form sent before the end waits, then is sent again with `requestSubmit()`. Once ticked, the box
cannot be unticked, except after an error.

A Content Security Policy with `script-src 'self'` and `connect-src 'self'` needs no other rule: nothing is inline. A
policy that has its own `worker-src` (or `child-src`) needs `'self'` there too. The browsers refuse a worker of another
origin: serve the build from the domain of the site.

### Rendering of the protection

`form(form)`, `form_end(form)` and `form_rest(form)` render the protection, with any form theme. In a form written by
hand, choose its place with:

```twig
{% if form.antispam is defined %}{{ form_row(form.antispam) }}{% endif %}
```

`form.antispam` does not exist when the form is not protected, `enabled: false` included: keep the test.

The theme `@AustralForm/form/antispam.html.twig` is added before the form themes of the application, which can replace
its blocks:

| Block | Content |
|-------|---------|
| `austral_antispam_row` | the widget, without label nor error |
| `austral_antispam_widget` | token and honeypot, then the challenge when the form has one |
| `austral_antispam_challenge` | `<austral-antispam>`: the solution, the checkbox (`checkbox`), the status, the `<noscript>` |

In these blocks, `form.vars.antispam` (the variable `antispam`) is the view contract:

| Key | Value |
|-----|-------|
| `display` | `invisible` or `checkbox` |
| `token` | `id`, `name`, `value` |
| `honeypot` | `id`, `name`; `null` without honeypot |
| `solution` | `id`, `name`; `null` without challenge |
| `provider` | variables of the provider: `challenge_url` for the proof of work; empty without challenge |

The script reads, on `<austral-antispam>`, `data-display`, `data-challenge-url` and `data-token`; inside it,
`[data-antispam-solution]` and `[data-antispam-checkbox]`. It sets `data-state`: `idle`, `running`, `verified` or `error`.

The messages are in the page, in the zone `[data-antispam-status]` (`role="status"`, `aria-live="polite"`): one element
`[data-antispam-message]` for each of `running`, `verified`, `error` and `required`, all with the attribute `hidden`. The
script shows the one of the moment by this attribute and never changes a text: a theme renders them as it wants. They are
translated in the domain `austral` (`form.antispam.*`, en, fr).

The honeypot is hidden by the attribute `hidden` of its container, which also has the class `visually-hidden`: a
stylesheet must not show it.

### Another provider

A service of the application replaces the proof of work, for example Turnstile:

```php
use Austral\FormBundle\Antispam\AntispamOptions;
use Austral\FormBundle\Antispam\AntispamProviderInterface;

final class TurnstileProvider implements AntispamProviderInterface
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $siteKey,
        private readonly string $secretKey,
    ) {
    }

    public function getViewVars(AntispamOptions $options): array
    {
        return ['site_key' => $this->siteKey];
    }

    public function verify(string $form, AntispamOptions $options, string $solution, ?string $ip): bool
    {
        try {
            $answer = $this->httpClient->request('POST', 'https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'body' => ['secret' => $this->secretKey, 'response' => $solution],
            ])->toArray();
        } catch (ExceptionInterface) { // Symfony\Contracts\HttpClient\Exception
            return false;
        }

        return true === ($answer['success'] ?? null);
    }
}
```

```yaml
austral_form:
  antispam:
    provider: App\Antispam\TurnstileProvider
```

```twig
{# in a form theme of the application #}
{%- block austral_antispam_challenge -%}
  <div class="cf-turnstile" data-sitekey="{{ antispam.provider.site_key }}" data-response-field-name="{{ antispam.solution.name }}"></div>
{%- endblock -%}
```

A theme given to a form (`{% form_theme form '...' %}`) wins over the themes of the application: when it has its own block
`austral_antispam_challenge`, as the theme of design-bundle, give yours after it, in the list of `form_theme`.

The other layers do not change. The route and the script of the bundle are not needed; the script of the service is
loaded by the application, and its domains are added to the Content Security Policy. The solution is a text of 8192
bytes at most.

### Refused submissions

Each refusal is logged in the Monolog channel `austral_antispam`, at `log_level`, and dispatches
`austral.form.antispam.rejected`. Neither has the submitted content nor the whole IP (IPv4 without its last byte, IPv6
without its last 8 bytes).

```php
#[AsEventListener(event: FormEvents::ANTISPAM_REJECTED)]
public function onRejected(AntispamRejectedEvent $event): void
{
    $event->getForm();  // name of the form, or the block prefix of its type without name
    $event->getLayer(); // AntispamLayer: Honeypot, Token, Delay, RateLimit, Content or Challenge
    $event->getIp();    // masked, null when unknown
    $event->getDate();
}
```

```yaml
# config/packages/monolog.yaml
monolog:
    handlers:
        antispam:
            type: rotating_file
            path: '%kernel.logs_dir%/antispam.log'
            level: notice
            channels: ['austral_antispam']
```

### Limits to know

- **Proxy**: behind a proxy or a load balancer, set `framework.trusted_proxies`. Otherwise every visitor has the IP of
  the proxy, and they all share the same limits.
- **Lock**: the limits are exact with the service `lock.factory` of FrameworkBundle, enabled by the bundle
  (`symfony/lock`): do not disable `framework.lock`.
- **Several servers or containers**: `cache_pool` must be shared between them (Redis...), and the store of `framework.lock`
  too. The default store (semaphore or files) only locks its own server: simultaneous submissions could exceed a limit.
- **Cache out of order, or null adapter**: with the proof of work, every submission is refused (`medium`, `high`) and
  an error is logged; at `low`, nothing is limited anymore.
- **Without JavaScript**, a form at `medium` or `high` cannot be sent; a `<noscript>` tells it. Use `low` when it must.
- **`form.submit()`** in a script does not dispatch the event `submit`: the protection cannot wait for the solution, and
  the submission is refused when it is not ready. Use `form.requestSubmit()`.
- **Pages in cache**: keep the HTML of a protected form in cache for less time than `token_ttl`. After it, the first
  submission is refused; the form displayed again has a new token.
- **What it does not do**: it stops the mass of the robots, not a determined one that runs a browser. It replaces
  neither the CSRF protection nor a protection against the enumeration of the accounts (login, forgotten password).

## View contract

These variables are the contract between form-bundle and the themes. Their names do not change within a major
version.

**`form.vars.austral_layout`**, on the root form and on each entry of a collection: the visible nodes in
display order.

| Key | Nodes | Value |
|-----|-------|-------|
| `type` | all | `fieldset`, `group`, `modal`, `template`, `variants` |
| `id` | all | unique on the page: the id of the form view, then the id of the node (`form_austral-fieldset-content`, `form_austral_items_0-fieldset-item`, `form_austral_items___name__-fieldset-item` in a prototype) |
| `name`, `label`, `attr` | fieldset, group, modal | |
| `children` | fieldset, group, modal, variants | names of the fields (render them with `form_row(form[name])`) or nodes |
| `position`, `theme`, `collapse`, `show_label`, `label_parameters` | fieldset | `label_parameters` are computed with the data of the form (of the entry) |
| `direction`, `size`, `style` | group | CSS classes |
| `fieldname`, `modal`, `button` | modal | `button`: `label`, `picto` (`austral-picto/edit` by default), `class`, `data`, and the options of `Austral:Button` of design-bundle, `null` for its default: `size` (`default`, `lg`, `md`, `sm`, `xs`), `theme`, `color`, `align` (`default`, `centered`, `extended`), `full`, `hide_label` (the label read only by the screen readers) |
| `template`, `template_vars`, `austral` | template | display-only field |
| `austral` | variants | presentation of the container (`widget.choices`: choices by category) |

**`form.vars.austral`**, on each field: `picto`, `helper`, `size`, `class`, `container_class`, `field_class`
(short class name in camelCase, `textField`), `label_position`, `before`, `after`, `outside` (`html`, `template`,
`component`, `parameters`), `template`, `template_vars` and `widget` (display data of the field). `null` on a
form type that is not an Austral field. For a `NumberField`, `widget` has `counter`, `min`, `max` and `step`. For an `EntityField`, `widget` has
`multiple`, `tags`, `theme`, `create_url` and `edit_url` (`null` when off or not filled). For a `PhoneField`, `widget` has `full_field`, `country_field`, `default_country`, and
`key` (the id of the input, common to the three inputs), `full_id` and `country_id` (ids of the hidden fields, `null`
without them), added by `PhoneType` to the view.

**`form.vars.austral_entry`**, on each entry of a `CollectionEmbedField`: `sortable` (position of the entry).

**`form.vars.antispam`**, on the child view `antispam` of a protected form: see
[Rendering of the protection](#rendering-of-the-protection).

## Events

The names are the constants of `Austral\FormBundle\Event\FormEvents`.

| Event | Dispatched by | Object |
|-------|---------------|--------|
| `austral.form.configure_before` | `FormMapperFactory::create()`, before the configuration | `FormMapperEvent` |
| `austral.form.configure_after` | after the configuration, for the mapper and each mapper of its collections | `FormMapperEvent` |
| `austral.form.field.build` | `AustralFormType`, for each field before it is added, after the constraints of the guesser and before the ones of the field (the field can still change) | `FieldBuildEvent` |
| `austral.form.submit` | `FormHandler`, the request being handled, before the validity is read | `FormProcessEvent` |
| `austral.form.save_before` | `FormHandler`, the form being valid, before the save | `FormProcessEvent` |
| `austral.form.save_after` | `FormHandler`, after the save | `FormProcessEvent` |
| `austral.form.antispam.rejected` | `AntispamVerifier`, when the antispam protection refuses a submission | `AntispamRejectedEvent` |

`submit`, `save_before` and `save_after` are dispatched for the form, then for each entry of its collections,
with the mapper, form and data of the entry. An exception thrown by a listener is not caught.

## Services

| Id | Class |
|----|-------|
| `austral.form.mapper_factory` | `FormMapperFactory` |
| `austral.form.handler` | `FormHandler` |
| `austral.form.constraint_guesser` | `DoctrineConstraintGuesser` (also `ConstraintGuesserInterface`) |

`AustralFormType`, `PhoneType`, `PresentationTypeExtension` and `AntispamTypeExtension` are registered with their tags.
`AntispamProviderInterface` is an alias of the provider of the antispam protection.

## Documentation

The full documentation is available at https://austral.dev.

## Versions

| Bundle | Symfony | PHP | Branch |
|--------|---------|-----|---------|
| 4.x    | 7.4     | ≥ 8.4 | `4.x` |
| 3.1    | 5.4 / 6.4 | ≥ 8.0 | `3.1` (maintenance) |

See the [CHANGELOG](CHANGELOG.md) and, to upgrade from 3.1, [UPGRADE-4.0](UPGRADE-4.0.md).

## Contributing

Contributions are welcome: see the [contributing guide](https://github.com/austral-project/.github/blob/master/CONTRIBUTING.md). To report a security issue, follow the [security policy](https://github.com/austral-project/.github/blob/master/SECURITY.md).

## License

MIT, see [LICENSE](LICENSE).

## Credits

Created by [Matthieu Beurel](https://www.mbeurel.com). Sponsored by [Yipikai Studio](https://yipikai.studio).

Austral V4 is designed and maintained by Matthieu Beurel. Parts of the code, tests and documentation were written with the assistance of Claude (Anthropic); every change is reviewed by the maintainer.
