import { Controller } from '@hotwired/stimulus';

/*
 * A widget: its content is fetched once it is active (see the controller "dashboard"), then replaced each time the
 * user saves or resets its configuration. Fires "lle-dashboard:widget-rendered" on its element after each rendering.
 */
export default class extends Controller {
    static targets = ['spinner', 'error', 'panel', 'toggle'];
    static values = {url: String, active: Boolean};

    initialize() {
        this.loaded = false;
    }

    disconnect() {
        this.request?.abort();
        // Connected again (Back with Turbo), the widget is fetched again: its scripts would not have run.
        this.loaded = false;
    }

    // Also called when the controller connects. A widget that failed is retried when its tab is shown again.
    activeValueChanged(isActive) {
        if (isActive && !this.loaded) {
            this.load();
        }
    }

    async load() {
        this.loaded = true;
        this.toggleError(false);
        const request = this.request = new AbortController();

        try {
            const response = await fetch(this.urlValue, {signal: request.signal});
            if (!response.ok) {
                throw new Error(`HTTP ${response.status} ${response.statusText}`.trim());
            }
            this.render(await response.text());
        } catch (error) {
            if (request.signal.aborted) {
                return;
            }
            console.error(`Dashboard: the widget "${this.element.dataset.widgetIndex}" could not be loaded.`, error);
            this.loaded = false;
            this.toggleError(true);
        }
    }

    toggleConfig() {
        const isOpening = this.panelTarget.hidden;
        this.panelTarget.hidden = !isOpening;
        this.toggleTarget.setAttribute('aria-expanded', String(isOpening));
    }

    async save(event) {
        event.preventDefault();
        const form = event.currentTarget;
        const buttons = form.querySelectorAll('button[type="submit"]');
        const body = new FormData(form);
        buttons.forEach((button) => button.disabled = true);

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body,
                headers: {'X-Requested-With': 'XMLHttpRequest'},
            });
            // 422: the form with its errors
            if (!response.ok && response.status !== 422) {
                throw new Error(`HTTP ${response.status} ${response.statusText}`.trim());
            }
            this.render(await response.text());
        } catch (error) {
            console.error(`Dashboard: the configuration of the widget "${this.element.dataset.widgetIndex}" could not be saved.`, error);
            buttons.forEach((button) => button.disabled = false);
        }
    }

    render(html) {
        this.element.innerHTML = html;
        this.checkChart();
        this.runScripts();
        this.element.dispatchEvent(new CustomEvent('lle-dashboard:widget-rendered', {
            bubbles: true,
            detail: {widgetIndex: this.element.dataset.widgetIndex},
        }));
    }

    // The scripts injected through innerHTML are inert: they are created again to run.
    runScripts() {
        this.element.querySelectorAll('script').forEach((inert) => {
            const script = document.createElement('script');
            [...inert.attributes].forEach(({name, value}) => script.setAttribute(name, value));
            script.textContent = inert.textContent;
            inert.replaceWith(script);
        });
    }

    // Up to 2.x, the bundle provided the global Chart. A script that imports Chart.js itself does not need it.
    checkChart() {
        const needsChart = [...this.element.querySelectorAll('script')].some(({textContent}) => (
            /\bnew\s+Chart\s*\(/.test(textContent) && !/\bimport\b/.test(textContent)
        ));
        if (needsChart && !window.Chart) {
            console.error(
                `Dashboard: the widget "${this.element.dataset.widgetIndex}" uses Chart, which the bundle no longer provides. `
                + "Add to the JavaScript of your project: import Chart from 'chart.js/auto'; window.Chart = Chart; "
                + '(see "Chart.js" in UPGRADE-3.0.md of 2lenet/dashboard2-bundle).',
            );
        }
    }

    // Both are rendered by the server: nothing coming from a failed response is displayed.
    toggleError(hasFailed) {
        this.spinnerTargets.forEach((spinner) => spinner.hidden = hasFailed);
        this.errorTargets.forEach((error) => error.hidden = !hasFailed);
    }
}
