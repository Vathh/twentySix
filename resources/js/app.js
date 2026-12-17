import './bootstrap';
import alpine from 'alpinejs';
import { registerGameLiveViewer } from './gameLiveViewer.js';
import { registerFfaLiveViewer } from './ffaLiveViewer.js';
import { registerTournamentGroupsLive } from './tournamentGroupsLive.js';
import { registerTournamentBoard } from './tournamentBoard.js';
import { registerTournamentPlayoffLive } from './tournamentPlayoffLive.js';
import { registerTournamentPageLive } from './tournamentPageLive.js';
import { registerTournamentJoinRequestsLive } from './tournamentJoinRequestsLive.js';
import { registerIndexLoadMore } from './indexLoadMore.js';
import { registerHeadToHeadRecent } from './headToHeadRecent.js';
import { registerRefereeLogin } from './referee/refereeLogin.js';
import { registerRefereeGames } from './referee/refereeGames.js';
import { registerRefereeScoring } from './referee/refereeScoring.js';
import { registerLeagueRosterBoard } from './leagueRosterBoard.js';
import { registerRelatedUserSearch } from './relatedUserSearch.js';
import { registerPlayerSearch } from './playerSearch.js';
import { registerCheckoutWheels } from './checkoutWheel.js';
import { registerFriendsPanel } from './friendsPanel.js';
import { registerFeedPost } from './feedPost.js';
import { registerReportDialog } from './reportDialog.js';
import { observeFeedEnd, registerHomeFeed } from './activityFeed.js';
import { registerPlayerCareer } from './playerCareer.js';
import { registerPlayerAvatarCrop } from './playerAvatarCrop.js';
import { registerWebcamMatch } from './webcamMatch.js';
import { registerPlayHub } from './play/playHub.js';
import { registerLocalTrainingSetup } from './play/localTrainingSetup.js';
import { registerLocalFfaScoring } from './play/localFfaScoring.js';
import { registerQuickLobby } from './play/quickLobby.js';
import { registerFfaOnlineScoring } from './play/ffaOnlineScoring.js';
import { registerLeaguePlay } from './play/leaguePlay.js';
import { registerStructuredTraining } from './play/structuredTraining.js';

registerGameLiveViewer(alpine);
registerFfaLiveViewer(alpine);
registerTournamentGroupsLive(alpine);
registerTournamentBoard(alpine);
registerTournamentPlayoffLive(alpine);
registerTournamentPageLive(alpine);
registerTournamentJoinRequestsLive(alpine);
registerIndexLoadMore(alpine);
registerHeadToHeadRecent(alpine);
registerRefereeLogin(alpine);
registerRefereeGames(alpine);
registerRefereeScoring(alpine);
registerLeagueRosterBoard(alpine);
registerRelatedUserSearch(alpine);
registerPlayerSearch(alpine);
registerCheckoutWheels();
registerFriendsPanel(alpine);
registerFeedPost(alpine);
registerReportDialog(alpine);
registerHomeFeed(alpine);
registerPlayerCareer(alpine);
registerPlayerAvatarCrop(alpine);
registerWebcamMatch(alpine);
registerPlayHub(alpine);
registerLocalTrainingSetup(alpine);
registerLocalFfaScoring(alpine);
registerQuickLobby(alpine);
registerFfaOnlineScoring(alpine);
registerLeaguePlay(alpine);
registerStructuredTraining(alpine);

function registerSiteChromeOffsets() {
    const header = document.querySelector('.site-header');
    const footer = document.querySelector('.site-footer');
    const sync = () => {
        if (header) {
            document.documentElement.style.setProperty('--site-header-h', `${header.offsetHeight}px`);
        }
        if (footer) {
            document.documentElement.style.setProperty('--site-footer-h', `${footer.offsetHeight}px`);
        }
    };
    sync();
    if (typeof ResizeObserver !== 'undefined') {
        if (header) {
            new ResizeObserver(sync).observe(header);
        }
        if (footer) {
            new ResizeObserver(sync).observe(footer);
        }
    }
    window.addEventListener('resize', sync);
}

registerSiteChromeOffsets();

window.observeFeedEnd = observeFeedEnd;
window.Alpine = alpine;
alpine.start();
