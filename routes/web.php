<?php

use App\Http\Controllers\AccountDeletionController;
use App\Http\Controllers\ActivityEngagementController;
use App\Http\Controllers\ActivityFeedWebController;
use App\Http\Controllers\Api\GameDetailController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\FeedModerationController;
use App\Http\Controllers\FriendInvitationController;
use App\Http\Controllers\FriendsController;
use App\Http\Controllers\GameOverlayStatPanelController;
use App\Http\Controllers\GameViewController;
use App\Http\Controllers\InvitationsController;
use App\Http\Controllers\LeagueController;
use App\Http\Controllers\LeagueSeasonController;
use App\Http\Controllers\MyCompetitionsController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\OrganizationPointSchemeController;
use App\Http\Controllers\OrganizationTournamentSeasonController;
use App\Http\Controllers\PagesController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\Play\PlayHubController;
use App\Http\Controllers\Play\PlayLeagueController;
use App\Http\Controllers\Play\PlayQuickGameController;
use App\Http\Controllers\Play\PlayStructuredTrainingController;
use App\Http\Controllers\Play\PlayTrainingController;
use App\Http\Controllers\PlayerController;
use App\Http\Controllers\QuickGameFfaLiveController;
use App\Http\Controllers\SeasonController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TournamentController;
use App\Http\Controllers\TournamentJoinLandingController;
use App\Http\Controllers\TournamentRefereeController;
use App\Http\Controllers\TournamentTabletLoginLandingController;
use App\Http\Controllers\WebcamMatchController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PagesController::class, 'showHomePage'])->name('pages.home');

if (app()->environment('local')) {
    Route::get('/dev/checkout-wheel', [PagesController::class, 'showCheckoutWheel'])
        ->name('dev.checkout-wheel');
}

Route::middleware(['auth', 'platform.admin'])
    ->get('/dev/screen-map', [PagesController::class, 'showScreenMap'])
    ->name('dev.screen-map');
Route::get('/join-tournament/{code}', [TournamentJoinLandingController::class, 'show'])
    ->where('code', '[A-Za-z0-9]+')
    ->name('tournaments.join-landing');
Route::get('/tablet-login/{code}', [TournamentTabletLoginLandingController::class, 'show'])
    ->where('code', '[A-Za-z0-9]+')
    ->name('tournaments.tablet-login-landing');

Route::prefix('referee')->name('referee.')->group(function () {
    Route::get('/login', [TournamentRefereeController::class, 'login'])->name('login');
    Route::get('/games', [TournamentRefereeController::class, 'games'])->name('games');
    Route::get('/score', [TournamentRefereeController::class, 'score'])->name('score');
});

/** Centrum gry — hub + tryby jak mobile Graj (scoring w Alpine → /api). */
Route::prefix('graj')->name('play.')->group(function () {
    Route::get('/', [PlayHubController::class, 'hub'])->name('hub');
    Route::get('/wolna-gra', [PlayTrainingController::class, 'setup'])->name('training.setup');
    Route::get('/wolna-gra/gra', [PlayTrainingController::class, 'score'])->name('training.score');

    Route::middleware('auth')->group(function () {
        Route::get('/szybka-gra', [PlayQuickGameController::class, 'lobby'])->name('quick.lobby');
        Route::get('/szybka-gra/gra', [PlayQuickGameController::class, 'score'])->name('quick.score');
        Route::get('/liga', [PlayLeagueController::class, 'index'])->name('league.index');
        Route::get('/liga/{leagueGame}', [PlayLeagueController::class, 'lobby'])
            ->whereNumber('leagueGame')
            ->name('league.lobby');
        Route::get('/liga/{leagueGame}/gra', [PlayLeagueController::class, 'score'])
            ->whereNumber('leagueGame')
            ->name('league.score');
        Route::get('/trening', [PlayStructuredTrainingController::class, 'home'])->name('training.home');
        Route::get('/trening/katalog/{kind}', [PlayStructuredTrainingController::class, 'catalog'])
            ->where('kind', 'exercises|plans|challenges|events')
            ->name('training.catalog');
        Route::get('/trening/cwiczenie/{exercise}', [PlayStructuredTrainingController::class, 'exercise'])
            ->where('exercise', '[A-Za-z0-9_\\-]+')
            ->name('training.exercise');
        Route::get('/trening/wyzwanie/{challenge}', [PlayStructuredTrainingController::class, 'challenge'])
            ->whereNumber('challenge')
            ->name('training.challenge');
    });
});

Route::get('/games/{type}/{id}/head-to-head', [GameDetailController::class, 'headToHead'])
    ->where('type', 'group|playoff|quick|league')
    ->whereNumber('id')
    ->name('games.head-to-head');
Route::get('/games/{type}/{id}', [GameViewController::class, 'show'])
    ->where('type', 'group|playoff|quick|league')
    ->whereNumber('id')
    ->name('games.show');
Route::post('/games/{type}/{id}/result', [GameViewController::class, 'updateResult'])
    ->where('type', 'group|playoff')
    ->whereNumber('id')
    ->middleware('auth')
    ->name('games.result.update');
Route::post('/games/{type}/{id}/cancel', [GameViewController::class, 'cancel'])
    ->where('type', 'group|playoff')
    ->whereNumber('id')
    ->middleware('auth')
    ->name('games.cancel');
Route::post('/games/{type}/{id}/reopen', [GameViewController::class, 'reopen'])
    ->where('type', 'group|playoff')
    ->whereNumber('id')
    ->middleware('auth')
    ->name('games.reopen');
Route::get('/games/{type}/{id}/live', [GameViewController::class, 'live'])
    ->where('type', 'group|playoff|quick|league')
    ->whereNumber('id')
    ->name('games.live');
Route::get('/games/{type}/{id}/overlay', [GameViewController::class, 'overlay'])
    ->where('type', 'group|playoff|quick|league')
    ->whereNumber('id')
    ->name('games.overlay');
Route::get('/games/{type}/{id}/overlay-summary', [GameViewController::class, 'overlaySummary'])
    ->where('type', 'group|playoff')
    ->whereNumber('id')
    ->name('games.overlay-summary');
Route::get('/games/{type}/{id}/overlay-summary/state', [GameViewController::class, 'overlaySummaryState'])
    ->where('type', 'group|playoff')
    ->whereNumber('id')
    ->name('games.overlay-summary.state');
Route::get('/games/{type}/{id}/overlay-controls', [GameOverlayStatPanelController::class, 'show'])
    ->where('type', 'group|playoff')
    ->whereNumber('id')
    ->middleware('auth')
    ->name('games.overlay-controls');
Route::post('/games/{type}/{id}/overlay-controls/show', [GameOverlayStatPanelController::class, 'triggerShow'])
    ->where('type', 'group|playoff')
    ->whereNumber('id')
    ->middleware('auth')
    ->name('games.overlay-controls.show');
Route::post('/games/{type}/{id}/overlay-controls/hide', [GameOverlayStatPanelController::class, 'triggerHide'])
    ->where('type', 'group|playoff')
    ->whereNumber('id')
    ->middleware('auth')
    ->name('games.overlay-controls.hide');
Route::get('/games/{type}/{id}/overlay-ticker', [GameViewController::class, 'overlayTicker'])
    ->where('type', 'group|playoff')
    ->whereNumber('id')
    ->name('games.overlay-ticker');
Route::get('/games/{type}/{id}/overlay-ticker/state', [GameViewController::class, 'overlayTickerState'])
    ->where('type', 'group|playoff')
    ->whereNumber('id')
    ->name('games.overlay-ticker.state');
Route::get('/games/{type}/{id}/live/state', [GameViewController::class, 'liveState'])
    ->where('type', 'group|playoff|quick|league')
    ->whereNumber('id')
    ->name('games.live.state');

Route::get('/quick-game/lobby/{lobbyId}/live', [QuickGameFfaLiveController::class, 'live'])
    ->whereNumber('lobbyId')
    ->name('quick-game.ffa.live');
Route::get('/quick-game/lobby/{lobbyId}/live/state', [QuickGameFfaLiveController::class, 'liveState'])
    ->whereNumber('lobbyId')
    ->name('quick-game.ffa.live.state');

Route::get('/register', [PagesController::class, 'showRegisterPage'])->name('pages.registerPanel');
Route::get('/polityka-prywatnosci', [PagesController::class, 'showPrivacyPage'])->name('pages.privacy');
Route::get('/regulamin', [PagesController::class, 'showTermsPage'])->name('pages.terms');
Route::get('/usun-konto', [AccountDeletionController::class, 'create'])->name('pages.account.delete');
Route::post('/usun-konto', [AccountDeletionController::class, 'destroy'])
    ->middleware('throttle:account-login')
    ->name('account.delete');
Route::post('/register', [AuthController::class, 'register'])->name('register');
Route::get('/email/verify/sent', [PagesController::class, 'showVerifyEmailNoticePage'])->name('verification.notice');
Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name('verification.verify');
Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])
    ->middleware('throttle:6,1')
    ->name('verification.send');

Route::get('/forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
Route::post('/forgot-password', [PasswordResetController::class, 'store'])
    ->middleware('throttle:password-reset')
    ->name('password.email');
Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
Route::post('/reset-password', [PasswordResetController::class, 'update'])
    ->middleware('throttle:password-reset')
    ->name('password.update');
Route::get('/login', [PagesController::class, 'showLoginPage'])->name('pages.loginPanel');
Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:account-login')
    ->name('login');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
Route::post('/account/terms', [AuthController::class, 'acceptTerms'])
    ->middleware('auth')
    ->name('account.terms.accept');

Route::middleware(['auth', 'platform.admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [\App\Http\Controllers\PlatformAdminController::class, 'dashboard'])->name('dashboard');
    Route::get('/users', [\App\Http\Controllers\PlatformAdminController::class, 'users'])->name('users');
    Route::get('/users/{user}', [\App\Http\Controllers\PlatformAdminController::class, 'showUser'])
        ->whereNumber('user')
        ->name('users.show');
    Route::get('/users/{user}/training', [\App\Http\Controllers\PlatformAdminController::class, 'showUserTraining'])
        ->whereNumber('user')
        ->name('users.training');
    Route::post('/users/{user}/can-create-organizations', [\App\Http\Controllers\PlatformAdminController::class, 'updateCanCreateOrganizations'])
        ->whereNumber('user')
        ->name('users.can-create-organizations');
    Route::post('/users/{user}/ban', [\App\Http\Controllers\PlatformAdminController::class, 'updateBanned'])
        ->whereNumber('user')
        ->name('users.ban');
    Route::get('/reports', [\App\Http\Controllers\PlatformAdminController::class, 'reports'])->name('reports');
    Route::post('/reports/{report}/dismiss', [\App\Http\Controllers\PlatformAdminController::class, 'dismissReport'])
        ->whereNumber('report')
        ->name('reports.dismiss');
    Route::post('/reports/{report}/delete-post', [\App\Http\Controllers\PlatformAdminController::class, 'deleteReportedPost'])
        ->whereNumber('report')
        ->name('reports.delete-post');
    Route::post('/reports/{report}/delete-comment', [\App\Http\Controllers\PlatformAdminController::class, 'deleteReportedComment'])
        ->whereNumber('report')
        ->name('reports.delete-comment');
    Route::post('/reports/{report}/ban', [\App\Http\Controllers\PlatformAdminController::class, 'banReportedUser'])
        ->whereNumber('report')
        ->name('reports.ban');
    Route::get('/deleted', [\App\Http\Controllers\PlatformAdminController::class, 'deleted'])->name('deleted');
    Route::post('/deleted/{kind}/{id}/restore', [\App\Http\Controllers\PlatformAdminController::class, 'restore'])
        ->whereNumber('id')
        ->name('deleted.restore');

    Route::get('/push', [\App\Http\Controllers\AdminPushController::class, 'index'])->name('push.index');
    Route::post('/push', [\App\Http\Controllers\AdminPushController::class, 'store'])->name('push.store');

    Route::get('/training', [\App\Http\Controllers\TrainingAdminController::class, 'index'])->name('training.index');
    Route::get('/training/{kind}', [\App\Http\Controllers\TrainingAdminController::class, 'list'])
        ->whereIn('kind', ['exercises', 'plans', 'challenges', 'events'])
        ->name('training.list');
    Route::get('/training/{kind}/create', [\App\Http\Controllers\TrainingAdminController::class, 'create'])
        ->whereIn('kind', ['exercises', 'plans', 'challenges', 'events'])
        ->name('training.create');
    Route::post('/training/{kind}', [\App\Http\Controllers\TrainingAdminController::class, 'store'])
        ->whereIn('kind', ['exercises', 'plans', 'challenges', 'events'])
        ->name('training.store');
    Route::get('/training/definitions/{definition}', [\App\Http\Controllers\TrainingAdminController::class, 'show'])
        ->whereNumber('definition')
        ->name('training.show');
    Route::get('/training/definitions/{definition}/edit', [\App\Http\Controllers\TrainingAdminController::class, 'edit'])
        ->whereNumber('definition')
        ->name('training.edit');
    Route::put('/training/definitions/{definition}', [\App\Http\Controllers\TrainingAdminController::class, 'update'])
        ->whereNumber('definition')
        ->name('training.update');
    Route::post('/training/definitions/{definition}/activate', [\App\Http\Controllers\TrainingAdminController::class, 'activate'])
        ->whereNumber('definition')
        ->name('training.activate');
    Route::post('/training/definitions/{definition}/deactivate', [\App\Http\Controllers\TrainingAdminController::class, 'deactivate'])
        ->whereNumber('definition')
        ->name('training.deactivate');
    Route::post('/training/definitions/{definition}/cancel', [\App\Http\Controllers\TrainingAdminController::class, 'cancel'])
        ->whereNumber('definition')
        ->name('training.cancel');
    Route::post('/training/definitions/{definition}/remove', [\App\Http\Controllers\TrainingAdminController::class, 'remove'])
        ->whereNumber('definition')
        ->name('training.remove');
    Route::post('/training/definitions/{definition}/event/pause', [\App\Http\Controllers\TrainingAdminController::class, 'pauseEvent'])
        ->whereNumber('definition')
        ->name('training.event.pause');
    Route::post('/training/definitions/{definition}/event/resume', [\App\Http\Controllers\TrainingAdminController::class, 'resumeEvent'])
        ->whereNumber('definition')
        ->name('training.event.resume');
    Route::post('/training/definitions/{definition}/event/close', [\App\Http\Controllers\TrainingAdminController::class, 'closeEvent'])
        ->whereNumber('definition')
        ->name('training.event.close');

    Route::prefix('webcam')->name('webcam.')->group(function () {
        Route::get('/', [WebcamMatchController::class, 'index'])->name('index');
        Route::post('/', [WebcamMatchController::class, 'store'])->name('store');
        Route::post('/broadcasting/auth', [WebcamMatchController::class, 'broadcastAuth'])->name('broadcast.auth');
        Route::get('/matches/{match}', [WebcamMatchController::class, 'show'])->whereNumber('match')->name('show');
        Route::get('/matches/{match}/state', [WebcamMatchController::class, 'state'])->whereNumber('match')->name('state');
        Route::post('/matches/{match}/ready', [WebcamMatchController::class, 'ready'])->whereNumber('match')->name('ready');
        Route::post('/matches/{match}/visits', [WebcamMatchController::class, 'visit'])->whereNumber('match')->name('visit');
        Route::post('/matches/{match}/undo', [WebcamMatchController::class, 'undo'])->whereNumber('match')->name('undo');
        Route::post('/matches/{match}/signal', [WebcamMatchController::class, 'signal'])->whereNumber('match')->name('signal');
    });
});

Route::middleware('auth')->group(function () {
    Route::get('/feed/activities/{activity}/comments', [ActivityEngagementController::class, 'comments'])
        ->whereNumber('activity')
        ->name('feed.comments.index');
    Route::post('/feed/activities/{activity}/comments', [ActivityEngagementController::class, 'storeComment'])
        ->whereNumber('activity')
        ->name('feed.comments.store');
    Route::delete('/feed/comments/{comment}', [ActivityEngagementController::class, 'destroyComment'])
        ->whereNumber('comment')
        ->name('feed.comments.destroy');
    Route::put('/feed/activities/{activity}/reaction', [ActivityEngagementController::class, 'react'])
        ->whereNumber('activity')
        ->name('feed.reactions.activity');
    Route::put('/feed/comments/{comment}/reaction', [ActivityEngagementController::class, 'reactToComment'])
        ->whereNumber('comment')
        ->name('feed.reactions.comment');
    Route::post('/blocks', [FeedModerationController::class, 'block'])->name('blocks.store');
    Route::delete('/blocks/{user}', [FeedModerationController::class, 'unblock'])
        ->whereNumber('user')
        ->name('blocks.destroy');
    Route::post('/reports', [FeedModerationController::class, 'report'])->name('reports.store');
});

Route::middleware('auth')->prefix('settings')->name('settings.')->group(function () {
    Route::get('/', [SettingsController::class, 'index'])->name('index');
    Route::get('/feed', [ActivityFeedWebController::class, 'edit'])->name('feed.edit');
    Route::put('/feed', [ActivityFeedWebController::class, 'update'])->name('feed.update');
    Route::get('/blocks', [FeedModerationController::class, 'blocked'])->name('blocks.index');
    Route::get('/password', [SettingsController::class, 'editPassword'])->name('password.edit');
    Route::put('/password', [SettingsController::class, 'updatePassword'])->name('password.update');
});

Route::middleware('auth')->get('/me', [MyCompetitionsController::class, 'index'])->name('me.index');
Route::middleware('auth')->post('/me/organizations/{organization}/leave', [MyCompetitionsController::class, 'leaveOrganization'])
    ->name('me.organizations.leave');

Route::middleware('auth')->prefix('invitations')->name('invitations.')->group(function () {
    Route::get('/', [InvitationsController::class, 'index'])->name('index');
    Route::post('/tournaments/{invitation}/accept', [InvitationsController::class, 'acceptTournament'])
        ->whereNumber('invitation')
        ->name('tournaments.accept');
    Route::post('/tournaments/{invitation}/reject', [InvitationsController::class, 'rejectTournament'])
        ->whereNumber('invitation')
        ->name('tournaments.reject');
    Route::post('/tournaments/{invitation}/withdraw', [InvitationsController::class, 'withdrawTournament'])
        ->whereNumber('invitation')
        ->name('tournaments.withdraw');
    Route::post('/organizations/{invitation}/accept', [InvitationsController::class, 'acceptOrganization'])
        ->whereNumber('invitation')
        ->name('organizations.accept');
    Route::post('/organizations/{invitation}/reject', [InvitationsController::class, 'rejectOrganization'])
        ->whereNumber('invitation')
        ->name('organizations.reject');
    Route::post('/leagues/{invitation}/accept', [InvitationsController::class, 'acceptLeague'])
        ->whereNumber('invitation')
        ->name('leagues.accept');
    Route::post('/leagues/{invitation}/reject', [InvitationsController::class, 'rejectLeague'])
        ->whereNumber('invitation')
        ->name('leagues.reject');
    Route::post('/quick-game/lobby/{lobby}/join', [InvitationsController::class, 'joinQuickGame'])
        ->whereNumber('lobby')
        ->name('quick-game.join');
    Route::post('/quick-game/{invitation}/reject', [InvitationsController::class, 'rejectQuickGame'])
        ->whereNumber('invitation')
        ->name('quick-game.reject');
    Route::post('/league-games/{leagueGame}/accept', [InvitationsController::class, 'acceptLeagueGame'])
        ->whereNumber('leagueGame')
        ->name('league-games.accept');
    Route::post('/league-games/{leagueGame}/reject', [InvitationsController::class, 'rejectLeagueGame'])
        ->whereNumber('leagueGame')
        ->name('league-games.reject');
});

Route::get('/players/search', [PlayerController::class, 'search'])->name('players.search');
Route::get('/players/{player}/edit', [PlayerController::class, 'edit'])->middleware('auth')->name('players.edit');
Route::put('/players/{player}', [PlayerController::class, 'update'])->middleware('auth')->name('players.update');
Route::get('/players/{player}', [PlayerController::class, 'show'])->name('players.show');
Route::get('/players/{player}/head-to-head', [PlayerController::class, 'headToHead'])
    ->middleware('auth')
    ->name('players.head-to-head');
Route::get('/players/{player}/badges/compare', [PlayerController::class, 'compareBadges'])
    ->middleware('auth')
    ->name('players.badges.compare');
Route::get('/players/{player}/games', [PlayerController::class, 'gameHistory'])->name('players.games');
Route::get('/players/{player}/feed', [PlayerController::class, 'profileFeed'])->name('players.feed');
Route::get('/players/{player}/career', [PlayerController::class, 'career'])->name('players.career');
Route::post('/players/{player}/add-friend', [PlayerController::class, 'addFriend'])->name('players.add-friend')->middleware('auth');
Route::delete('/players/{player}/friend', [PlayerController::class, 'removeFriend'])->name('players.remove-friend')->middleware('auth');
Route::post('/players/{player}/follow', [ActivityFeedWebController::class, 'followPlayer'])->name('players.follow')->middleware('auth');
Route::delete('/players/{player}/follow', [ActivityFeedWebController::class, 'unfollowPlayer'])->name('players.unfollow')->middleware('auth');
Route::get('/friends/panel', [FriendsController::class, 'panel'])->name('friends.panel')->middleware('auth');
Route::post('/friends/invitations/{invitation}/accept', [FriendInvitationController::class, 'accept'])->name('friends.invitations.accept')->middleware('auth');
Route::post('/friends/invitations/{invitation}/reject', [FriendInvitationController::class, 'reject'])->name('friends.invitations.reject')->middleware('auth');

Route::resource('organizations', OrganizationController::class)->except(['destroy']);
Route::delete('/organizations/{organization}', [OrganizationController::class, 'destroy'])
    ->middleware('auth')
    ->name('organizations.destroy');
Route::post('/organizations/{organization}/follow', [ActivityFeedWebController::class, 'followOrganization'])
    ->middleware('auth')
    ->name('organizations.follow');
Route::delete('/organizations/{organization}/follow', [ActivityFeedWebController::class, 'unfollowOrganization'])
    ->middleware('auth')
    ->name('organizations.unfollow');
Route::post('/organizations/{organization}/join-requests', [OrganizationController::class, 'applyJoinRequest'])
    ->middleware('auth')
    ->name('organizations.join-requests.store');
Route::post('/organizations/{organization}/join-requests/{joinRequest}/approve', [OrganizationController::class, 'approveJoinRequest'])
    ->middleware('auth')
    ->whereNumber('joinRequest')
    ->name('organizations.join-requests.approve');
Route::post('/organizations/{organization}/join-requests/{joinRequest}/reject', [OrganizationController::class, 'rejectJoinRequest'])
    ->middleware('auth')
    ->whereNumber('joinRequest')
    ->name('organizations.join-requests.reject');
Route::prefix('organizations/{organization}')->group(function () {
    Route::get('/relatedUsers', [OrganizationController::class, 'relatedUsers'])->name('organizations.relatedUsers');
    Route::post('/relatedUsers/add', [OrganizationController::class, 'addRelatedUser'])->name('organizations.relatedUsers.add');
    Route::post('/relatedUsers/invitations/{invitation}/cancel', [OrganizationController::class, 'cancelRelatedUserInvitation'])
        ->whereNumber('invitation')
        ->name('organizations.relatedUsers.invitations.cancel');
    Route::delete('/relatedUsers/remove', [OrganizationController::class, 'removeRelatedUser'])->name('organizations.relatedUsers.remove');

    Route::get('/point-scheme', [OrganizationPointSchemeController::class, 'edit'])->name('organizations.point-scheme.edit');
    Route::put('/point-scheme', [OrganizationPointSchemeController::class, 'update'])->name('organizations.point-scheme.update');
    Route::post('/point-scheme/reset', [OrganizationPointSchemeController::class, 'reset'])->name('organizations.point-scheme.reset');

    Route::get('/tournament-seasons', [OrganizationTournamentSeasonController::class, 'edit'])->name('organizations.tournament-seasons.edit');
    Route::post('/tournament-seasons/attach', [OrganizationTournamentSeasonController::class, 'attach'])->name('organizations.tournament-seasons.attach');
    Route::post('/tournament-seasons/detach', [OrganizationTournamentSeasonController::class, 'detach'])->name('organizations.tournament-seasons.detach');

    Route::get('/admins', [OrganizationController::class, 'admins'])->name('organizations.admins');
    Route::post('/admins/add', [OrganizationController::class, 'addAdmin'])->name('organizations.admins.add');
    Route::delete('/admins/remove', [OrganizationController::class, 'removeAdmin'])->name('organizations.admins.remove');

    Route::get('/guests', [OrganizationController::class, 'guests'])->name('organizations.guests');
    Route::post('/guests/add', [OrganizationController::class, 'addGuest'])->name('organizations.guests.add');
    Route::delete('/guests/remove', [OrganizationController::class, 'removeGuest'])->name('organizations.guests.remove');

    Route::get('/leagues/create', [LeagueController::class, 'create'])->name('leagues.create')->middleware('auth');
    Route::post('/leagues', [LeagueController::class, 'store'])->name('leagues.store')->middleware('auth');
});

Route::get('/leagues/{league}', [LeagueController::class, 'show'])->name('leagues.show');
Route::delete('/leagues/{league}', [LeagueController::class, 'destroy'])->name('leagues.destroy')->middleware('auth');
Route::get('/leagues/{league}/divisions/{division}', [LeagueController::class, 'showDivision'])->name('leagues.divisions.show');
Route::get('/leagues/{league}/edit', [LeagueController::class, 'edit'])->name('leagues.edit')->middleware('auth');
Route::put('/leagues/{league}', [LeagueController::class, 'update'])->name('leagues.update')->middleware('auth');
Route::get('/leagues/{league}/roster', [LeagueController::class, 'roster'])->name('leagues.roster')->middleware('auth');
Route::post('/leagues/{league}/roster', [LeagueController::class, 'assignPlayer'])->name('leagues.roster.assign')->middleware('auth');
Route::delete('/leagues/{league}/roster', [LeagueController::class, 'removePlayer'])->name('leagues.roster.remove')->middleware('auth');
Route::patch('/leagues/{league}/roster/capacity', [LeagueController::class, 'updateDivisionCapacity'])->name('leagues.roster.capacity')->middleware('auth');
Route::get('/leagues/{league}/relatedUsers', [LeagueController::class, 'relatedUsers'])->name('leagues.relatedUsers')->middleware('auth');
Route::post('/leagues/{league}/relatedUsers/add', [LeagueController::class, 'addRelatedUser'])->name('leagues.relatedUsers.add')->middleware('auth');
Route::post('/leagues/{league}/relatedUsers/invitations/{invitation}/cancel', [LeagueController::class, 'cancelRelatedUserInvitation'])
    ->whereNumber('invitation')
    ->name('leagues.relatedUsers.invitations.cancel')
    ->middleware('auth');
Route::delete('/leagues/{league}/relatedUsers/remove', [LeagueController::class, 'removeRelatedUser'])->name('leagues.relatedUsers.remove')->middleware('auth');
Route::get('/leagues/{league}/guests', [LeagueController::class, 'guests'])->name('leagues.guests')->middleware('auth');
Route::post('/leagues/{league}/guests/add', [LeagueController::class, 'addGuest'])->name('leagues.guests.add')->middleware('auth');
Route::delete('/leagues/{league}/guests/remove', [LeagueController::class, 'removeGuest'])->name('leagues.guests.remove')->middleware('auth');

Route::get('/leagues/{league}/seasons/create', [LeagueSeasonController::class, 'create'])->name('league-seasons.create')->middleware('auth');
Route::post('/leagues/{league}/seasons', [LeagueSeasonController::class, 'store'])->name('league-seasons.store')->middleware('auth');
Route::get('/league-seasons/{leagueSeason}', [LeagueSeasonController::class, 'show'])->name('league-seasons.show');
Route::post('/league-seasons/{leagueSeason}/start', [LeagueSeasonController::class, 'start'])->name('league-seasons.start')->middleware('auth');
Route::post('/league-seasons/{leagueSeason}/advance', [LeagueSeasonController::class, 'advance'])->name('league-seasons.advance')->middleware('auth');
Route::post('/league-seasons/{leagueSeason}/withdraw', [LeagueSeasonController::class, 'withdraw'])->name('league-seasons.withdraw')->middleware('auth');
Route::post('/league-seasons/{leagueSeason}/cancel', [LeagueSeasonController::class, 'cancel'])->name('league-seasons.cancel')->middleware('auth');
Route::delete('/league-seasons/{leagueSeason}', [LeagueSeasonController::class, 'destroy'])->name('league-seasons.destroy')->middleware('auth');

Route::get('/league-games/{leagueGame}', [LeagueSeasonController::class, 'showGame'])->name('league-games.show');
Route::post('/league-games/{leagueGame}/result', [LeagueSeasonController::class, 'updateResult'])->name('league-games.result')->middleware('auth');
Route::post('/league-games/{leagueGame}/walkover', [LeagueSeasonController::class, 'walkover'])->name('league-games.walkover')->middleware('auth');
Route::post('/league-games/{leagueGame}/extend', [LeagueSeasonController::class, 'extend'])->name('league-games.extend')->middleware('auth');
Route::post('/league-games/{leagueGame}/cancel', [LeagueSeasonController::class, 'cancelGame'])->name('league-games.cancel')->middleware('auth');

Route::resource('seasons', SeasonController::class)->except(['destroy']);
Route::delete('/seasons/{season}', [SeasonController::class, 'destroy'])
    ->middleware('auth')
    ->name('seasons.destroy');
Route::prefix('seasons/{season}')->group(function () {
    Route::get('/admins', [SeasonController::class, 'admins'])->name('seasons.admins');
    Route::post('/admins/add', [SeasonController::class, 'addAdmin'])->name('seasons.admins.add');
    Route::delete('/admins/remove', [SeasonController::class, 'removeAdmin'])->name('seasons.admins.remove');
});

Route::resource('tournaments', TournamentController::class)->except(['destroy']);
Route::delete('/tournaments/{tournament}', [TournamentController::class, 'destroy'])
    ->middleware('auth')
    ->name('tournaments.destroy');
Route::prefix('tournaments/{tournament}')->group(function () {
    Route::get('/board', [TournamentController::class, 'board'])->name('tournaments.board');
    Route::get('/overlay-ticker', [GameViewController::class, 'tournamentOverlayTicker'])->name('tournaments.overlay-ticker');
    Route::get('/overlay-ticker/state', [GameViewController::class, 'tournamentOverlayTickerState'])->name('tournaments.overlay-ticker.state');
    Route::get('/groups-live', [TournamentController::class, 'groupsLive'])->name('tournaments.groups-live');
    Route::get('/playoff-live', [TournamentController::class, 'playoffLive'])->name('tournaments.playoff-live');
    Route::get('/join-requests-live', [TournamentController::class, 'joinRequestsLive'])->name('tournaments.join-requests-live');
    Route::get('/admins', [TournamentController::class, 'admins'])->name('tournaments.admins');
    Route::post('/admins/add', [TournamentController::class, 'addAdmin'])->name('tournaments.admins.add');
    Route::delete('/admins/remove', [TournamentController::class, 'removeAdmin'])->name('tournaments.admins.remove');
    Route::get('/start', [TournamentController::class, 'start'])->name('tournaments.start');
    Route::post('/run', [TournamentController::class, 'runTournament'])->name('tournaments.run');
    Route::get('/playoff-formats', [\App\Http\Controllers\PlayoffRoundFormatController::class, 'edit'])->name('tournaments.playoff-formats');
    Route::post('/playoff-formats', [\App\Http\Controllers\PlayoffRoundFormatController::class, 'update'])->name('tournaments.playoff-formats.update');
    Route::post('/cancel', [TournamentController::class, 'cancel'])->name('tournaments.cancel');
    Route::get('/invitations/search', [TournamentController::class, 'searchInvitationUsers'])->name('tournaments.invitations.search');
    Route::post('/invitations/send', [TournamentController::class, 'sendInvitation'])->name('tournaments.invitations.send');
    Route::post('/invitations/join-self', [TournamentController::class, 'joinSelf'])->name('tournaments.invitations.join-self');
    Route::post('/invitations/bulk', [TournamentController::class, 'sendBulkInvitations'])->name('tournaments.invitations.bulk');
    Route::post('/invitations/{invitation}/cancel', [TournamentController::class, 'cancelInvitation'])->name('tournaments.invitations.cancel');
    Route::post('/invitations/{invitation}/remove', [TournamentController::class, 'removeParticipant'])->name('tournaments.invitations.remove');
    Route::post('/join-code/regenerate', [TournamentController::class, 'regenerateJoinCode'])->name('tournaments.join-code.regenerate');
    Route::post('/join-code/toggle', [TournamentController::class, 'toggleJoinCode'])->name('tournaments.join-code.toggle');
    Route::post('/tablet-login-code/regenerate', [TournamentController::class, 'regenerateTabletLoginCode'])->name('tournaments.tablet-login-code.regenerate');
    Route::post('/join-requests', [TournamentController::class, 'applyJoinRequest'])->name('tournaments.join-requests.store')->middleware('auth');
    Route::post('/organization-invite', [TournamentController::class, 'inviteParticipantToOrganization'])
        ->middleware('auth')
        ->name('tournaments.organization-invite');
    Route::post('/organization-attach-guest', [TournamentController::class, 'attachGuestParticipantToOrganization'])
        ->middleware('auth')
        ->name('tournaments.organization-attach-guest');
    Route::post('/join-requests/{joinRequest}/approve', [TournamentController::class, 'approveJoinRequest'])->name('tournaments.join-requests.approve');
    Route::post('/join-requests/{joinRequest}/reject', [TournamentController::class, 'rejectJoinRequest'])->name('tournaments.join-requests.reject');
    Route::post('/participants/guests/add', [TournamentController::class, 'addGuestParticipant'])->name('tournaments.participants.guests.add');
    Route::post('/participants/guests/create', [TournamentController::class, 'createGuestParticipant'])->name('tournaments.participants.guests.create');
    Route::delete('/participants/guests/remove', [TournamentController::class, 'removeGuestParticipant'])->name('tournaments.participants.guests.remove');
});
