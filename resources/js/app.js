import './bootstrap';

import Alpine from 'alpinejs';
import { initUploadSizeCheck } from './upload-size';

window.Alpine = Alpine;

Alpine.start();

initUploadSizeCheck();
