import { Controller } from '@hotwired/stimulus';

const HASH_PREFIX = '#tab-';

/*
 * The dashboard: shows the tab of the address (#tab-<key>) or the first one, and tells its widgets to load
 * (value "active" of the controller "widget"). The widgets of a tab load when it is shown for the first time: in a
 * hidden panel, a table or a chart cannot compute its own width.
 */
export default class extends Controller {
    static targets = ['tab', 'panel', 'widget'];

    connect() {
        const {hash} = window.location;
        const requested = this.tabTargets.find((tab) => hash === this.hashOf(tab) || hash === HASH_PREFIX + tab.dataset.tabKey);
        this.show(requested ?? this.tabTargets[0]);
    }

    select(event) {
        this.show(event.currentTarget);
        window.history.replaceState(window.history.state, '', this.hashOf(event.currentTarget));
    }

    hashOf(tab) {
        return HASH_PREFIX + encodeURIComponent(tab.dataset.tabKey);
    }

    show(selected) {
        this.tabTargets.forEach((tab) => {
            tab.classList.toggle('active', tab === selected);
            tab.setAttribute('aria-selected', String(tab === selected));
        });
        this.panelTargets.forEach((panel) => {
            const isShown = panel.id === selected?.getAttribute('aria-controls');
            panel.classList.toggle('active', isShown);
            panel.hidden = !isShown;
        });
        // Without tabs, no widget is in a panel: all of them are active.
        this.widgetTargets.forEach((widget) => {
            widget.setAttribute(
                'data-2lenet--dashboard2-bundle--widget-active-value',
                String(!widget.closest('[role="tabpanel"][hidden]')),
            );
        });
    }
}
