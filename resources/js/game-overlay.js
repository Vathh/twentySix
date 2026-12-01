import alpine from 'alpinejs';
import { registerGameLiveViewer } from './gameLiveViewer.js';
import { registerGameOverlaySummary } from './gameOverlaySummary.js';
import './gameOverlayTicker.js';

registerGameLiveViewer(alpine);
registerGameOverlaySummary(alpine);

window.Alpine = alpine;
alpine.start();
