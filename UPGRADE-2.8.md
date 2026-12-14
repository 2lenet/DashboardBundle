# Upgrade from 2.7 to 2.8

Dashboard 2.8 closes the security holes of the standard dashboard (the one with movable widgets): a user could read,
change or delete the widgets of the other users, the role of a widget was only checked when displaying it, and every
action that changes something was a GET request without CSRF protection. Points 1 to 3 can break an application,
the others only concern the ones that override or call the bundle.

The commands below are run from the root of your project.

## Checklist

### 1. Stop calling the dashboard routes with GET

These routes now accept `POST` only, with a CSRF token. A `GET` gets a 405 and a missing or wrong token gets a 403.

| Route | What changed |
|---|---|
| `add_widget`, `remove_widget`, `update_widget`, `widget_save_config`, `widget_reset_config`, `delete_my_widgets` | `POST` + token |
| `update_title` | `POST` + token, and the title is sent in the `title` field of the body: the route is now `/dashboard/update_title/{id}` |
| `/dashboard/admin/default`, `/dashboard/admin/reset-all` | `POST` + token (the menu asks for a confirmation first) |

The token has the id `lle_dashboard`. It is read from the `X-CSRF-Token` header, or from the `_dashboard_token` field of a
form. The dashboard page renders it in `data-csrf-token` on `.grid-stack`, and the bundled javascript sends it.
If you use the bundled templates and javascript, there is nothing to do. Otherwise, look for your own links and requests:

```bash
grep -rn "delete_my_widgets\|remove_widget\|add_widget\|update_widget\|update_title\|widget_reset_config\|widget_save_config\|dashboard/admin" templates/ assets/ src/
```

A link becomes a form:

```twig
<form method="post" action="{{ path('delete_my_widgets') }}">
    <input type="hidden" name="_dashboard_token" value="{{ csrf_token('lle_dashboard') }}">
    <button type="submit">{{ 'reset_widgets'|trans(domain='LleDashboardBundle') }}</button>
</form>
```

Do not render the token inside the html of a widget: this html can be cached for 5 minutes. The bundled post-it and
config form get it from the page (`data-lle-dashboard-form`), see `assets/js/app.js`.

### 2. Grant the roles of the widgets

`add_widget`, `render_widget`, `print_widget` and `widget_save_config` now answer **403** when `supports()` of the widget
is false (by default, when the user does not have `ROLE_DASHBOARD_<WIDGET_NAME>`) and **404** for an unknown type.
Before, only the menu and the home page applied the role: anyone could call the routes.

A user who has a widget in the database but not its role no longer gets its content from `render_widget`, the
widget was already hidden on the home page. Check that the groups that must see a widget have its role, as for the
static dashboard in 2.7:

```bash
grep -rn "extends AbstractWidget" src/
```

The role of `PostIt` is `ROLE_DASHBOARD_POST_IT`, the one of `ChartWidget` is `ROLE_DASHBOARD_CHART_WIDGET`.

### 3. Check what is allowed to reach `/dashboard`

- Every route of the bundle (standard and static dashboard, including `/`) now requires an authenticated user
  (`IS_AUTHENTICATED`) by itself. Keep them behind your firewall too:

  ```yaml
  # config/packages/security.yaml
  access_control:
      - { path: ^/dashboard, roles: ROLE_USER }
  ```

- A widget is only reachable by the user it belongs to. The widgets of another user and the default widgets
  (no user) answer 404 on every route with an id. Only the two admin routes act on the default dashboard.
  If a script of yours read or changed the widgets of other users through these routes, use the repository.

### 4. Validate the config of your widgets

`widget_save_config` used to store anything the browser posted. It now:

- refuses a form name that does not end with the id of the widget (404);
- submits the config to `AbstractWidget::getConfigForm()` when the widget returns a form, and only saves it when the form is
  valid (otherwise a 422 with the errors, or a flash message and a redirection for a plain form);
- for a widget with no form, only checks the shape of the config: scalars, 3 levels of arrays at most, 64 KB at most (400).

Nothing breaks, but a widget without `getConfigForm()` keeps an unvalidated config: cast and bound what you read in
`getConfig()`. To validate it, return the form displayed by the widget, created **without CSRF protection** (the request
already has the token of the dashboard, and the token rendered in a cached widget would be stale):

```php
public function getConfigForm(): FormInterface
{
    // createForm() disables the CSRF protection of the form by default (the dashboard token is enough)
    return $this->createForm(InterventionWidgetType::class);
}

public function render(): string
{
    return $this->twig('widget/cake_widget.html.twig', [
        'config_form' => $this->getConfigForm()->createView(),
    ]);
}
```

```bash
grep -rn "config_form\|createForm(" src/Widgets/
```

See [Validating the config](README.md#validating-the-config).

### 5. If you override `DashboardController`

- `saveConfig()` takes a `WidgetProvider` as its first argument: `saveConfig(WidgetProvider $provider, Request $request, int $id, string $form)`.
  The `$form` argument is a `string`. Every mutating action takes the `Request` first.
- `updateWidgetTitle()` no longer has a `$title` argument, it reads the `title` field of the request.
- `getOwnedWidget()`, `getGrantedWidgetType()` and `denyUnlessValidCsrfToken()` are the new entry points: load a widget
  with the first, never with `find($id)`.
- The constructor has a sixth argument, the admin role, injected from `lle_dashboard.admin_role`.
- `dashboard.html.twig` expects an `is_admin` variable (it falls back to `is_granted('ROLE_SUPER_ADMIN')` when you render
  it from your own controller).

```bash
grep -rn "DashboardController" src/ config/
```

### 6. Optional: change the admin role

The role that can set its dashboard as the default one and reset all the dashboards is configurable (default
`ROLE_SUPER_ADMIN`):

```yaml
# config/packages/lle_dashboard.yaml
lle_dashboard:
    admin_role: ROLE_ADMIN
```

### 7. Static dashboard: do not turn the CSRF protection of your form off

The config form of a static widget now always has its CSRF protection, whatever `getConfigFormOptions()` returns:

```bash
grep -rn "csrf_protection" src/Widgets/ src/Form/
```

The values of the form are merged over the config of the widget: only expose display preferences, never a key that limits
what a user is allowed to see (a perimeter, a customer, an identifier).

### 8. Forms created with `createForm()` and submitted elsewhere

`AbstractWidget::createForm()` now disables the CSRF protection of the form by default, since the html of a widget can be
cached. If a form created with `createForm()` is submitted anywhere but `widget_save_config` (for example to your own
controller, with `handleRequest()`), pass `'csrf_protection' => true` again, and do not cache that widget.

### 9. Rebuild the assets and update your own widgets' cache keys

- Run `php bin/console assets:install`. The bundles are rebuilt with html2pdf.js 0.14 (jsPDF 4, DOMPurify 3): the PDF export
  of a widget (`lle-dashboard-widget-export`) is worth a look, `app.js` is larger (1.2 MB) and the chunks `820.js` and `856.js` are gone.
- The default `getCacheKey()` now contains the user and the language: the first display after the update is not cached.
  If you override `getCacheKey()`, add them if the content of your widget depends on them.
- The Indie Flower font of the post-it is no longer loaded from Google Fonts (it sent the IP of every user to Google).
  The textarea falls back to a handwriting font of the system. Load the font from your own application to get it back.
- `src/Resources/public/js/json-editor.min.js` is removed, it was not used by the bundle.

```bash
grep -rn "json-editor" templates/ assets/
```

## Behavior changes without action

- A widget action on an id that does not exist, or that belongs to someone else, answers 404. It used to answer `true` or `OK`.
- A widget can only be placed inside the grid (12 columns, up to 10 000 rows) and a title is limited to 255 characters
  (400 otherwise). An empty title gives back the default one.
- The position of a widget is saved when the drag or the resize ends, not on every move. The post-it saves 500 ms after
  the last key.
- Setting your dashboard as the default one is done in a transaction.
- The widgets and the static configurations are not removed when a user is deleted. Remove them yourself:

  ```php
  $widgetRepository->deleteMyWidgets($user->getId());
  $staticWidgetConfigRepository->removeByUserIdentifier($user->getUserIdentifier());
  ```

- The CI pins its actions, audits the PHP and front dependencies, and fails when the committed bundles are not the ones built
  from the sources.
