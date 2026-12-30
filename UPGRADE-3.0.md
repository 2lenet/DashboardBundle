# Upgrade from 2.x to 3.0 (DashboardBundle)

> Filled lot by lot on the `feature/redesign` branch. The sections in italics are not done yet.

DashboardBundle 3.0 is a **breaking** release, released together with CruditBundle 2.0. It depends on
`2lenet/crudit-ui-bundle` (design system) and **no longer on Crudit**.

## Checklist

1. Install CruditUiBundle and Stimulus (see CruditBundle `UPGRADE-2.0.md` §1).
2. Replace `getStaticCssClass()` by the widget size.
3. Update the widget templates extending `base_widget.html.twig`.
4. Drop the customizable dashboard: write a widget provider, drop its table (§1).
5. Review Bootstrap classes in your widget templates.

## 1. Removed: customizable dashboard

The dashboard with movable widgets is removed, with the post-it. The dashboard declared by your application (the "static"
one: widgets, order and tabs) is the only one.

> :warning: **There is no migration of the users' dashboards.** The widgets they added, their position, their titles,
> their settings and the text of their post-its are lost. Tell them before you upgrade.

The commands below are run from the root of your project.

### 1.1 Declare the widgets of the dashboard

`/` (route `homepage`) now displays the declared dashboard. Without a provider, it fails with "The static dashboard
requires a widget provider". If you do not have one, implement `StaticWidgetProviderInterface`, or
`StaticTabProviderInterface` to have tabs, and declare it (see "Setup" in the README):

```yaml
# config/packages/lle_dashboard.yaml
lle_dashboard:
    static_widget_provider: App\Service\Dashboard\StaticWidgetProvider
```

Remove `admin_role` from this file: the option no longer exists and the container does not compile with it.

If your application declares its own route on `/`, replace its controller: `DashboardController` no longer exists. Keep
the name of the route, your menu and your templates may use it.

```diff
 home:
     path: /
-    controller: Lle\DashboardBundle\Controller\DashboardController::dashboard
+    controller: Lle\DashboardBundle\Controller\StaticDashboardController::staticDashboard
```

To start from the dashboard your new users had (table `widgets` if you come from 2.6 or older), read it **before you
drop the table**:

```sql
SELECT type, width, config FROM lle_dashboard_widget WHERE user_id IS NULL ORDER BY y, x;
```

- **Width.** It was stored for each user, it is now the one of the widget: 4 columns out of 12 unless you set
  `protected ?int $width = 12;` in its class.
- **Id.** `widget.id` was the id of the row in the database, it is now 0 for every widget. If your templates use it
  (`<canvas id="{{ widget.id }}">`, `function draw{{ widget.id }}()`), give each widget its own id in your provider.
  Otherwise only the first chart is drawn, with "Canvas is already in use" in the console:

```php
$id = 0;
foreach ($this->widgets as $widget) {
    $widget->setId(++$id);
}
```

```bash
grep -rn "widget\.id" templates/
```

### 1.2 Drop the table

`Lle\DashboardBundle\Entity\Widget` and `WidgetRepository` are removed. `doctrine:migrations:diff` generates the `DROP` of
the table: `lle_dashboard_widget`, or `widgets` if you come from 2.6 or older. This time, keep it.

Keep `lle_dashboard_static_widget_config`: it stores the configurations of the users.

### 1.3 Move the config forms

A widget no longer displays its own config form: `config_form` in its template has no effect, and
`AbstractWidget::getConfigForm()` is removed. Return the class of the form with `getConfigFormType()`, and its options with
`getConfigFormOptions()`; the dashboard displays, validates and saves it for each user.

```diff
 public function render(): string
 {
-    $form = $this->createForm(InterventionWidgetType::class);
-
     return $this->twig('widget/intervention.html.twig', [
         'data' => $this->getData($this->getConfig('etat')),
-        'config_form' => $form->createView(),
     ]);
 }
+
+public function getConfigFormType(): string
+{
+    return InterventionWidgetType::class;
+}
```

The form must not have a `data_class`, and the saved values are given to it: remove the `data` options that did it, on
the form and on its fields. A form built in `render()` with `createForm(FormType::class)->add(...)` needs its own class.

- `getConfig('field')` now returns the value of the form, no longer what was posted: an entity, a list of entities, a
  date, a number. Remove the code that turned the ids and the strings into objects.
- As long as the user has saved nothing, the fields are empty, even if `render()` uses a default value such as the
  current year. Show it with a `placeholder`, and set it as `empty_data`.
- The widgets are loaded after the page. If your fields need javascript (Tom Select, `AutocompleteType` of Crudit), run it
  on the `lle-dashboard:widget-rendered` event, instead of the events of GridStack:

```js
document.addEventListener("lle-dashboard:widget-rendered", () => {
    initTomSelect();
    initChoiceTomSelect();
});
```

```bash
grep -rn "config_form\|getConfigForm()\|createForm(" src/ templates/
```

### 1.4 Removed methods, classes and routes

| Removed | Instead |
|---|---|
| `getX()`, `getY()`, `getHeight()`, `supportsAjax()`, `setParams()` of `WidgetTypeInterface` and `AbstractWidget` | Nothing: the order is the one of your provider, the height follows the content |
| `$this->x`, `$this->y`, `$this->height` | Remove the lines (deprecated dynamic properties otherwise) |
| `PostIt`, `WidgetCompacterService`, `DashboardController` | Your provider, `StaticDashboardService` |
| `getMyWidgets()` and `setDefaultWidgetsForUser()` of `WidgetProvider` | Your provider. `getWidgetTypes()` and `getWidgetType()` are kept, the constructor only takes the widgets |
| Routes `add_widget`, `remove_widget`, `update_widget`, `update_title`, `render_widget`, `print_widget`, `widget_save_config`, `widget_reset_config`, `delete_my_widgets`, `/dashboard/admin/*` | `render_static_widget`, `print_static_widget`, `static_widget_save_config`, `static_widget_reset_config` |
| Templates `dashboard/dashboard`, `widget/empty_widget`, `widget/post_it_widget`, `widget/includes/*` | — |
| `app.js` and `app.css` in `bundles/lledashboard/dashboard/`, GridStack, the PDF export (html2pdf) | `staticapp.js`, `staticapp.css`, the print button |
| `getTemplateForPrint()`, `getDataForPrint()`, template `widget/print_widget` | Override the print page, see below. `getCssTagsForPrint()` and `getJsTagsForPrint()` are kept |
| `printable: false` given to the template of a widget | `isStaticPrintable()` returning `false` in the widget: the print button is displayed otherwise |
| `exportable` (orientation, format) given to the template of a widget | Nothing, remove it: they are chosen in the print dialog of the browser |
| CSS class `card-simplified` in the `widget_class` block | Nothing, remove it: the header is always visible |

```bash
grep -rnE "getHeight|getX\(|getY\(|supportsAjax|setParams|this->(x|y|height) =" src/
grep -rnE "Entity.Widget;|WidgetRepository|setDefaultWidgetsForUser|WidgetCompacter|DashboardController|PostIt" src/ config/
grep -rnE "add_widget|remove_widget|update_widget|update_title|render_widget|print_widget|\bwidget_(save|reset)_config|delete_my_widgets" src/ templates/ assets/
grep -rniE "lledashboard/dashboard/app\.|includes/_(buttons|config)|grid-?stack|lle-dashboard-input" templates/ assets/
grep -rnE "get(Template|Data)ForPrint|print_widget|\bprintable\b|\bexportable\b|card-simplified" src/ templates/
```

`base_widget.html.twig` keeps its path and its blocks. `widget_buttons` and `widget_config` are empty by default, the title
is a text and no longer an input, and the `grid-stack-item` elements around the card are gone.

If your widgets were printed with a header and a footer, override the print page. It is the same for every widget; test
`widget.type` to change only some of them:

```twig
{# templates/bundles/LleDashboardBundle/dashboard/print_static_widget.html.twig #}
{% extends '@!LleDashboard/dashboard/print_static_widget.html.twig' %}

{% block body %}
    <header>{{ app.user.userIdentifier }}</header>
    {{ parent() }}
    <footer>{{ 'now'|date('d/m/Y H:i') }}</footer>
{% endblock %}
```

A controller of your application that received a `Widget` (an export for example) now receives the key of the widget in
your provider. `StaticWidgetConfigService` applies the configuration of the user:

```php
#[Route('/dashboard/widget/{staticIndex}/export.csv', name: 'app_widget_export')]
public function export(
    string $staticIndex,
    StaticDashboardService $staticDashboard,
    StaticWidgetConfigService $widgetConfig,
): Response {
    $widget = $staticDashboard->getWidget($staticIndex);
    if (!$widget instanceof InterventionWidget) {
        throw $this->createNotFoundException();
    }
    if (!$staticDashboard->isGranted($widget)) {
        throw $this->createAccessDeniedException();
    }

    $widget = $widgetConfig->configure($staticIndex, $widget)->getWidget();
    // ...
}
```

### 1.5 No cache for now

The customizable dashboard cached its widgets for 5 minutes, the declared one does not: `getCacheKey()` and
`getCacheTimeout()` are kept but have no effect yet. Check your slowest widgets.

## 2. Widget size

*Lot 4.2.* `getStaticCssClass()` returned Bootstrap grid classes (`col-md-6`…). It is replaced by a
size. *Table `col-*` → size to be filled.*

## 3. Widget template

*Lot 4.2.* Projects extend `@LleDashboard/widget/base_widget.html.twig` (85 places in the inventory):
path, blocks and Twig variables are **kept**, the frame changes (title, filters, "see all", refresh).
*Blocks to be listed.*

Override of `dashboard/dashboard.html.twig` (one project): the page is now a tabbed page, rewrite
the override.

## 4. Typed widgets

*Lot 4.4.* New PHP classes fed with data (key figure, counters, list, summary, gauge, action,
checklist, quick links, free widget). Their filters reuse the identifiers of the matching list so
that "see all" keeps the criteria. *To be filled.*

## 5. Dependencies

`symfony/dom-crawler` is no longer required by the bundle: add it to your project if you use it.

*Lot 4.6.* No more dependency on `LleCruditBundle` (the workflow widget maker).

*Lot 4.5.* `symfony/ux-chartjs` is kept, Chart.js is loaded on demand.

## 6. Bootstrap

*Lot 4.x.* The bundle no longer relies on Bootstrap (`card`, `btn`, `row`, `dropdown`, `nav-tabs`
in the 2.x templates). Your widget templates keep working only with Bootstrap loaded by your layout,
or rewritten with the design system classes (`crudit-ui-…`).
