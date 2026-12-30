# Test applications

The bundle installed as a project does, **without CruditBundle**, in two Symfony applications:

- `assetmapper`: AssetMapper. It holds the code, the templates and the configuration.
- `encore`: the same code, built with Webpack Encore. Only its Kernel and its assets are its own.

`smoke.mjs` drives the dashboard in a real browser (Playwright) and checks its accessibility (axe-core): tabs, loading and
failure of a widget, configuration, charts, print, roles, right to left. `KNOWN` lists the rules of axe that the current
templates do not meet: remove one when its lot is done. The CI runs it on both applications, in dev and in prod, on
Chromium and WebKit (`.github/workflows/apps.yml`).

## Run it

```bash
cd tests/apps/assetmapper
composer install
php bin/console importmap:install      # encore: npm install && npm run dev
php bin/console doctrine:schema:create
php -S 127.0.0.1:8080 -t public        # alice / alice

cd tests/apps
npm install && npx playwright install chromium
node smoke.mjs http://127.0.0.1:8080
```

The bundle is **copied** into `vendor/`: after a change, run `composer reinstall 2lenet/dashboard2-bundle`. Never link it
nor mount it there, Composer could erase the repository.

MakerBundle is installed because the bundle does not start without it (its makers are always registered).
