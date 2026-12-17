<?php

use App\Http\Controllers\ActivityEngagementController;
use App\Http\Controllers\Api\ActivityFeedController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\FriendshipController;
use App\Http\Controllers\Api\GameController;
use App\Http\Controllers\Api\GameDetailController;
use App\Http\Controllers\Api\HomeBriefController;
use App\Http\Controllers\Api\GameScoring\GroupGameScoringController;
use App\Http\Controllers\Api\GameScoring\LeagueGameScoringController;
use App\Http\Controllers\Api\GameScoring\PlayoffGameScoringController;
use App\Http\Controllers\Api\LeagueCatalogController;
use App\Http\Controllers\Api\LeagueGamePlayController;
use App\Http\Controllers\Api\LeagueInvitationController;
use App\Http\Controllers\Api\LeagueSeasonCatalogController;
use App\Http\Controllers\Api\MyCompetitionsController;
use App\Http\Controllers\Api\OrganizationController;
use App\Http\Controllers\Api\OrganizationInvitationController;
use App\Http\Controllers\Api\OrganizationManageController;
use App\Http\Controllers\Api\PlayerCareerController;
use App\Http\Controllers\Api\PlayerProfileController;
use App\Http\Controllers\Api\PushTokenController;
use App\Http\Controllers\Api\QuickGameController;
use App\Http\Controllers\Api\QuickGameFfaController;
use App\Http\Controllers\Api\QuickGameLobbyController;
use App\Http\Controllers\Api\SeasonController;
use App\Http\Controllers\Api\SeasonManageController;
use App\Http\Controllers\Api\TournamentCatalogController;
use App\Http\Controllers\Api\TournamentInvitationController;
use App\Http\Controllers\Api\TournamentJoinController;
use App\Http\Controllers\Api\TournamentManageController;
use App\Http\Controllers\Api\TrainingCatalogController;
use App\Http\Controllers\Api\TrainingChallengeController;
use App\Http\Controllers\Api\TrainingDefinitionController;
use App\Http\Controllers\Api\TrainingEventController;
use App\Http\Controllers\Api\TrainingFavoriteController;
use App\Http\Controllers\Api\TrainingGameController;
use App\Http\Controllers\Api\TrainingHistoryWipeController;
use App\Http\Controllers\Api\TrainingProgressController;
use App\Http\Controllers\Api\TrainingSessionController;
use App\Http\Controllers\FeedModerationController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'tournamentLogin'])
    ->middleware('throttle:tablet-login'); // kod turnieju – do sędziowania
Route::post('/account/login', [AuthController::class, 'login'])
    ->middleware('throttle:account-login');   // email + hasło – konto gracza
Route::post('/register', [AuthController::class, 'register']);
Route::post('/email/verification-notification', [AuthController::class, 'resendVerificationEmail'])
    ->middleware('throttle:6,1');
Route::post('/account/forgot-password', [AuthController::class, 'forgotPassword'])
    ->middleware('throttle:password-reset');
Route::post('/account/reset-password', [AuthController::class, 'resetPassword'])
    ->middleware('throttle:password-reset');

Route::get('/players/{player}/feed', [ActivityFeedController::class, 'profile'])
    ->whereNumber('player');

Route::middleware(['auth:sanctum', 'not.banned'])->prefix('account')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/session/refresh', [AuthController::class, 'refreshSession']);
    Route::put('/password', [AuthController::class, 'changePassword']);
    Route::post('/terms', [AuthController::class, 'acceptTerms']);
    Route::delete('/', [AuthController::class, 'destroyAccount'])
        ->middleware('throttle:account-login');
});

// Wynik quick game online finalizuje silnik FFA; ten endpoint tylko dla achievementów po meczu.

Route::middleware(['auth:sanctum', 'not.banned'])->group(function () {

    Route::put('/push-tokens', [PushTokenController::class, 'upsert']);
    Route::delete('/push-tokens', [PushTokenController::class, 'destroy']);

    Route::get('/me/competitions', [MyCompetitionsController::class, 'index']);
    Route::get('/home/brief', [HomeBriefController::class, 'show']);

    Route::get('/blocks', [FeedModerationController::class, 'blocked']);
    Route::post('/blocks', [FeedModerationController::class, 'block']);
    Route::delete('/blocks', [FeedModerationController::class, 'unblock']);
    Route::post('/reports', [FeedModerationController::class, 'report']);

    Route::get('/feed', [ActivityFeedController::class, 'home']);
    Route::get('/feed/preferences', [ActivityFeedController::class, 'preferences']);
    Route::put('/feed/preferences', [ActivityFeedController::class, 'updatePreferences']);
    Route::get('/feed/follows', [ActivityFeedController::class, 'followState']);
    Route::post('/feed/follows', [ActivityFeedController::class, 'follow']);
    Route::delete('/feed/follows', [ActivityFeedController::class, 'unfollow']);
    Route::get('/feed/activities/{activity}/comments', [ActivityEngagementController::class, 'comments'])
        ->whereNumber('activity');
    Route::post('/feed/activities/{activity}/comments', [ActivityEngagementController::class, 'storeComment'])
        ->whereNumber('activity');
    Route::delete('/feed/comments/{comment}', [ActivityEngagementController::class, 'destroyComment'])
        ->whereNumber('comment');
    Route::put('/feed/activities/{activity}/reaction', [ActivityEngagementController::class, 'react'])
        ->whereNumber('activity');
    Route::put('/feed/comments/{comment}/reaction', [ActivityEngagementController::class, 'reactToComment'])
        ->whereNumber('comment');
    Route::post('/organizations/{organization}/leave', [OrganizationInvitationController::class, 'leave']);

    Route::prefix('game')->group(function () {
        Route::post('/inProgress', [GameController::class, 'setStatusInProgress']);
        Route::post('/heartbeat', [GameController::class, 'heartbeat']);
        Route::post('/release', [GameController::class, 'releaseLock']);
        Route::post('/update', [GameController::class, 'update']);
        Route::get('/active', [GameController::class, 'getActiveGames']);
        Route::get('/remaining-groups', [GameController::class, 'getRemainingGroups']);
    });

    Route::get('/games/{type}/{id}', [GameDetailController::class, 'show'])
        ->whereNumber('id')
        ->where('type', 'quick|group|playoff|league');
    Route::get('/games/{type}/{id}/head-to-head', [GameDetailController::class, 'headToHead'])
        ->whereNumber('id')
        ->where('type', 'quick|group|playoff|league');

    Route::prefix('group-games/{game}')->whereNumber('game')->group(function () {
        Route::get('/scoring/state', [GroupGameScoringController::class, 'state']);
        Route::post('/legs', [GroupGameScoringController::class, 'startLeg']);
        Route::post('/legs/{leg}/visits', [GroupGameScoringController::class, 'recordVisit'])->whereNumber('leg');
        Route::post('/legs/{leg}/visits/undo', [GroupGameScoringController::class, 'undoVisit'])->whereNumber('leg');
        Route::post('/legs/{leg}/close', [GroupGameScoringController::class, 'closeLeg'])->whereNumber('leg');
    });

    Route::prefix('playoff-games/{playoffGame}')->whereNumber('playoffGame')->group(function () {
        Route::get('/scoring/state', [PlayoffGameScoringController::class, 'state']);
        Route::post('/legs', [PlayoffGameScoringController::class, 'startLeg']);
        Route::post('/legs/{leg}/visits', [PlayoffGameScoringController::class, 'recordVisit'])->whereNumber('leg');
        Route::post('/legs/{leg}/visits/undo', [PlayoffGameScoringController::class, 'undoVisit'])->whereNumber('leg');
        Route::post('/legs/{leg}/close', [PlayoffGameScoringController::class, 'closeLeg'])->whereNumber('leg');
    });

    Route::get('/league-games/mine', [LeagueGamePlayController::class, 'mine']);
    Route::get('/league-games/invitations', [LeagueGamePlayController::class, 'invitations']);
    Route::prefix('league-games/{leagueGame}')->whereNumber('leagueGame')->group(function () {
        Route::get('/', [LeagueGamePlayController::class, 'show']);
        Route::post('/open-lobby', [LeagueGamePlayController::class, 'openLobby']);
        Route::post('/accept', [LeagueGamePlayController::class, 'accept']);
        Route::post('/reject', [LeagueGamePlayController::class, 'reject']);
        Route::post('/cancel', [LeagueGamePlayController::class, 'cancel']);
        Route::post('/start', [LeagueGamePlayController::class, 'start']);
        Route::get('/scoring/state', [LeagueGameScoringController::class, 'state']);
        Route::post('/legs', [LeagueGameScoringController::class, 'startLeg']);
        Route::post('/legs/{leg}/visits', [LeagueGameScoringController::class, 'recordVisit'])->whereNumber('leg');
        Route::post('/legs/{leg}/visits/undo', [LeagueGameScoringController::class, 'undoVisit'])->whereNumber('leg');
        Route::post('/legs/{leg}/close', [LeagueGameScoringController::class, 'closeLeg'])->whereNumber('leg');
    });

    Route::prefix('friends')->group(function () {
        Route::post('/add', [FriendshipController::class, 'addFriend']);
        Route::delete('/remove', [FriendshipController::class, 'removeFriend']);
        Route::get('/', [FriendshipController::class, 'getFriends']);
        Route::post('/invite', [FriendshipController::class, 'sendInvitation']);
        Route::post('/accept', [FriendshipController::class, 'acceptInvitation']);
        Route::post('/reject', [FriendshipController::class, 'rejectInvitation']);
        Route::get('/invitations/received', [FriendshipController::class, 'getReceivedInvitations']);
        Route::get('/invitations/sent', [FriendshipController::class, 'getSentInvitations']);
    });

    Route::prefix('users')->group(function () {
        Route::get('/search', [FriendshipController::class, 'searchUsers']);
    });

    Route::prefix('players')->group(function () {
        Route::get('/{player}', [PlayerProfileController::class, 'show'])->whereNumber('player');
        Route::put('/{player}', [PlayerProfileController::class, 'update'])->whereNumber('player');
        Route::post('/{player}/avatar', [PlayerProfileController::class, 'storeAvatar'])->whereNumber('player');
        Route::delete('/{player}/avatar', [PlayerProfileController::class, 'destroyAvatar'])->whereNumber('player');
        Route::get('/{player}/games', [PlayerProfileController::class, 'games'])->whereNumber('player');
        Route::get('/{player}/head-to-head', [PlayerProfileController::class, 'headToHead'])->whereNumber('player');
        Route::get('/{player}/badges/compare', [PlayerProfileController::class, 'compareBadges'])->whereNumber('player');
        Route::get('/{player}/career', [PlayerCareerController::class, 'show'])->whereNumber('player');
    });

    Route::post('/training/games', [TrainingGameController::class, 'store']);
    Route::post('/training/definitions', [TrainingDefinitionController::class, 'store']);
    Route::post('/training/definitions/{definition}/activate', [TrainingDefinitionController::class, 'activate'])
        ->whereNumber('definition');
    Route::post('/training/sessions', [TrainingSessionController::class, 'store']);
    Route::get('/training/sessions', [TrainingSessionController::class, 'index']);
    Route::delete('/training/history', [TrainingHistoryWipeController::class, 'destroy']);
    Route::get('/training/sessions/{session}', [TrainingSessionController::class, 'show'])
        ->whereNumber('session');
    Route::post('/training/sessions/{session}/publish', [TrainingChallengeController::class, 'publish'])
        ->whereNumber('session');
    Route::delete('/training/challenges/{definition}/publication', [TrainingChallengeController::class, 'withdraw'])
        ->whereNumber('definition');
    Route::get('/training/challenges/{definition}/ranking', [TrainingChallengeController::class, 'ranking'])
        ->whereNumber('definition');
    Route::get('/training/challenges/{definition}/attempts', [TrainingChallengeController::class, 'attempts'])
        ->whereNumber('definition');
    Route::get('/training/records', [TrainingProgressController::class, 'records']);
    Route::get('/training/medals', [TrainingProgressController::class, 'medals']);
    Route::get('/training/analysis', [TrainingProgressController::class, 'analysis']);
    Route::get('/training/skill-stats', [TrainingProgressController::class, 'skillStats']);
    Route::get('/training/sector-stats', [TrainingProgressController::class, 'sectorStats']);
    Route::get('/training/catalog/{kind}', [TrainingCatalogController::class, 'index'])
        ->whereIn('kind', ['exercises', 'plans', 'challenges', 'events']);
    Route::post('/training/events/{definition}/attempts', [TrainingEventController::class, 'start'])
        ->whereNumber('definition');
    Route::get('/training/events/{definition}/attempts/current', [TrainingEventController::class, 'current'])
        ->whereNumber('definition');
    Route::post('/training/events/{definition}/attempts/{clientAttempt}/complete', [TrainingEventController::class, 'complete'])
        ->whereNumber('definition');
    Route::post('/training/events/{definition}/attempts/{clientAttempt}/abort', [TrainingEventController::class, 'abort'])
        ->whereNumber('definition');
    Route::get('/training/events/{definition}/classification', [TrainingEventController::class, 'classification'])
        ->whereNumber('definition');
    Route::get('/training/exercises/{exercise}', [TrainingCatalogController::class, 'showExercise'])
        ->where('exercise', '[a-z][a-z0-9_]{0,63}');
    Route::get('/training/challenges/{challenge}', [TrainingCatalogController::class, 'showChallenge'])
        ->where('challenge', '[a-z][a-z0-9_]{0,63}');
    Route::get('/training/definitions/{definition}', [TrainingCatalogController::class, 'show'])
        ->whereNumber('definition');
    Route::get('/training/favorites', [TrainingFavoriteController::class, 'index']);
    Route::post('/training/favorites', [TrainingFavoriteController::class, 'store']);
    Route::put('/training/favorites', [TrainingFavoriteController::class, 'update']);
    Route::delete('/training/favorites/exercises/{exercise}', [TrainingFavoriteController::class, 'destroyExercise'])
        ->where('exercise', '[a-z][a-z0-9_]{0,63}');
    Route::delete('/training/favorites/{definition}', [TrainingFavoriteController::class, 'destroy'])
        ->whereNumber('definition');

    Route::prefix('quick-game')->group(function () {
        Route::post('/update', [QuickGameController::class, 'update']);
    });

    Route::get('/organizations', [OrganizationController::class, 'index']);
    Route::post('/organizations', [OrganizationManageController::class, 'store']);
    Route::get('/organizations/{organization}/manage', [OrganizationManageController::class, 'manage'])->whereNumber('organization');
    Route::put('/organizations/{organization}', [OrganizationManageController::class, 'update'])->whereNumber('organization');
    Route::post('/organizations/{organization}/logo', [OrganizationManageController::class, 'storeLogo'])->whereNumber('organization');
    Route::delete('/organizations/{organization}', [OrganizationManageController::class, 'destroy'])->whereNumber('organization');
    Route::get('/organizations/{organization}/users', [OrganizationManageController::class, 'searchUsers'])->whereNumber('organization');
    Route::post('/organizations/{organization}/related-users', [OrganizationManageController::class, 'invite'])->whereNumber('organization');
    Route::post('/organizations/{organization}/join-request', [\App\Http\Controllers\Api\OrganizationController::class, 'applyJoinRequest'])->whereNumber('organization');
    Route::post('/organizations/{organization}/join-requests/{joinRequest}/approve', [OrganizationManageController::class, 'approveJoinRequest'])->whereNumber(['organization', 'joinRequest']);
    Route::post('/organizations/{organization}/join-requests/{joinRequest}/reject', [OrganizationManageController::class, 'rejectJoinRequest'])->whereNumber(['organization', 'joinRequest']);
    Route::post('/organizations/{organization}/related-users/invitations/{invitation}/cancel', [OrganizationManageController::class, 'cancelInvitation'])->whereNumber(['organization', 'invitation']);
    Route::post('/organizations/{organization}/related-users/remove', [OrganizationManageController::class, 'removeMember'])->whereNumber('organization');
    Route::post('/organizations/{organization}/guests', [OrganizationManageController::class, 'addGuest'])->whereNumber('organization');
    Route::post('/organizations/{organization}/guests/remove', [OrganizationManageController::class, 'removeGuest'])->whereNumber('organization');
    Route::post('/organizations/{organization}/admins', [OrganizationManageController::class, 'addAdmin'])->whereNumber('organization');
    Route::post('/organizations/{organization}/admins/remove', [OrganizationManageController::class, 'removeAdmin'])->whereNumber('organization');
    Route::post('/organizations/{organization}/seasons', [SeasonManageController::class, 'store'])->whereNumber('organization');
    Route::get('/organizations/{organization}', [OrganizationController::class, 'show'])->whereNumber('organization');
    Route::get('/leagues/{league}', [LeagueCatalogController::class, 'show'])->whereNumber('league');
    Route::get('/leagues/{league}/divisions/{division}', [LeagueCatalogController::class, 'showDivision'])
        ->whereNumber('league')
        ->whereNumber('division');
    Route::get('/league-seasons/{leagueSeason}', [LeagueSeasonCatalogController::class, 'show'])->whereNumber('leagueSeason');
    Route::get('/seasons', [SeasonController::class, 'index']);
    Route::get('/seasons/{season}/manage', [SeasonManageController::class, 'manage'])->whereNumber('season');
    Route::put('/seasons/{season}', [SeasonManageController::class, 'update'])->whereNumber('season');
    Route::delete('/seasons/{season}', [SeasonManageController::class, 'destroy'])->whereNumber('season');
    Route::post('/seasons/{season}/admins', [SeasonManageController::class, 'addAdmin'])->whereNumber('season');
    Route::post('/seasons/{season}/admins/remove', [SeasonManageController::class, 'removeAdmin'])->whereNumber('season');
    Route::get('/seasons/{season}', [SeasonController::class, 'show'])->whereNumber('season');
    Route::get('/seasons/{season}/standings', [SeasonController::class, 'standings'])->whereNumber('season');
    Route::get('/tournaments', [TournamentCatalogController::class, 'index']);
    Route::get('/tournaments/{tournament}', [TournamentCatalogController::class, 'show'])->whereNumber('tournament');
    Route::get('/tournaments/{tournament}/groups-live', [TournamentCatalogController::class, 'groupsLive'])->whereNumber('tournament');
    Route::get('/tournaments/{tournament}/playoff-live', [TournamentCatalogController::class, 'playoffLive'])->whereNumber('tournament');
    Route::get('/tournaments/{tournament}/setup', [TournamentManageController::class, 'setup'])->whereNumber('tournament');
    Route::get('/tournaments/{tournament}/users', [TournamentManageController::class, 'searchUsers'])->whereNumber('tournament');
    Route::post('/tournaments/{tournament}/invitations', [TournamentManageController::class, 'invite'])->whereNumber('tournament');
    Route::post('/tournaments/{tournament}/invitations/bulk', [TournamentManageController::class, 'inviteBulk'])->whereNumber('tournament');
    Route::post('/tournaments/{tournament}/join-code', [TournamentManageController::class, 'regenerateJoinCode'])->whereNumber('tournament');
    Route::post('/tournaments/{tournament}/join-code/toggle', [TournamentManageController::class, 'toggleJoinCode'])->whereNumber('tournament');
    Route::post('/tournaments/{tournament}/join-self', [TournamentManageController::class, 'joinSelf'])->whereNumber('tournament');
    Route::post('/tournaments/{tournament}/join-request', [TournamentManageController::class, 'applyJoin'])->whereNumber('tournament');
    Route::post('/tournaments/{tournament}/invitations/{invitation}/cancel', [TournamentManageController::class, 'cancelInvitation'])->whereNumber(['tournament', 'invitation']);
    Route::post('/tournaments/{tournament}/invitations/{invitation}/remove', [TournamentManageController::class, 'removeParticipant'])->whereNumber(['tournament', 'invitation']);
    Route::post('/tournaments/{tournament}/guests', [TournamentManageController::class, 'addGuest'])->whereNumber('tournament');
    Route::post('/tournaments/{tournament}/guests/related', [TournamentManageController::class, 'addRelatedGuest'])->whereNumber('tournament');
    Route::delete('/tournaments/{tournament}/guests', [TournamentManageController::class, 'removeGuest'])->whereNumber('tournament');
    Route::post('/tournaments/{tournament}/join-requests/{joinRequest}/approve', [TournamentManageController::class, 'approveJoinRequest'])->whereNumber(['tournament', 'joinRequest']);
    Route::post('/tournaments/{tournament}/join-requests/{joinRequest}/reject', [TournamentManageController::class, 'rejectJoinRequest'])->whereNumber(['tournament', 'joinRequest']);
    Route::post('/tournaments/{tournament}/start', [TournamentManageController::class, 'start'])->whereNumber('tournament');
    Route::get('/tournaments/{tournament}/playoff-formats', [\App\Http\Controllers\PlayoffRoundFormatController::class, 'showApi'])->whereNumber('tournament');
    Route::patch('/tournaments/{tournament}/playoff-formats', [\App\Http\Controllers\PlayoffRoundFormatController::class, 'updateApi'])->whereNumber('tournament');
    Route::post('/tournaments/{tournament}/tablet-code', [TournamentManageController::class, 'regenerateTabletCode'])->whereNumber('tournament');
    Route::get('/tournaments/{tournament}/admins', [TournamentManageController::class, 'admins'])->whereNumber('tournament');
    Route::get('/tournaments/{tournament}/admin-users', [TournamentManageController::class, 'searchAdmins'])->whereNumber('tournament');
    Route::post('/tournaments/{tournament}/admins', [TournamentManageController::class, 'addAdmin'])->whereNumber('tournament');
    Route::post('/tournaments/{tournament}/admins/remove', [TournamentManageController::class, 'removeAdmin'])->whereNumber('tournament');
    Route::post('/tournaments/{tournament}/cancel', [TournamentManageController::class, 'cancel'])->whereNumber('tournament');
    Route::put('/tournaments/{tournament}', [TournamentManageController::class, 'update'])->whereNumber('tournament');
    Route::delete('/tournaments/{tournament}', [TournamentManageController::class, 'destroy'])->whereNumber('tournament');
    Route::post('/organizations/{organization}/tournaments', [TournamentManageController::class, 'storeForOrganization'])->whereNumber('organization');
    Route::post('/seasons/{season}/tournaments', [TournamentManageController::class, 'storeForSeason'])->whereNumber('season');

    Route::prefix('tournaments/invitations')->group(function () {
        Route::get('/received', [TournamentInvitationController::class, 'received']);
        Route::post('/{invitationId}/accept', [TournamentInvitationController::class, 'accept'])->whereNumber('invitationId');
        Route::post('/{invitationId}/reject', [TournamentInvitationController::class, 'reject'])->whereNumber('invitationId');
        Route::post('/{invitationId}/withdraw', [TournamentInvitationController::class, 'withdraw'])->whereNumber('invitationId');
    });

    Route::prefix('organizations/invitations')->group(function () {
        Route::get('/received', [OrganizationInvitationController::class, 'received']);
        Route::post('/{invitationId}/accept', [OrganizationInvitationController::class, 'accept'])->whereNumber('invitationId');
        Route::post('/{invitationId}/reject', [OrganizationInvitationController::class, 'reject'])->whereNumber('invitationId');
    });

    Route::prefix('leagues/invitations')->group(function () {
        Route::get('/received', [LeagueInvitationController::class, 'received']);
        Route::post('/{invitationId}/accept', [LeagueInvitationController::class, 'accept'])->whereNumber('invitationId');
        Route::post('/{invitationId}/reject', [LeagueInvitationController::class, 'reject'])->whereNumber('invitationId');
    });

    Route::prefix('tournaments/join')->group(function () {
        Route::get('/{code}', [TournamentJoinController::class, 'preview'])->where('code', '[A-Za-z0-9]+');
        Route::post('/{code}', [TournamentJoinController::class, 'apply'])->where('code', '[A-Za-z0-9]+');
    });

    Route::prefix('quick-game/lobby')->group(function () {
        Route::post('/create', [QuickGameLobbyController::class, 'create']);
        Route::get('/invitations', [QuickGameLobbyController::class, 'myInvitations']);
        Route::get('/active-match', [QuickGameFfaController::class, 'activeMatch']);
        Route::post('/invitations/{invitationId}/reject', [QuickGameLobbyController::class, 'rejectInvitation']);
        Route::get('/{lobbyId}', [QuickGameLobbyController::class, 'get']);
        Route::patch('/{lobbyId}', [QuickGameLobbyController::class, 'updateSettings']);
        Route::post('/{lobbyId}/join', [QuickGameLobbyController::class, 'joinById']);
        Route::post('/{lobbyId}/leave', [QuickGameLobbyController::class, 'leave']);
        Route::post('/{lobbyId}/ready', [QuickGameLobbyController::class, 'setReady']);
        Route::post('/{lobbyId}/start', [QuickGameLobbyController::class, 'start']);
        Route::post('/{lobbyId}/invite', [QuickGameLobbyController::class, 'invite']);
        Route::post('/{lobbyId}/add-guest', [QuickGameLobbyController::class, 'addGuest']);
        Route::post('/{lobbyId}/rematch/intent', [QuickGameLobbyController::class, 'expressRematchIntent']);
        Route::post('/{lobbyId}/rematch', [QuickGameLobbyController::class, 'createRematch']);
        Route::get('/{lobbyId}/rematch', [QuickGameLobbyController::class, 'rematchStatus']);
        Route::get('/{lobbyId}/ffa/state', [QuickGameFfaController::class, 'state']);
        Route::post('/{lobbyId}/ffa/abort', [QuickGameFfaController::class, 'abort']);
        Route::post('/{lobbyId}/ffa/presence', [QuickGameFfaController::class, 'updatePresence']);
        Route::post('/{lobbyId}/ffa/visits', [QuickGameFfaController::class, 'recordVisit']);
        Route::post('/{lobbyId}/ffa/visits/undo', [QuickGameFfaController::class, 'undoVisit']);
        Route::post('/{lobbyId}/ffa/close-leg', [QuickGameFfaController::class, 'closeLeg']);
        Route::post('/{lobbyId}/ffa/cricket/visits', [QuickGameFfaController::class, 'recordCricketVisit']);
        Route::post('/{lobbyId}/ffa/cricket/visits/undo', [QuickGameFfaController::class, 'undoCricketDart']);
        Route::post('/{lobbyId}/ffa/cricket/darts', [QuickGameFfaController::class, 'recordCricketDart']);
        Route::post('/{lobbyId}/ffa/cricket/darts/undo', [QuickGameFfaController::class, 'undoCricketDart']);
        Route::post('/{lobbyId}/ffa/bob27/darts', [QuickGameFfaController::class, 'recordBob27Dart']);
        Route::post('/{lobbyId}/ffa/bob27/darts/undo', [QuickGameFfaController::class, 'undoBob27Dart']);
        Route::post('/{lobbyId}/ffa/atc/visits', [QuickGameFfaController::class, 'recordAtcVisit']);
        Route::post('/{lobbyId}/ffa/atc/visits/undo', [QuickGameFfaController::class, 'undoAtcVisit']);
        Route::post('/{lobbyId}/ffa/catch40/visits', [QuickGameFfaController::class, 'recordCatch40Visit']);
        Route::post('/{lobbyId}/ffa/catch40/visits/undo', [QuickGameFfaController::class, 'undoCatch40Visit']);
        Route::post('/{lobbyId}/ffa/cricket56/visits', [QuickGameFfaController::class, 'recordCricket56Visit']);
        Route::post('/{lobbyId}/ffa/cricket56/visits/undo', [QuickGameFfaController::class, 'undoCricket56Visit']);
    });

});
