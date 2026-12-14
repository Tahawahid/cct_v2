import './bootstrap';
import Alpine from 'alpinejs';
import entryWizard from './entry-wizard';
import richNoteBox from './rich-note-box';
import salesManager from './sales-manager';

Alpine.data('entryWizard', entryWizard);
Alpine.data('richNoteBox', richNoteBox);
Alpine.data('salesManager', salesManager);

window.Alpine = Alpine;
Alpine.start();
