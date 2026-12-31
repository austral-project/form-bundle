# Upgrade from 3.1 to 4.0

## Requirements

- PHP 8.4 minimum
- Symfony 7.4
- Doctrine ORM 3

## Update the dependencies

```diff
- "austral/form-bundle": "^3.1"
+ "austral/form-bundle": "^4.0"
```

All `austral/*` packages must be upgraded to `^4.0` at the same time.

form-bundle no longer requires `austral/entity-bundle` nor `austral/tools-bundle`: require them in your project if
you use them directly. It requires `austral/contracts` (the actions of the form).

## Breaking changes

form-bundle is rewritten. The fluent API of the Admin classes is kept (`addFieldset()->add(XxxField::create())->end()`),
the rest changes. The renamed and removed elements have no alias.

### Creating, building and handling a form

The `FormMapper` is no longer a service and the form type no longer keeps it: the mapper is created by the
factory and given to the form type in its `mapper` option.

Before:

```php
$formMapper = $this->container->get('austral.form.mapper');
$formMapper->setObject($page)->setName('form_austral');
// configuration...
$formType = $this->container->get('austral.form.type.master');
$formType->setClass(Page::class)->setFormMapper($formMapper);
$form = $formFactory->createNamed('form_austral', get_class($formType), $page);
```

After:

```php
use Austral\FormBundle\Form\Type\AustralFormType;

$mapper = $mapperFactory->create('form_austral', Page::class, $page, $admin->configureFormMapper(...));
$form = $formFactory->createNamed($mapper->getName(), AustralFormType::class, $page, ['mapper' => $mapper]);
$result = $formHandler->process($form, $request, fn () => $entityManager->flush());
```

| 3.1 | 4.0 |
|-----|-----|
| service `austral.form.mapper` | `austral.form.mapper_factory` (`FormMapperFactory::create()`) |
| service `austral.form.mappers` (`FormMappers`) | removed |
| service `austral.form.type.master` (`FormType`), `FormTypeInterface` | `AustralFormType`, option `mapper` |
| `FormType::setFormMapper()`, `addFormMappers()`, `setClass()`, `setSecurity()` | option `mapper`; `data_class` comes from the mapper |
| `FormMapper::setFormStatus()`, `getFormStatus()`, `setFormSend()` | `FormHandler::process()` returns a `FormResult` (`getStatus()`: `not_submitted`, `error`, `success`) |
| `FormMapper::setFormTypeAction()`, `setRequestMethod()` | options `action` and `method` of the form |
| `FormMapper::addAction()`, actions | `FormMapper::addAction(Action $action, int $position = 0)`, `hasAction()`, `removeAction()`, `getActions()`, with an `Austral\Contracts\Action\Action`; rendered by the page of the form of admin-bundle |
| `FormMapper::setModule()`, attributes, `errorMessage` | admin-bundle |

The 12 form types of the other bundles that only set a `data_class` (content-block, seo, email, website,
filter) are removed: the entries of a collection are built from a mapper (see *Collections*).

### FormMapper

| 3.1 | 4.0 |
|-----|-----|
| `add($field, $sortable)`, `adds()`, `end()` | unchanged (`add(?Field $field, ?int $order)`) |
| `addFieldset($name, $entitled)` | `addFieldset($name, $label, $position)` |
| `addGroup()` | unchanged |
| `addPopin()` | `addModal()` |
| `getFieldset($name)` | unchanged (it always returned `null`) |
| `getField()`, `removeAllField($name)` | `getField()`, `remove($name)` |
| `allFields()` | `getFields()` |
| `setObject()`, `getObject()`, `setName()` | unchanged |
| `setTranslateDomain()` | `setTranslationDomain()` (default `form`) |
| `setOptions(['validation_groups' => …, 'html5_validate' => …])`, `getOption()` | `setValidationGroups()`, `setHtml5Validate()` |
| `addSubFormMapper()`, `getSubFormMapperByKey()`, `hasSubFormMapperByKey()` | option `entry.mapper` of `CollectionEmbedField`; `getSubMappers()` |
| `getFieldsetByPosition()` (Twig) | `form.vars.austral_layout` |
| `setFieldsMapping()` | removed: the constraint guesser reads the Doctrine mapping |
| `setPathToTemplateDefault()` | removed: the templates are resolved by the theme |
| `setDispatcher()`, `configField()`, `reinit()`, `setObjects()`, `getObjectSluggerClassname()`, `addUniqueField()` | removed |

### Layout

The classes move to the `Layout` namespace:

```diff
- use Austral\FormBundle\Mapper\Fieldset;
- use Austral\FormBundle\Mapper\GroupFields;
- use Austral\FormBundle\Mapper\Modal;
+ use Austral\FormBundle\Layout\Fieldset;
+ use Austral\FormBundle\Layout\Group;
+ use Austral\FormBundle\Layout\Modal;
```

| 3.1 | 4.0 |
|-----|-----|
| `Fieldset::setPositionName()`, `getPositionName()` | `setPosition()`, `getPosition()` (same `POSITION_*` constants) |
| `Fieldset::setViewName()`, `viewName()` | `setShowLabel()`, `isShowLabel()` |
| `Fieldset::setEntitled()`, `getEntitled()` | `setLabel()`, `getLabel()` |
| `Fieldset::addTranslateArguments($key, $value)`, `setTranslateArguments()` | `setLabelParameters(array)` |
| `Fieldset::setClosureTranslateArgument()` | `setLabelParametersResolver()` (see below) |
| `Fieldset::getFieldsetId($afterId)` | `id` of the node in `form.vars.austral_layout`, unique by entry |
| `setIsView()` (fieldset, group, modal) | `setVisible(bool\|Closure)` |
| `setSortable()` | `setOrder()` |
| `GroupFields` | `Group` (same constants, except the styles) |
| `GroupFields::STYLE_BOOLEAN`, `STYLE_WHITE` | `Group::STYLE_CARD` (`card-content`) |
| `Modal::getModal()` | `getModalOptions()` |
| `Modal::setModalKeyId()`, `renameModalKeyId()`, option `modal.id` | removed: the id of the modal comes from the view id |
| modal option `button.entitled` | `button.label` |

The closure of the label parameters no longer changes the fieldset: it receives the fieldset and the data of
the form (of each entry in a collection) and **returns** the parameters.

Before:

```php
$fieldset->setClosureTranslateArgument(function (Fieldset $fieldset, $object) {
    $fieldset->addTranslateArguments('%domain%', $object->getDomain()->getName());
});
```

After:

```php
$fieldset->setLabelParametersResolver(fn (Fieldset $fieldset, ?object $object): array => [
    '%domain%' => $object?->getDomain()->getName(),
]);
```

### Fields

The base class is `Austral\FormBundle\Field\Field` (`Field\Base\Field`, `Field\Base\FieldInterface` and
`Field\Base\BaseSelectField` are removed). A custom field extends `Field`, sets `$symfonyType` and overrides
`configureOptions()` (calling the parent). The fields of form-bundle are final, except `TextField` and
`CollectionEmbedField`.

| 3.1 | 4.0 |
|-----|-----|
| `IntegerField::create($name)` | `NumberField::create($name, ['integer' => true])` |
| `CheckboxField` | `SwitchField::create($name, ['appearance' => SwitchField::APPEARANCE_CHECKBOX])` |
| `FormTypeField::create($name, new XxxType())` | `SymfonyField::create($name, XxxType::class)` (an instance is accepted) |
| `EnumField::create($name, Status::class)` | `SelectField::create($name, [], ['enum' => Status::class])` |
| `ColorPicker` | `ColorField` |
| `DatePicker` | `DateField` |
| `ClockPicker` | `TimeField` (option `picker`, enabled by default) |
| `MultiField` | removed: use a `Group` |
| `CountryField`, `AddressAutoCompleteField` | removed |

A `NumberField` (`IntegerField` of 3.1 included) is rendered with a button − and a button + around its input by the
theme of design-bundle, by default; the buttons a project added itself with `before` / `after` are now rendered twice:
remove them, or give `'counter' => false`. The bounds and the step are options of the field instead of attributes:

```diff
- NumberField::create('quantity', ['integer' => true, 'attr' => ['inputmode' => 'numeric', 'data-number-min' => 1, 'data-number-max' => 10], 'before' => $minus, 'after' => $plus]);
+ NumberField::create('quantity', ['integer' => true, 'min' => 1, 'max' => 10]);
```

The options are on a single level and an unknown option throws:

| 3.1 | 4.0 |
|-----|-----|
| `entitled` | `label` (default `fields.<name>.entitled`, `false` for none) |
| `isView` | `visible` |
| `labelPosition` | `label_position` |
| `autoConstraints` | `auto_constraints` |
| `fieldOptions` | `form_options` |
| `container.class`, `group.class` | `container_class` |
| `group.size` | `size` |
| `template.path`, `template.vars` | `template`, `template_vars` |
| `before.path`, `before.html`, `before.twigComponent.name`, `before.twigComponent.parameters` (same for `after`) | `before.template`, `before.html`, `before.component`, `before.parameters` (a string is the HTML) |
| `formMapper`, `modal.id`, `modal.isIn` | removed (set by the mapper) |

| 3.1 | 4.0 |
|-----|-----|
| `getFieldname()` | `getName()` |
| `getEntitled()`, `setEntitled()` | `getLabel()`, `setLabel()` |
| `getRequired()` | `isRequired()` |
| `getIsView()`, `setIsView()` | `isVisible()`, `setVisible()` |
| `getFieldOptions()`, `setFieldOptions()` | `getSymfonyOptions()`, `setOptions(['form_options' => …])` |
| `setOptions()` (replaced every option) | `setOptions()` merges with the current options |
| `getSymfonyFormType()`, `setSymfonyFormType()` | `getSymfonyType()`, property `$symfonyType` |
| `removeContraintByClass()`, `hasContraint()` | `removeConstraint()`, `hasConstraint()` |
| `removeContraintByKey()` | removed |
| `getAutoConstraints()`, `setAutoConstraints()` | `hasAutoConstraints()`, option `auto_constraints`; **`getAutoConstraints()` now returns the constraints the field adds itself** |
| `getTemplatePath()`, `setTemplatePath()` | `getTemplate()`, `setTemplate()` |
| `setGroupSize()`, `getGroupSize()` | `setSize()`, `getSize()` |
| `setGroupClass()`, `getGroupClass()` | option `container_class` |
| `picto()`, `getHelper()`, `getBefore()`, `getAfter()` | `getOption('picto')`… |
| `getClassname()` (CSS class `field-content-…`) | `form.vars.austral.field_class` |
| `getUsedGeneratedForm()`, `setUsedGeneratedForm(false)` | `isDisplayOnly()` (`TemplateField`) |
| `isDefaultTemplate()`, `setDefaultTemplate()`, `isInModal()`, `setIsInModal()`, `getModalId()`, `setModalId()`, `isWidgetInput()`, `getEditorFields()`, `getAttrClass()`, `getSymfonyFormTypeClass()`, `getSymfonyFormTypeName()`, `setFieldname()` | removed |

Options and methods of the fields:

| Field | 3.1 | 4.0 |
|-------|-----|-----|
| `TextareaField` | `SIZE_AUTO`, `SIZE_MIDDLE`, `SIZE_BIG` | `HEIGHT_AUTO`, `HEIGHT_MIDDLE`, `HEIGHT_BIG` (same values) |
| `SwitchField` | `switch-options.title`, `.summary`, `.pictos` (never rendered) | removed |
| `SwitchField` | `switch-options.button-colors`, `.fond-colors`, `getSwitchOptions()`, `getSwitchStyles()` | `button_colors`, `background_colors` (`null` by default: colors of the theme; set `--form-toggle-indicator-color[-checked]` and `--form-toggle-background-color[-checked]`), `form.vars.austral.widget`, `getStyle()` |
| `SelectField`, `EntityField` | `select-options`, `nullValue` | `select_options` (same Choices.js keys), `null_value` |
| `SelectField` | `select-options.function`, `getChoicesToTagsActivated()`, `tagsActivated()` | `tag_choices`, `hasTags()` |
| `SelectField`, `EntityField` | `getThemeName()` | `form.vars.austral.widget.theme` |
| `SelectField`, `EntityField` | `getThemeDirection()`, `theme.direction`, `DIRECTION_VERTICAL`, `DIRECTION_HORIZONTAL` | removed |
| `SelectField`, `EntityField` | `theme.name` `THEME_CHOICE_ELEMENT` (`choiceElement`, the switcher) | `SwitcherField` (see below) |
| `EntityField` | entity class as 2nd argument, also added to the CSS class of the select | 2nd argument unchanged (option `entity_class`), no CSS class |
| `ChoiceField` | `styles` of a choice, `choices_styles`, `choice_style` (CSS of the 3.1 choice element, green for `true` by default), `getStylesByChoiceKey()`, `getChoiceStyle()` | `colors` of a choice and `choices_colors` (`backgroundHighlight`, `color`, `colorHover`, `colorChecked`; colors of the theme by default), `getColorsByChoices()`, `form.vars.austral.widget` |
| `ChoiceField` | `direction`, `getDirection()`, `DIRECTION_HORIZONTAL`, `DIRECTION_VERTICAL` | removed: a `ChoiceField` is a list of choices; the switcher (3.1 `direction` `vertical`) is `SwitcherField` |
| `WysiwygField` | `wysiwyg-options` | `wysiwyg_options` |
| `ColorField` | `colorpicker-options` (`preview` and `interaction` beside `components`, `data-colorpicker-element`) | `colorpicker_options`: `swatches` (`null`: none), `components` {`preview`, `palette`, `opacity`, `hue`, `interaction` {…}} as in Pickr; the preview is the `[data-colorpicker-preview]` of the row |
| `DateField` | `date-format`, `datepicker-options` (`format`, `weekStart`…) | `date_format` (`dd/MM/yyyy` or `yyyy-MM-dd`), `datepicker_options` (`language`, `locale` from `date_format`, `dateLimitMin`, `dateLimitMax`, `visible`) |
| `TimeField` | `clockpicker-options`, `data-clockpicker`, class `timepicker-ui-input` | `timepicker_options` (`language`, `choicesEnabled`, `visible`), `data-timepicker`; `with_seconds` when `choicesEnabled` has `seconds` |
| `PasswordField` | `pregMatch()`, `getClassFieldSubType()` | `getMatch()`, `form.vars.austral.widget.type_class` |
| `TemplateField` | `getVars()`, `setVars()` | `getTemplateVars()`, `setTemplateVars()` |
| `RecaptchaField` | the whole field | removed: option `antispam` of the form (see [Recaptcha](#recaptcha)) |

The switcher (radios side by side) is a field of its own, `SwitcherField`, with the choices and the colors of
`ChoiceField`, a `theme` (`THEME_SOLID` by default, `THEME_SOFT`, `THEME_UNDERLINE`) and a `switcher_size`
(`SIZE_FULL` by default, `SIZE_COMPACT`; `size` stays the size of the row):

```php
// Before
ChoiceField::create('isEnabled', [
    'choices.status.no' => false,
    'choices.status.yes' => ['value' => true, 'colors' => ['backgroundHighlight' => 'var(--color-green-100)']],
], ['direction' => ChoiceField::DIRECTION_VERTICAL]);
SelectField::create('type', $choices, ['theme' => ['name' => SelectField::THEME_CHOICE_ELEMENT, 'direction' => SelectField::DIRECTION_HORIZONTAL]]);

// After
SwitcherField::create('isEnabled', [
    'choices.status.no' => false,
    'choices.status.yes' => ['value' => true, 'colors' => ['backgroundHighlight' => 'var(--color-green-100)']],
]);
SwitcherField::create('type', $choices, ['theme' => SwitcherField::THEME_SOFT, 'switcher_size' => SwitcherField::SIZE_COMPACT]);
```

A `ChoiceField` with `direction` `horizontal` (the default) only loses the option. A switcher has a single choice
checked: a `SelectField` with `multiple` and the `choiceElement` theme becomes a `ChoiceField` with `multiple`.

`UploadField`:

| 3.1 | 4.0 |
|-----|-----|
| `upload-file-parameters.maxSize`, `.mimeTypes`, `.maxSizeMessage`, `.mimeTypesMessage` | `max_size`, `mime_types`, `max_size_message`, `mime_types_message` |
| `upload-file-parameters.imageSizes` (`minWidth`, `maxWidth`, `minHeight`, `maxHeight`) | `image_sizes` (`min_width`, `max_width`, `min_height`, `max_height`) |
| `upload-file-parameters.file` (`reelFilename`, `path`, `infos.mimeType`, `.sizeHuman`, `.imageSize`, `.aspectRatio`, `.imageDimension`) | `file` (`reel_filename`, `path`, `infos.mime_type`, `.size_human`, `.image_size`, `.aspect_ratio`, `.image_dimension`) |
| `blockSize`, `getSize()`, `DETAIL`, `LIGHT` | `block_size`, `getBlockSize()`, `BLOCK_SIZE_DETAIL`, `BLOCK_SIZE_LIGHT` |
| `cropperFieldKey` | `cropper_field_key` |
| `getUploadFileParameters()`, `setUploadFileParameters()` | the options and their setters (`setMaxSize()`, `setMimeTypes()`, `setImageSizes()`, `setCropper()`, `setFileParameters()`, `setTypeFile()`) |
| `getMaxSize(bool $humanize)` | `getMaxSize()` (as given), `getMaxSizeInBytes()` |
| `extensions()` | `getExtensions()` |

### Collections

The sub-form of a collection is given by its mapper.

Before:

```php
$formMapper->addSubFormMapper('themes', $themeFormMapper);
$formMapper->add(CollectionEmbedField::create('themes', [
    'entitled' => false,
    'container' => ['class' => 'child-color'],
    'entry' => [
        'type' => ThemeFormType::class,
        'attr' => ['formMapperKey' => 'themes'],
    ],
]));
```

After:

```php
$formMapper->add(CollectionEmbedField::create('themes', [
    'container_class' => 'child-color',
    'entry' => ['mapper' => $themeFormMapper],
]));
```

| 3.1 | 4.0 |
|-----|-----|
| `entry.type` + `entry.attr.formMapperKey` + `addSubFormMapper()` | `entry.mapper` (`entry.type` remains for a collection of a plain Symfony type) |
| `addCollectionForm($key, $collection)`, `addCollectionsForms()`, `getCollectionsForms()` | `addVariant($key, $collection)`, `setVariants()`, `getVariants()` |
| `getSelectCollectionChoices()` | `getGroupedChoices()`, `form.vars.austral.widget.choices` |
| `getSortable($object)` (Twig: `field.sortable(entry.vars.data)`) | `getSortable()`, `form.vars.austral_entry.sortable` |
| `allowChild()`, `masterChildren()`, `viewPosition()`, `childrenParameters()`, `betweenInsert()`, `hasSortable()`, `getTitle()`, `getEntitledButton()` | `form.vars.austral.widget` (`allow`, `master_children`, `view_position`, `children_parameters`, `between_insert`, `sortable`, `title`, `button`) |
| `prototype.data` (default `[]`) | default `null` |
| `initCollectionForm()`, `setCollectionParent()`, `getCollectionParent()` | removed |

### Events

The events and their classes are replaced. A listener receives the form, the mapper and the data of each
sub-form: there is no relay to the sub-mappers anymore.

| 3.1 | 4.0 | Object |
|-----|-----|--------|
| `austral.event.form.add_auto_fields_before` (`FormEvent::EVENT_AUSTRAL_FORM_ADD_AUTO_FIELDS_BEFORE`) | `austral.form.configure_before` (`FormEvents::CONFIGURE_BEFORE`) | `FormMapperEvent` |
| `austral.event.form.add_auto_fields_after` | `austral.form.configure_after` (also for each sub-mapper) | `FormMapperEvent` |
| `austral.event.form.field.configuration` (`FormFieldEvent`) | `austral.form.field.build` | `FieldBuildEvent` |
| `austral.event.form.validate` | `austral.form.submit` | `FormProcessEvent` |
| `austral.event.form.update_before` | `austral.form.save_before` | `FormProcessEvent` |
| `austral.event.form.update_after` | `austral.form.save_after` | `FormProcessEvent` |
| `austral.event.form.init_end`, `austral.event.form.field.pre_set_data` | removed | |

`FormEvent::getFormMapper()` and `FormFieldEvent::getFormMapper()` become `getMapper()`. `FormEvent::setStatus()`
is removed: throw an exception, or add an error to the form in a `submit` listener.

### Rendering

form-bundle no longer contains the templates of the admin, the Twig components nor the Storybook (moved to
design-bundle). The theme reads the view contract (see the README) instead of the mapper:

| 3.1 (Twig) | 4.0 |
|------------|-----|
| `formMapper.fieldsetByPosition(…)`, `fieldset.fields`, `field.…` | `form.vars.austral_layout`, `form_row(form[name])`, `form.vars.austral` |
| `formMapper.subFormMapperByKey(…)` | the entries of the collection render their own `austral_layout` |
| block prefix: name of the mapper | `austral_form` |

The minimal theme of the first 4.0 commits is renamed in kebab-case, as the form theme of design-bundle, without
alias:

| Before | 4.0 |
|--------|-----|
| `@AustralForm/form/austral_layout.html.twig` | `@AustralForm/form/austral-layout.html.twig` |

```bash
grep -rlF '@AustralForm/form/austral_layout.html.twig' config/ templates/ src/ \
  | xargs sed -i 's#@AustralForm/form/austral_layout\.html\.twig#@AustralForm/form/austral-layout.html.twig#g'
```

A project that overrides it in `templates/bundles/AustralFormBundle/` renames its file:

```bash
cd templates/bundles/AustralFormBundle
git mv form/austral_layout.html.twig form/austral-layout.html.twig
```

### Structure of the bundle

The resources follow the structure recommended by Symfony, at the root of the package: `config/`, `templates/` and
`translations/` instead of `src/Resources/config`, `src/Resources/views` and `src/Resources/translations`. The Twig
namespace `@AustralForm` does not change.

### Automatic constraints and visibility

- A string column without length no longer gets a `Length` constraint (it threw).
- A field with `mapped: false` ignores the Doctrine mapping (only the "required" rule applies).
- A column that is not nullable makes the field required; to avoid it, set `auto_constraints: false` on the
  field (`required: 'no'` no longer exists).
- `UploadField` adds `File` (maximum size, MIME types and their extensions, messages) and `Image` (image sizes) itself, even when its property is not mapped by Doctrine. They are computed after `field.build`, so a listener only configures the field (`setMimeTypes()`, `setMaxSize()`…); `getMaxSizeMessage()` and `getMimeTypesMessage()` return `file.error.maxSize` / `file.error.mimeTypes` until a message is given (`hasMaxSizeMessage()`, `hasMimeTypesMessage()`).
- As in 3.x, a field that is not visible is not part of the form; this now also applies to the fields of a
  fieldset, group or modal that is not visible. A hidden field filled by JavaScript must stay visible: use
  `SymfonyField::create($name, HiddenType::class)` or hide it with CSS.

### Recaptcha

`RecaptchaField`, `Validator\Recaptcha` and `Validator\RecaptchaValidator` are removed, without alias. The protection
against the robots is now an option of the form, without external service (see *Antispam protection* in the README).

Before:

```php
$formMapper->add(RecaptchaField::create([
    'secretKey' => $secretKey,
    'publicKey' => $publicKey,
    'action' => 'contact',
]));
```

After:

```php
$mapper->setAntispam(true);
```

A Symfony form that is not an Austral form has the same protection with its option `antispam`:

```php
$form = $formFactory->create(ContactType::class, $contact, ['antispam' => true]);
```

With `true` (level `medium`), import the route and the script:

```yaml
# config/routes/austral_form.yaml
austral_form:
    resource: '@AustralFormBundle/config/routes.yaml'
```

```js
// package.json: "@austral/form": "file:vendor/austral/form-bundle"
import "@austral/form/antispam";
```

Then remove from the project:

- the script of Google, its keys, and its domains in the Content Security Policy;
- the constraint `Recaptcha` and the field `_g-recaptcha-response` of the templates;
- the translations of `errors.captcha` and `recaptcha.error.*` (domain `validators`), which no longer exist. The new
  messages are `errors.antispam` and `errors.antispam_rate_limit` (too many submissions), in the same domain.

To keep reCAPTCHA, or to use Turnstile, implement `AntispamProviderInterface` and give its service in
`austral_form.antispam.provider`. form-bundle does not require `symfony/http-client`: require it in your project if you
use it.
