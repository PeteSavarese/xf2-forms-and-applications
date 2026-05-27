# Forms and Applications (XenForo 2 Add-on)

Structured, form-driven thread creation for XenForo forums.

Instead of dropping users into the generic "Post thread" editor, Forms and Applications lets you attach a custom form to a forum. Users answer a consistent set of fields, with optional auto-fill and required-field validation, and their answers are posted as a formatted thread in the destination forum.

A typical use case is a ban appeal forum where every appeal needs the same information (in-game name, SteamID, server, reason) presented the same way every time.

* Add-on title: Forms and Applications
* Version: 1.2.0

## At a glance

### 1. The forum's "Post thread" button becomes your form's call-to-action

When a form is active for a forum, the standard "Post thread" button is replaced with your custom button text such as "Submit an Appeal".

![Forum with the form's call-to-action button replacing "Post thread"](images/Thread%20Create%20Replace%20Btn.png)

### 2. Users fill out the form

A dedicated public fill page renders your fields. Required fields are marked, descriptions/hint text explain the field to users, and supported fields can be pre-filled automatically.

![The public form fill page for a TTT Ban Appeal](images/Form%20Fill.png)

### 3. Answers are posted as a formatted thread

On submit, responses are validated, formatted into BBCode, and posted as a new thread in the destination forum.

![The resulting formatted thread created from the submission](images/Post.png)

### 4. Admins build forms in the Admin CP

Each form has a name, destination forum, thread-title template, button text, optional HTML above the form, and an ordered list of fields.

![The Admin CP form editor](images/Form%20Editor.png)

### 5. Fields reorder with drag-to-sort

![The drag-to-sort field ordering dialog](images/Sort%20Form%20Fields.png)

## Features

* Forum-attached forms: tie any form to a destination forum or node.
* Replaces the "Post thread" flow: the forum CTA and `/forums/{forum}/post-thread` route redirect to the form fill page.
* Consistently formatted output: responses are rendered into BBCode and posted as a new thread.
* Dynamic thread titles using placeholders like `{$username}` and `{$response_<fieldKey>}`.
* Optional per-field auto-fill via a PHP callable or a XenForo template function.
* Required-field validation before a thread is created.
* Drag-to-sort field ordering in the Admin CP.

## How it works

1. An admin creates a form and selects a destination forum.
2. The forum's "Post thread" action is redirected to the form fill page.
3. The user fills out the form, including any auto-filled values.
4. On submit, required fields are validated and a formatted thread is created in the destination forum.

## Installation

1. Copy the `addons/` folder inside `src/` into your XenForo root install at.
2. In the Admin CP, go to Add-ons then Install/upgrade, or install from a release ZIP under `_releases/`.
3. Create a form via Forms then Manage Forms, set a destination forum, and enable it.

## Admin configuration

Each form includes:

| Setting | Description |
| --- | --- |
| Name | Display title shown on the fill page. |
| Destination forum | Forum or node where the created thread is posted. |
| Thread title | Title template for the created thread (supports placeholders, see below). |
| HTML above form | Optional HTML rendered above the form fields. |
| Submit button text | Replaces the forum's "Post thread" CTA when the form is active. |
| Active | Enables the redirect and routing behavior for the destination forum. When not active, the default XenForo "Post thread" flow will be used. |

### Field types

Supported by the submit formatter:

* `textfield`: single-line text input
* `WYSIWYG`: rich text editor, rendered from HTML to BBCode on submit
* `combobox`: dropdown with value and label options

### Thread title placeholders

Use these in a form's thread title template:

* `{$username}`: the submitting user's username
* `{$response_<fieldKey>}`: the response value for the given field key. For `combobox` fields, the option label is used.

## Public routes

* Fill page: `/forms/{id}-{title}/fill`
* Hitting `/forms/{id}/` redirects to the canonical fill URL.

## Developer notes

### Auto-fill (per field)

Auto-fill is optional and configured per field. Two mechanisms are supported.

PHP callable (`auto_fill_php_callback`). If set and `is_callable(...)` returns true:

```php
call_user_func($callback, $field, $form, $user)
```

Scalars are cast to strings. Non-scalars are treated as empty.

Template expression (`auto_fill_template_func`). Evaluated using XenForo's template function compiler, the same path used for navigation display conditions. Available variables:

* `$user`: the visitor user entity
* `$xf`: XenForo global template data

Examples:

```text
$user.username
$user.Profile.connected_accounts.steam
$user.user_id ? $user.username : ''
```

Errors during evaluation are caught and treated as no value and hence a blank/empty input.

### XenForo addon structure

* Public controller: `PeterSav\Forms:Index` (`actionFill`, `actionSubmit`)
* Admin controller: `PeterSav\Forms:Form`
* Forum interception: class extension of `XF\Pub\Controller\ForumController`
* CTA replacement: `PeterSav\Forms\Helpers::getNodeCreateButton()`
* Primary template: `public:petersav_forms_fill`

### Data model

* `petersav_forms`: form definitions
* `petersav_form_fields`: fields belonging to a form
* `petersav_form_field_options`: value and label options for `combobox` fields

### Security note

Template expressions and PHP callbacks are admin-configured and should be treated as trusted input. Only trusted administrators should have access to form configuration.

## License

Released under the [MIT License](LICENSE).
