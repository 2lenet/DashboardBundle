import { startStimulusApp } from '@symfony/stimulus-bundle';
import Chart from 'chart.js/auto';

startStimulusApp();

// The widget App\Widget\InlineChartWidget uses the global Chart, as widgets of the projects do. ?without-chart: a
// project that forgot it.
if (!window.location.search.includes('without-chart')) {
    window.Chart = Chart;
}
