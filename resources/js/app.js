import './bootstrap';
import './auth';
import Alpine from 'alpinejs';

window.Alpine = Alpine;

if (document.querySelector('canvas')) {
    import('chart.js/auto').then(({ default: Chart }) => {
        window.Chart = Chart;
        Alpine.start();
    });
} else {
    Alpine.start();
}
