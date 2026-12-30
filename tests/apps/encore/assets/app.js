import { startStimulusApp } from '@symfony/stimulus-bridge';
import Chart from 'chart.js/auto';
import '@2lenet/crudit-ui-bundle/dist/ui.css';
import '@2lenet/dashboard2-bundle/dist/dashboard.css';

startStimulusApp(require.context(
    '@symfony/stimulus-bridge/lazy-controller-loader!./controllers',
    true,
    /\.[jt]sx?$/
));

// See assets/app.js of the application assetmapper
if (!window.location.search.includes('without-chart')) {
    window.Chart = Chart;
}
