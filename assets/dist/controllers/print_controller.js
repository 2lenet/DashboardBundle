import { Controller } from '@hotwired/stimulus';

/*
 * The print page of a widget: opens the print dialog once the page is loaded, with time for the charts to be drawn.
 */
export default class extends Controller {
    connect() {
        this.onLoad = () => {
            this.timeout = setTimeout(() => window.print(), 1000);
        };
        if (document.readyState === 'complete') {
            this.onLoad();
        } else {
            window.addEventListener('load', this.onLoad, {once: true});
        }
    }

    disconnect() {
        window.removeEventListener('load', this.onLoad);
        clearTimeout(this.timeout);
    }
}
