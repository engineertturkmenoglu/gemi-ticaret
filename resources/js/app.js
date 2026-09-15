import Alpine from 'alpinejs';
import { offlineCapture } from './offline-capture';

window.Alpine = Alpine;

Alpine.data('offlineCapture', offlineCapture);

Alpine.start();
