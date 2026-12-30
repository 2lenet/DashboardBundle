This bundle provides a dashboard: the widgets, their order and their tabs are declared by the application, each user can
configure what a widget displays.

Upgrading from 2.x: see [UPGRADE-3.0.md](UPGRADE-3.0.md).

### Table of contents
* [Installation](#installation)
  * [Creating widgets](#creating-widgets)
* [Recipes](#recipes)
  * [Troubleshooting](#troubleshooting)
  * [Templating](#templating)
  * [Widget cache](#widget-cache)
  * [Widget roles](#widget-roles)
* [Dashboard](#dashboard)
  * [Setup](#setup)
  * [Widget visibility](#widget-visibility)
  * [Tabs](#tabs)
  * [Per-user widget configuration](#per-user-widget-configuration)
  * [Printing a widget](#printing-a-widget)
* [When a user is deleted](#when-a-user-is-deleted)

# Installation

`composer require 2lenet/dashboard2-bundle`

Add this to routes.yaml
```yaml
dashboard_widgets:
    resource: "@LleDashboardBundle/Resources/config/routes.yaml"
```

The dashboard routes require an authenticated user (`IS_AUTHENTICATED`) on their own, but keep them behind your
firewall too, so that anonymous visitors are sent to your login page:

```yaml
# config/packages/security.yaml
access_control:
    - { path: ^/dashboard, roles: ROLE_USER }
```

The dashboard is displayed on `/` (route `homepage`) and on `/dashboard/static` (route `static_dashboard`). It needs a
provider that declares your widgets, see [Setup](#setup).

You will also need to update your database to have the table of the [configurations of the
users](#per-user-widget-configuration).
```
php bin/console make:migration
php bin/console doctrine:migrations:migrate
```
> :warning: Do not forget to check your migration file !

## Assets

The bundle is a [Symfony UX](https://symfony.com/bundles/StimulusBundle/current/index.html) package
(`@2lenet/dashboard2-bundle`): Stimulus controllers and a compiled stylesheet, for AssetMapper and for Webpack Encore. The
templates of the bundle load nothing: your layout does.

- **AssetMapper**: the bundle registers its folder. Link the stylesheets in your layout, before yours:

  ```twig
  <link rel="stylesheet" href="{{ asset('@2lenet/crudit-ui-bundle/ui.css') }}">
  <link rel="stylesheet" href="{{ asset('@2lenet/dashboard2-bundle/dashboard.css') }}">
  ```

- **Webpack Encore**: add the packages to your `package.json`, run `npm install`, import the stylesheets in your entry
  point, and build again:

  ```json
  "@2lenet/crudit-ui-bundle": "file:vendor/2lenet/crudit-ui-bundle/assets",
  "@2lenet/dashboard2-bundle": "file:vendor/2lenet/dashboard2-bundle/assets"
  ```

  ```js
  import '@2lenet/crudit-ui-bundle/dist/ui.css';
  import '@2lenet/dashboard2-bundle/dist/dashboard.css';
  ```

In both cases, the controllers must be in `assets/controllers.json` (Flex adds them), then run
`php bin/console cache:clear`:

```json
"@2lenet/dashboard2-bundle": {
    "dashboard": {"enabled": true, "fetch": "eager"},
    "widget": {"enabled": true, "fetch": "eager"},
    "print": {"enabled": true, "fetch": "lazy"}
}
```

Keep `@symfony/ux-chartjs` there if you use the chart widget. If your project has no Stimulus yet, see the
[installation of CruditUiBundle](https://github.com/2lenet/CruditUiBundle/blob/main/docs/installation.md#project-created-before-stimulus-encore).

The pages of the bundle extend your `base.html.twig`, which must have the blocks `page_title`, `head_stylesheets`,
`head_javascript`, `body` and `main`, and load your stylesheets and your JavaScript outside of `body`: the print page
rewrites it.

## Creating widgets

### With the maker:

`php bin/console make:widget`

Just provide a short name for your widget and the maker will generate the class and the template for you.

If you want a widget for your workflow, you should use this maker : `php bin/console make:workflow-widget`

### If you prefer to do it yourself :

Create a class that extends `AbstractWidget` and fill in the methods.

```php
use Lle\DashboardBundle\Widgets\AbstractWidget;
```

| Method   | Description |
| ---      | ---      |
| render   | **Mandatory.** Return a string that will be the widget content. |
| getName  | Get the widget title that will appear in the header. It will be translated by default. |
| supports | If this method returns false, the users won't be able to see it. |
| getConfigFormType | The form each user can configure the widget with, see [Per-user widget configuration](#per-user-widget-configuration). |

# Recipes

## Troubleshooting

Why don't I see my widget ?!
* Check the [roles](#widget-roles).
* Check your network tab; maybe the widget is returning a 500.
* Try to clear the cache.

How do I get the logged user ?!
* Use $this->security->getUser().

Why is the dashboard ugly/not working ?!
* Check that the stylesheets are linked and the controllers enabled, see [Assets](#assets).

Why do I get a 404 ?
* RTFM. Add the routes as specified above.

*Feel free to add more*

## Templating

A base template exists :
```twig
{% extends '@LleDashboard/widget/base_widget.html.twig' %}
```

To easily render a template, you can use the twig() method. It will automatically add a "widget" variable that contains your type.

Example :
```php
public function render()
{
    return $this->twig("widget/pasta_widget.html.twig", [
        "data" => $data,
    ]);
}
```

Note that base template uses Bootstrap 5 cards. Various blocks exists to override the base template: `widget_class`,
`card_header`, `widget_title`, `widget_buttons`, `card_body`, `widget_body`, `widget_config` and `card_footer`.

## Widget cache

> :warning: The dashboard does not cache its widgets yet: `getCacheKey()` and `getCacheTimeout()` have no effect for now.
> If a widget is expensive to compute, cache its data yourself.

## Widget roles
Widgets have roles on them, generated from the name.  
Example : ChartWidget => ROLE_DASHBOARD_CHART_WIDGET

If you want to change this behaviour, simply override supports(), or add a voter.

## Add/configure a chartJS widget
Once configured (with the config button of the widget), this widget allows the user to obtain a chart based on the application provided charts configuration.
To do this, you need to create the different possible configurations and generate the data accordingly.

First, implements the ChartProviderInterface on your class (Repository, Service, ...).
Then add the `getChart` and `getChartList` methods.

The `getChartList` method is used to list the provided charts configurations usable by the widget
The `getChart` method return a ChartModel ( from symfonyUx Chart bundle ).

#### `getDataConf`:
This method return an array with the differents configurations.
```php
public function getChartList(): array
{
    return [
        'COUNTSOMETHING-DAY-30',
        'COUNTSOMETHING-DAY-60',
        'COUNTSOMETHING-MONTH-12',
        'COUNTSOMETHING-MONTH-24',
        'SUMSOMETHING-DAY-30',
        'SUMSOMETHING-DAY-60',
        'SUMSOMETHING-MONTH-12',
        'SUMSOMETHING-YEAR-1'
    ];
}
```

#### `getChart`:
For this method, you will receive selected chart key.

Next, you need to create/return a chart model (  \Symfony\UX\Chartjs\Model\Chart )


A full example with a table KPI and KPI Value to graph arbitrary datas:
```php
    public function getChartList(): array
    {
        $qb = $this->createQueryBuilder('kv');
        $qb->join("kv.kpi", "k");
        $qb->distinct();
        $qb->select('k.code');
        $codes = [];

        foreach ($qb->getQuery()->execute() as $code) {
            $codes[] = $code["code"];
        }

        return $codes;
    }
    public function getChart(string $confKey): Chart
    {
        $labels = [];
        $values = [];
        foreach ($this->getData($confKey) as $row) {
            $labels[] = $row['date'];
            $values[] = $row['value'];
        }

        $chart = $this->chartBuilder->createChart(Chart::TYPE_BAR);
        $chart->setData([
            'labels' => $labels,
            'datasets' => [
                [
                    'label' => $confKey,
                    'backgroundColor' => 'rgb(255, 99, 132, .4)',
                    'borderColor' => 'rgb(255, 99, 132)',
                    'data' => $values,
                    'tension' => 0.4,
                ],
            ],
        ]);
        $chart->setOptions([
            'maintainAspectRatio' => false,
        ]);

        return $chart;
    }

    public function getData(string $confKey): array
    {
        $qb = $this->createQueryBuilder('kv');
        $qb->join("kv.kpi", "k");
        $qb->select('SUM(kv.value) as value');
        $qb->where("k.code = :kpi");
        $qb->setParameter("kpi", $confKey);

        $qb
            ->addSelect("CONCAT(WEEK(kv.date), '-', YEAR(kv.date)) as date")
            ->groupBy('date');

        return $qb->getQuery()->getResult();
    }
```


# Dashboard

The dashboard displays a fixed list of widgets, without any user customization of the layout. A widget can still let each user [configure its data](#per-user-widget-configuration), typically to filter it.
The list of widgets to render is supplied by a service that the application must implement, and can be displayed on a single screen or [split into tabs](#tabs).

## Setup

### 1. Route

The routes of the bundle display it on `/` (`homepage`) and `/dashboard/static` (`static_dashboard`). To use `/` for
something else, declare your own route on this path before the ones of the bundle.

### 2. Implement the static widget provider (mandatory)

The controller does not know which widgets to display: it delegates that to a service implementing `Lle\DashboardBundle\Contracts\StaticWidgetProviderInterface`:

```php
namespace Lle\DashboardBundle\Contracts;

interface StaticWidgetProviderInterface
{
    public function getMyWidgets(): array;

    public function getWidget(string $index): ?WidgetTypeInterface;
}
```

`getMyWidgets()` returns the ordered list of widget instances to render. `getWidget($index)` resolves a single widget by the **array key** used in `getMyWidgets()` — that key is the `staticIndex` passed to the ajax refresh route.

Inject `iterable $widgetTypes` (Symfony tagged iterator) to receive every widget type defined in the project: widgets are auto-tagged with `lle_dashboard.widget` because they implement `WidgetTypeInterface`. Then pick the ones you want to display, optionally overriding their config (title, etc.) via `setConfig()`.

Real example from this project (`src/Service/Dashboard/StaticWidgetProvider.php`):

```php
namespace App\Service\Dashboard;

use App\Widget\DossierWorkflow;
use App\Widget\MonitoringBoxes;
use App\Widget\QuotaSms;
use App\Widget\StatsDayWidget;
use App\Widget\StatsWidget;
use App\Widget\SuiviTelechargement;
use Lle\DashboardBundle\Contracts\StaticWidgetProviderInterface;
use Lle\DashboardBundle\Contracts\WidgetTypeInterface;
use Lle\DashboardBundle\Widgets\AbstractWidget;

class StaticWidgetProvider implements StaticWidgetProviderInterface
{
    /** @var array<string, WidgetTypeInterface> */
    protected array $widgetTypes = [];

    /** @var array<string, WidgetTypeInterface> */
    protected array $widgets = [];

    public function __construct(iterable $widgetTypes)
    {
        /** @var WidgetTypeInterface $widgetType */
        foreach ($widgetTypes as $widgetType) {
            if ($widgetType->getType()) {
                $this->widgetTypes[$widgetType->getType()] = $widgetType;
            }
        }

        $this->widgets = [
            "workflow" => $this->buildWidget(DossierWorkflow::class, ['title' => 'Dossier Workflow']),
            "boxs" => $this->buildWidget(MonitoringBoxes::class, ['title' => 'Monitoring Boxes']),
            "quotaSms" => $this->buildWidget(QuotaSms::class, ['title' => 'Quota SMS']),
            "suivisTelechargement" => $this->buildWidget(SuiviTelechargement::class, ['title' => 'Suivis Téléchargement']),
            "statsDay" => $this->buildWidget(StatsDayWidget::class, ['title' => 'Stats par jours']),
            "statsAnnuelle" => $this->buildWidget(StatsWidget::class, ['title' => 'Stats']),
        ];
    }

    public function getWidgetType(string $widgetType): ?WidgetTypeInterface
    {
        if (array_key_exists($widgetType, $this->widgetTypes)) {
            return clone $this->widgetTypes[$widgetType];
        }

        return null;
    }

    private function buildWidget(string $class, array $config): AbstractWidget
    {
        $type = self::classToType($class);
        $widget = $this->widgetTypes[$type] ?? null;

        if (!$widget instanceof AbstractWidget) {
            throw new \RuntimeException(sprintf('Widget type "%s" is not registered or does not extend AbstractWidget.', $type));
        }

        $clone = clone $widget;
        $clone->setConfig($config);

        return $clone;
    }

    public function getMyWidgets(): array
    {
        return $this->widgets;
    }

    public function getWidget(string $index): ?WidgetTypeInterface
    {
        return $this->widgets[$index] ?? null;
    }

    private static function classToType(string $class): string
    {
        return str_replace('\\', '_', $class) . '_widget';
    }
}
```

A few things worth noting:

- The `buildWidget()` helper centralizes the lookup-clone-configure logic. It returns `AbstractWidget` (not `WidgetTypeInterface`) because `setConfig()` lives on `AbstractWidget` — typing it that way keeps PHPStan happy and lets callers chain `setConfig()` directly.
- It throws a `RuntimeException` if the widget type is missing (typo in the FQCN, widget not tagged, etc.) rather than silently returning `null` and crashing later on `->setConfig()`. Failing fast at construction time gives a clear stack trace instead of a confusing "method on null" error.
- The instances stored in `$this->widgets` are **clones**, so the per-widget `setConfig()` does not mutate the shared widget type registered in the container.
- The array keys (`"workflow"`, `"boxs"`, ...) are stable identifiers used as `staticIndex` by the ajax refresh route. Don't rename them lightly if the dashboard is already in production.
- `setConfig(['title' => '...'])` lets you display the same widget type several times with different titles, without subclassing.

### 3. Declare your provider to the bundle

The bundle exposes a `static_widget_provider` configuration key. Set it to your implementation FQCN: the bundle aliases `StaticWidgetProviderInterface` to that service so the controller can autowire it.

```yaml
# config/packages/lle_dashboard.yaml
lle_dashboard:
    static_widget_provider: App\Service\Dashboard\StaticWidgetProvider
```

The key defaults to `null`: the alias is then simply not registered, and the dashboard fails — at request time, not at container compile time.

### 4. Widget sizing

Widgets are laid out in a Bootstrap grid. The default CSS class is computed from `getWidth()` (`col-md-{width}`).

You can override this per widget by implementing `getStaticCssClass()`. For example, `DossierWorkflow` in this project takes the full row:

```php
// src/Widget/DossierWorkflow.php
public function getStaticCssClass(): string
{
    return 'col-12 col-md-12';
}
```

### 5. Rendering

The dashboard calls `renderStatic()`, which calls `render()` by default. The ajax route
`/dashboard/render_static_widget/{staticIndex}` calls `getWidget($staticIndex)` on your provider and checks the widget's
role first. With the provider above, `staticIndex` is `"workflow"`, `"boxs"`, etc. — the keys of `$this->widgets`.

### 6. Assets

The widgets and the tabs need the Stimulus controllers of the bundle, see [Assets](#assets).

A widget that draws its own chart (`new Chart(...)` in its template) needs Chart.js, which your project provides:

```js
// assets/app.js
import Chart from 'chart.js/auto';

window.Chart = Chart;
```

## Widget visibility

The role of a widget is checked: a widget whose `supports()` returns
`false` — by default `ROLE_DASHBOARD_<WIDGET_NAME>`, see [Widget roles](#widget-roles) — is not displayed, and its
content cannot be fetched either.

- The dashboard filters the widgets returned by your provider, so you don't have to check any role in `getMyWidgets()`.
- The ajax route `render_static_widget` answers **404** for an unknown key, and **403** for a widget the user is not
  granted.

> :warning: Make sure the groups that must see a widget are actually granted its role, otherwise the widget silently
> disappears from the dashboard.

## Tabs

A static dashboard can be split into tabs. Implement `StaticTabProviderInterface` instead of
`StaticWidgetProviderInterface` — it extends it, so `getMyWidgets()` and `getWidget()` stay exactly the same — and
describe the tabs with `StaticTab` objects:

```php
use Lle\DashboardBundle\Contracts\StaticTabProviderInterface;
use Lle\DashboardBundle\Dto\StaticTab;

class StaticWidgetProvider implements StaticTabProviderInterface
{
    // getMyWidgets() and getWidget() are unchanged

    public function getTabs(): array
    {
        return [
            new StaticTab('monitoring', 'dashboard.tab.monitoring', ['workflow', 'boxs']),
            new StaticTab(
                key: 'sms',
                label: 'dashboard.tab.sms',
                widgetKeys: ['quotaSms'],
                icon: 'fa fa-comment',
                cssClass: 'text-danger',
            ),
        ];
    }
}
```

| Argument | Description |
| --- | --- |
| `key` | Stable identifier of the tab: used in the DOM, and in the url fragment (`#tab-sms`) that reopens the dashboard on that tab. |
| `label` | Title of the tab, translated with the default domain. |
| `widgetKeys` | Keys of the widgets displayed in the tab — the very keys returned by `getMyWidgets()`. |
| `icon` | Optional css classes of an icon displayed before the label, e.g. `fa fa-docker`. |
| `cssClass` | Optional css classes added to the tab itself, e.g. `text-danger`. |

A few things worth noting:

- **Tabs or a single screen, not both.** A tabbed dashboard displays nothing outside of its tabs: every key returned by
  `getMyWidgets()` must be assigned to a tab, otherwise a `LogicException` is thrown — as it is for a tab referencing an
  unknown widget key, or for a duplicated tab key. To keep the single-screen mode, keep implementing
  `StaticWidgetProviderInterface`.
- **A tab whose widgets are all forbidden for the current user is not displayed at all**, so nobody lands on an empty
  tab. A dashboard whose every tab is hidden displays no tab bar.
- **The widgets of a tab are only fetched the first time that tab is displayed.** Besides saving requests, this is what
  lets a widget compute its own width: a table or a chart rendered inside a hidden pane would size itself against a
  zero-width container.
- The tab bar is plain Bootstrap 5 markup (`nav-tabs` + `tab-content`) driven by the Stimulus controllers of the
  bundle: the widget templates need no change.

## Per-user widget configuration

A static widget can let each user configure — typically filter — the data it displays. The widget, its place and its
size stay the same for everyone: only the values each user submits through the widget's config form are stored, one
row per user and per widget key.

> :warning: The values a user submits are merged over the config of the widget, so a field of the form can overwrite a
> key of that config. Only expose display preferences (a period, a sort, a filter the user may choose), never a key
> that limits what the user is allowed to see (a perimeter, a customer, an identifier). The form is always protected by
> its csrf token, a widget cannot turn it off with `csrf_protection => false`.

### 1. Declare the config form in the widget

```php
use Lle\DashboardBundle\Widgets\AbstractWidget;

class ProjectExposureWidget extends AbstractWidget
{
    public function getConfigFormType(): ?string
    {
        return ProjectExposureWidgetType::class;
    }

    public function render(): string
    {
        return $this->twig('dashboard/widget/project_exposure.html.twig', [
            // typed values: the form turns the stored ids back into entities
            // (a Doctrine Collection for a multiple EntityType, null while the user has no config)
            'rows' => $this->service->getRows($this->getConfig('projets')),
        ]);
    }
}
```

```php
class ProjectExposureWidgetType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('projets', EntityType::class, [
            'class' => Projet::class,
            'multiple' => true,
            'required' => false,
        ]);
    }
}
```

- The form **must not declare a `data_class`**: its data, an array, is merged over the config the provider may have set
  with `setConfig()`, and each field is read back with `$this->getConfig('field_name')`.
- `getConfigFormOptions()` returns the options passed to the form, if it needs any.
- Nothing to change in the widget template: the bundle renders the config button and its panel over the top right
  corner of the widget's card, outside of the widget's own markup. The button is highlighted while the user has a
  config of their own.
- The fields get a Bootstrap floating label each, the layout of Crudit's forms (checkboxes, radios and compound
  fields are rendered as plain rows). To lay them out differently, override
  `templates/bundles/LleDashboardBundle/dashboard/_static_widget_config_fields.html.twig`, which receives the `form`.

### 2. Create the table

The configs are stored in a `lle_dashboard_static_widget_config` table, mapped by the bundle (`StaticWidgetConfig`
entity). Generate the migration in your application:

```bash
bin/console doctrine:migrations:diff
```

### How it works

- **Stored as posted, typed when read.** The submitted values are stored as the browser sent them (ids, strings), the
  CSRF token excepted, then submitted again to the same form whenever the widget is rendered: the form turns them back
  into entities, integers, dates... A stored config that is no longer valid — an entity deleted since, a choice
  removed from the form — is ignored, the widget falls back to its default config, and the user can reset it.
- **Per user.** A config belongs to the authenticated user (`UserInterface::getUserIdentifier()`). Without an
  authenticated user, no config form is offered.
- **The shared widget service is never modified.** Static widgets are services shared by every user — and, under a
  persistent worker such as FrankenPHP, by every request: the user's config is always applied to a copy.
- **Ajax, no page reload.** Saving (`static_widget_save_config`) and resetting (`static_widget_reset_config`) both
  answer with the widget rendered again, which replaces the previous one: the current tab is kept. An invalid
  submission answers **422** with the form errors displayed. Both routes are `POST` only, CSRF protected, and apply the
  same role check as `render_static_widget` (**404** for an unknown or not configurable widget, **403** for a widget
  the user is not granted).

- **Enhancing the form fields.** The widget markup is injected by ajax, after the page has loaded: javascript that
  only runs on page load (TomSelect, tooltips...) does not reach it. The bundle dispatches a
  `lle-dashboard:widget-rendered` event, which bubbles, on the widget container every time a widget is rendered —
  including after a config is saved or reset:

  ```js
  document.addEventListener("lle-dashboard:widget-rendered", (event) => {
      event.target.querySelectorAll("select.choice-tom-select:not(.tomselected)")
          .forEach((select) => new TomSelect(select, { plugins: ["remove_button"] }));
  });
  ```

## Printing a widget

Every static widget gets a print button, next to its config button, rendered by the bundle outside of the widget's
template. It opens `print_static_widget` (`/dashboard/print_static_widget/{staticIndex}`) in a new tab: the widget
alone, with the **config of the current user applied** — what the user sees on the dashboard is what gets printed —
and the browser's print dialog opens once the page is loaded. The route applies the same role check as
`render_static_widget`.

The page extends your `base.html.twig`, without its navigation (`body` block), so the widget keeps the application's
styles. `getCssTagsForPrint()` / `getJsTagsForPrint()` add Encore entries to it (they have no effect under AssetMapper).

A widget sized for the dashboard grid (fixed height, scroll box, collapsed rows...) usually needs a few print rules:
the widget is wrapped in `.lle-dashboard-print`, so scope them under it in your own stylesheet:

```scss
.lle-dashboard-print .my-scroll-box {
    height: auto;
    max-height: none;
    overflow: visible;
}
```

To remove the print button of a widget:

```php
public function isStaticPrintable(): bool
{
    return false;
}
```

# When a user is deleted

The configurations of the widgets are linked to the user by value only (there is no foreign key), so
they stay in the database when the user is deleted. Remove them when you delete the user, for example in a Doctrine
`preRemove` listener or in your delete action:

```php
$staticWidgetConfigRepository->removeByUserIdentifier($user->getUserIdentifier());
```
