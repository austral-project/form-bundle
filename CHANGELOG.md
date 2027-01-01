# Changelog

All notable changes to this bundle are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html). All Austral bundles share the same major and minor version.

## [Unreleased]

Rewrite of the bundle: form-bundle builds and handles the forms and exposes a view contract; the rendering is
free (minimal theme here, admin theme in design-bundle). See [UPGRADE-4.0](UPGRADE-4.0.md) for the
correspondence between the 3.x API and the 4.0 API.

### Added

- Antispam protection of the forms, without external service nor dependency other than Symfony components: option `antispam` of every Symfony form (root form only) and `FormMapper::setAntispam()` / `getAntispam()`; `false` by default (nothing changes), `true` (the default level), `low`, `medium`, `high`, or an array of settings with an optional key `level`. `low`: honeypot, minimum delay and rate limit by IP, without JavaScript; `medium` and `high`: a proof of work solved by the browser too. Optional checks of the content (`max_links`, `forbidden_words`, `disposable_domains`). A refused form has one error (`errors.antispam`, or `errors.antispam_rate_limit` when an IP sends too many forms, domain `validators`) and keeps the submitted values.
- Configuration `austral_form.antispam`: default level, settings of the layers and of the levels, `secret`, `cache_pool`, `provider`, `log_level`, and `enabled` (`false`: no form is protected).
- Route `austral_form_antispam_challenge` (`GET /_austral/form/antispam/challenge`), to import from `@AustralFormBundle/config/routes.yaml` for the levels `medium` and `high`.
- npm package `@austral/form`, export `@austral/form/antispam`: the element `<austral-antispam>`, which solves the proof of work in a worker.
- `AntispamProviderInterface` and `austral_form.antispam.provider`: another check than the proof of work (Turnstile, reCAPTCHA...).
- View contract `form.vars.antispam` (child view `antispam` of the form) and theme `@AustralForm/form/antispam.html.twig`, added before the form themes of the application (blocks `austral_antispam_row`, `austral_antispam_widget`, `austral_antispam_challenge`).
- Event `FormEvents::ANTISPAM_REJECTED` (`austral.form.antispam.rejected`, `AntispamRejectedEvent`) and Monolog channel `austral_antispam`: the refused submissions, with a masked IP and without the submitted content.
- `CodeField` (`TextareaType` with the code editor of design-bundle, `data-code-editor`): options `language` (`null` by default: no colors) and `language_field` (the name of another field of the same form, whose value is the language). The code is not trimmed, its line endings become `\n`.
- Messages of the automatic constraints in French and in English (domain `validators`): required value, length, type, unique value, file, password (`plainPassword`). The keys (`errors.not_null`...) were displayed as they are.
- `FormMapper::addDevFieldset()` and `FormMapper::DEV_FIELDSET` (`devConfig`): adds the fieldset of development (label `fieldset.dev.config`, position master, collapsed), or returns it unchanged when it exists. It is always the first root node of `getNodes()` and of `form.vars.austral_layout`, whatever its order and the moment it is added (by a listener after the other fieldsets too), the other nodes keeping their order; a fieldset added with `addFieldset('devConfig', …)` is the same fieldset. form-bundle knows no role: the caller sets its visibility (`->setVisible($isRoot)`).
- Field option `outside`: a slot (HTML, template or Twig component, as `before` / `after`) under the box of the field, in its row (`form.vars.austral.outside`; the minimal theme renders it at the end of the row, after the errors).
- `WysiwygField`: option `wysiwyg_options.linkSelector` (`false` by default), the button "Internal link" of the editor of design-bundle, which asks the component that offers the links to choose (the selector of the internal links of content-block-bundle) for a link inserted in the text; left out of `data-wysiwyg-options` when `false`.
- `WysiwygField`: option `wysiwyg_options.buttonLink` (`false` by default; `true`, or the URL of an inserted button), the button "Button" of the editor of design-bundle: a link becomes a button, written `<a href="..." data-button="">`.
- Options `before_background` and `after_background` of `Field` (`bool`, `false` by default): the box of the slot before / after the value with a background; keys of `form.vars.austral` (`PresentationTypeExtension::DEFAULTS`)
- `FormMapper::setDefaultFieldsetWrapped(false)`: the default fieldset (fields added directly to the mapper) is rendered as its rows only, without the frame of a fieldset (layout node `rows` of `form.vars.austral_layout`).
- `AustralFormType`: a stateless form type, the `FormMapper` is given in its `mapper` option; block prefix `austral_form`.
- `FormMapperFactory` (`austral.form.mapper_factory`) and `FormHandler` (`austral.form.handler`), returning a `FormResult`.
- Layout tree `Layout\Fieldset`, `Layout\Group`, `Layout\Modal`: ids computed from the view id (unique in each entry of a collection and in the prototype), explicit order, visibility by boolean or closure, label parameters computed with the data of the form.
- `FormMapper::setAttr()` / `getAttr()`: the attributes of the `<form>` (root view), replacing the `attr` given to the form type; `false` removes one.
- `Fieldset::setTheme()` (`THEME_PRIMARY`, `THEME_SECONDARY` by default): theme of the section of the fieldset, `theme` in `form.vars.austral_layout`.
- `FormMapper::addAction(Action $action, int $position = 0)`, `hasAction()`, `removeAction()` and `getActions()`: the actions of the page of the form (links and buttons, `Austral\Contracts\Action\Action` of austral/contracts), sorted by position then by order of addition, an action with the same name replacing the previous one (as the actions of `ListMapper` of list-bundle). The mapper checks no right: only the option `granted` of an action decides whether it is shown (`getActions()` is not filtered, the view of a refused action is `null`). form-bundle does not render them: the page of the form does (headband of admin-bundle). `austral/contracts` is required.
- View contract: `form.vars.austral_layout`, `form.vars.austral` (with `widget`, the display data of a field) and `form.vars.austral_entry`.
- `PresentationTypeExtension`: option `austral` on every form type.
- `DoctrineConstraintGuesser` (`austral.form.constraint_guesser`, `ConstraintGuesserInterface`): the automatic constraints read the Doctrine mapping themselves.
- `Field::getAutoConstraints()` (computed after `field.build`) and `Field::addToForm()`: a field adds its own constraints and form listeners.
- Events `FormEvents::CONFIGURE_BEFORE`, `CONFIGURE_AFTER`, `FIELD_BUILD`, `SUBMIT`, `SAVE_BEFORE`, `SAVE_AFTER`, dispatched to the sub-forms without relay.
- `CollectionEmbedField`: option `entry.mapper`, variants (`addVariant()`, `setVariants()`), position of each entry in `form.vars.austral_entry.sortable`.
- `Field` option `row_attr`: the attributes of the row of the field, given to the `row_attr` option of Symfony (merged with the `row_attr` of `form_options`, the option of the field wins), rendered on the `.field-row` by the theme of design-bundle.
- `Field` option `mcp_description` (`null` by default, `null` or `string`): the description of the field for an AI, read by mcp-bundle when the helper of the field is not enough; not given to the Symfony form type.
- `SelectField` option `dynamic_choices` (closure receiving the data of the parent form, the object then the submitted array, returning `label => value`): choices that depend on the other values of the form, added to `choices` when the data is set and when the form is submitted, so the submitted value is still checked by Symfony.
- `select_options.source` (`{url, from}`) of `SelectField` and `EntityField`: the select of design-bundle loads its choices again from the JSON of `url` (`[{value, label}]`, `{value}` replaced by the value of the field `from` of the same form) when the field `from` changes.
- `EntityField` options `allow` (`create`, `edit`: `bool`, `true` by default), `admin_module` (`null` or `string`, `null` by default: the key of the admin module of the entity, when it cannot be found from the entity class), `create_url` and `edit_url` (`null` or `string`, `null` by default; `edit_url` contains the token `__id__`, replaced by the script with the value of the selected option), and `isCreateEnabled()`, `isEditEnabled()`, `getAdminModule()`, `getCreateUrl()`, `getEditUrl()`: create an object or edit a selected one in a modal, with the form of the admin module of the entity. form-bundle does not build the URLs and checks no right: the admin fills `create_url` / `edit_url` on `austral.form.field.build`. With a URL and its `allow` option on, the select gets `data-entity-create` / `data-entity-edit` and `form.vars.austral.widget` has `create_url` / `edit_url` (`null` otherwise). Never on an expanded field (`form_options.expanded`: no select).
- `SwitcherField` (`ChoiceType`, expanded): radios shown side by side as the switcher of design-bundle, with the choices and the colors of `ChoiceField` (`colors` of a choice, `choices_colors`); options `theme` (`THEME_SOLID` by default, `THEME_SOFT`, `THEME_UNDERLINE`) and `switcher_size` (`SIZE_FULL` by default, `SIZE_COMPACT`), exposed as `form.vars.austral.widget.theme` and `.size`; never `multiple`. It replaces `ChoiceField` with `direction` `vertical` and the `choiceElement` theme of the selects.
- `PhoneField` (`PhoneType`, a `TelType` with the block prefix `austral_phone`, tagged `form.type`): input `tel` of the number typed; options `full_field` / `country_field` add the hidden fields of the international number (E.164) and of the country (ISO 3166-1 alpha-2, lowercase) next to it, in the same form, mapped on their name or by `full_field_options` / `country_field_options` (options of `HiddenType`: `getter`, `setter`...); option `default_country` (two letters, `null` by default). `form.vars.austral.widget`: `full_field`, `country_field`, `default_country`, `key` (id of the input), `full_id`, `country_id`. With `auto_constraints`, `Regex` on the three values (`errors.phone.number`, `errors.phone.full`, `errors.phone.country`, translated in the domain `validators`, en and fr), without library of phone numbers. The minimal theme renders the hidden fields and their errors in the row of the field.
- `AbstractChoiceField`: base of `ChoiceField` and `SwitcherField` (choices, colors, `getChoices()`, `getColorsByChoices()`, `COLORS`).
- `NumberField` options `counter` (`bool`, `true` by default), `min`, `max` (`int`, `float` or `null`, `null` by default) and `step` (`int` or `float` greater than 0, `1` by default, whole numbers for an integer field; `max` not under `min`), exposed as `form.vars.austral.widget` (`counter`, `min`, `max`, `step`): the theme of design-bundle renders the buttons − and + around the input by default, for an integer as for a decimal number; `counter: false` for the input alone. With `auto_constraints`, `Range` of `min` / `max`.
- `SelectField` option `enum`, `tag_choices`; `NumberField` option `integer`; `SwitchField` option `appearance`; `TimeField` option `picker`.
- `WysiwygField` option `wysiwyg_options.tagStyles`: the CSS properties allowed per tag in the editor of design-bundle, tags => properties joined with `|` (`'tagStyles' => ['p' => 'padding-left']`), added to the defaults of the editor. Empty by default, and then left out of `data-wysiwyg-options`. `color`, `background-color`, `font-size` and `font-family` have an effect only when the matching button is in the toolbar (no button of the toolbar for now).
- Minimal theme `@AustralForm/form/austral-layout.html.twig`.
- Options `size`, `theme`, `color`, `align`, `full` and `hide_label` of the button of a `Layout\Modal` (`button` option), those of `Austral:Button` of design-bundle, `null` (the default of the button) by default; `size` and `align` limited to the values of the button.
- Unit, integration and rendering tests, `ContainerTest`.
- `WysiwygField` option `wysiwyg_options.variables`: the variables the editor of design-bundle inserts as `%key%` (button "Insert a variable"): a list of `['key' => ..., 'label' => ..., 'group' => ...]` (key: letters, digits, `.`, `_`, `-`; label: the key by default; group: none by default), `false` for no variables, or `null` (default) to accept the variables given by the bundles. `acceptsVariables()` and `setVariables()` let a listener of `austral.form.field.build` give its variables to the fields that accept them (website-bundle: its configuration variables). Only the keys, labels and groups are written in `data-wysiwyg-options`, never a value; no list, `false` or an empty list: no `variables` key, no button.

### Changed

- A field with a `NotBlank` (of the default group, without `allowNull`) is shown as required: `required` in its view, also without the option `required`. Only its view: neither its validation nor the choices of a select change (WCAG 3.3.2, RGAA 11.10)
- **BREAKING** `ConstraintGuesserInterface::guessFieldOptions()`: the options of the Symfony form type deduced from the column; a guesser of the project implements it (`return [];` for none)
- **BREAKING** A text field with an explicit `required: false` on a text column that is not nullable is no longer required: its empty value is stored as `''`. Without the option `required`, the column decides as before (required)
- **BREAKING** The fields of a translated entity (`TranslateMasterInterface`) receive the constraints of the columns of its translation (`NotNull`, `Length`, `Type`): they had none
- **BREAKING** The minimal theme is `@AustralForm/form/austral-layout.html.twig` (kebab-case, as the form theme of design-bundle), without alias: `@AustralForm/form/austral_layout.html.twig` no longer exists
- Structure recommended by Symfony: `config/`, `templates/` and `translations/` at the root of the package (`AustralFormBundle::getPath()`); the Twig namespace `@AustralForm` does not change
- The default picto of the button of a `Layout\Modal` is `austral-picto/edit` (it was `austral-picto-edit`, a name of the 3.x pictos).
- **BREAKING** Every PHP file is in strict mode (`declare(strict_types=1)`): a scalar of the wrong type given to a method of the bundle (an `int` for a `string`, a numeric string for an `int`…) throws a `TypeError` instead of being converted
- `Group`: one style, `STYLE_CARD` (`card-content`), instead of `STYLE_BOOLEAN` and `STYLE_WHITE`.
- `DateField`, `TimeField`, `ColorField`, `SwitchField`: options aligned with the scripts of design-bundle.
  - `DateField`: `date_format` is `dd/MM/yyyy` or `yyyy-MM-dd`; `datepicker_options` has `language`, `locale` (from `date_format`), `dateLimitMin`, `dateLimitMax` and `visible`.
  - `TimeField`: `timepicker_options` (`language`, `choicesEnabled`, `visible`) and `data-timepicker` instead of `clockpicker_options` and `data-clockpicker`; `with_seconds` follows `choicesEnabled`.
  - `ColorField`: `colorpicker_options` in the shape of Pickr (`preview` and `interaction` inside `components`); `swatches: null` hides the swatches; no `data-colorpicker-element`.
  - `SwitchField`: `button_colors` and `background_colors` are `null` by default and set the variables of the theme of the toggle.
- `SwitchField`: never `required` for Symfony (the attribute `required` of a checkbox made the browser refuse the form while it was not checked; a boolean column made the field required by its `NotNull` constraint, which stays); `form_options` can still set it.
- `SwitchField`: `title`, `summary` and `pictos` removed (never rendered, already in 3.x).
- `ChoiceField`: `colors` of a choice and `choices_colors` (`backgroundHighlight`, `color`, `colorHover`, `colorChecked`), applied by the switcher and the choice list of design-bundle, instead of `styles`, `choices_styles` and `choice_style`; no color by default (colors of the theme).
- PHP 8.4 and Symfony 7.4 minimum.
- A field has a single level of options; `setOptions()` merges instead of replacing every option.
- A field that is not visible is not added to the form (as in 3.x), also when it is inside a node that is not visible.
- `submit`, `save_before` and `save_after` are dispatched for each entry of a collection with the mapper, the form and the data of the entry (in 3.x, once with the form of the whole collection).
- An exception thrown by a listener or by the save is no longer turned into a form status.
- `UploadField` adds `File` (size, MIME types and their extensions, messages) and `Image` (when an image size is limited) itself, even without Doctrine mapping; its messages are `null` until given (`hasMaxSizeMessage()`, `hasMimeTypesMessage()`, `hasMaxSize()`, `hasImageSizes()`).
- Explicit services, no autowiring nor autoconfiguration.
- The dependencies used by the bundle are declared; `austral/entity-bundle` and `austral/tools-bundle` are no longer required.

### Fixed

- No `autocomplete` on the checkboxes, the radios, the files and the hidden inputs (`SwitchField`, `SwitcherField`, `ChoiceField`, `UploadField`, hidden fields of `PhoneField`): HTML does not allow it (RGAA 8.2). To keep a browser from putting back their former state, `autocomplete="off"` goes on the form.
- An empty field refused by a `NotBlank` and by the `NotNull` deduced from its column shows one message, not two; the errors of the form are unchanged.
- The default pictos of `DateField` and `TimeField` are `austral-picto/calendar` and `austral-picto/clock`, the names of the pictos of the design system (were `austral-picto-calendar`, `austral-picto-clock`).
- Emptying a required field (text, number, date, choice) of an entity whose setter refuses `null` (`setTitle(string $title)` of `make:entity`) gave an error 500 instead of the message `errors.not_null`: the `null` is not written in the object, the field has its error.
- Emptying a required text of the translation of an entity gave an error 500 of the database.
- `TextField::create()` and `CollectionEmbedField::create()` create the class they are called on: a field that extends them without its own `create()` was a plain `TextField` or `CollectionEmbedField`, without its options nor its constraints.
- A `Length` constraint without `max` keeps the maximum length of the column: the deduced constraint was dropped, a text too long passed the validation.
- The entries of a `CollectionEmbedField` were translated in the domain `form` whatever the domain of their form: a `FormMapper` without `setTranslationDomain()` now takes the domain of its parent form (`translation_domain` option null), a form of its own keeping `FormMapper::DEFAULT_TRANSLATION_DOMAIN` (`form`); `FormMapper::hasTranslationDomain()`
- `SelectField`: the key `enabled` of `select_options` (whether Choices.js is used, attribute `data-select`) is no longer given to Choices.js with its options.
- `FormMapper::getFieldset()` always returned `null`.
- The ids of the layout used a static suffix shared by every form (`keynameAfter`) and the prefixes of `self::` instead of `static::`.
- The form type kept the mapper of the first form it built (shared service with a state).
- `uploadFieldEditor()` registered the wrong field.
- `Modal::getModal()` was typed `string` and returned an array.
- `Length(max: null)` was added to a string column without length, which throws.
- The default style of a choice that is not `true` was `var(color-main-20)` (missing `--`).
- The default maximum size of an upload was `-1` when `memory_limit` is `-1`.
- `novalidate` was set on every entry of a collection.

### Removed

- **BREAKING** `RecaptchaField`, `Validator\Recaptcha`, `Validator\RecaptchaValidator` and the messages `errors.captcha` and `recaptcha.error.*`: use the option `antispam`, or an `AntispamProviderInterface` to keep reCAPTCHA. `symfony/http-client` and `symfony/http-client-contracts` are no longer required.
- **BREAKING** `ChoiceField`: option `direction`, constants `DIRECTION_HORIZONTAL` and `DIRECTION_VERTICAL`, key `direction` of `form.vars.austral.widget`; a `ChoiceField` is always rendered as a list of choices, the switcher is `SwitcherField`.
- **BREAKING** `SelectField`, `EntityField` (`AbstractSelectField`): theme `THEME_CHOICE_ELEMENT` (`choiceElement`), key `direction` of the option `theme`, constants `DIRECTION_VERTICAL` and `DIRECTION_HORIZONTAL`, key `direction` of `form.vars.austral.widget`; use `SwitcherField`.
- `FormMappers` (`austral.form.mappers`), `FormSubscriber`, `MapperElement`, `FormType` (`austral.form.type.master`), `FormTypeInterface`, the service `austral.form.mapper`.
- `Field\Base\Field`, `Field\Base\FieldInterface`, `Field\Base\BaseSelectField`.
- `IntegerField` (`NumberField`), `CheckboxField` (`SwitchField`), `FormTypeField` (`SymfonyField`), `EnumField` (`SelectField`), `ClockPicker` (`TimeField`), `ColorPicker` (renamed `ColorField`), `DatePicker` (renamed `DateField`), `MultiField`, `CountryField`, `AddressAutoCompleteField`.
- `Event\FormEvent`, `Event\FormFieldEvent` and the events `austral.event.form.*`; `init_end` and `field.pre_set_data`.
- The Twig components, the templates and the Storybook (moved to design-bundle).
- The CSS class of the entity class on `EntityField`.

## [3.1.0] - 2022-09-17

- Changed templatePath option in field
- Added autocomplete to off if not used for checkbox, select, radio

## [3.0.0] - 2021-02-10

- Created new repository and new branch in to Github
- Changed the project License to the MIT
- Writing and publish documentation
- Add to Packagist Service for installation with composer

## 2.x and 1.x

These versions were not open source and have no public documentation.

[Unreleased]: https://github.com/austral-project/form-bundle/compare/v3.1.2...4.x
[3.1.0]: https://github.com/austral-project/form-bundle/compare/v3.0.0...v3.1.0
[3.0.0]: https://github.com/austral-project/form-bundle/releases/tag/v3.0.0
