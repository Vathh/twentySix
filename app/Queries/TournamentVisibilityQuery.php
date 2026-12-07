<?php

namespace App\Queries;

use App\Enums\TournamentInvitationStatus;
use App\Enums\TournamentVisibility;
use App\Models\Tournament\Tournament;
use Illuminate\Database\Eloquent\Builder;

final class TournamentVisibilityQuery
{
    /**
     * @param  Builder<Tournament>  $query
     */
    public function applyVisibleTo(Builder $query, ?int $userId): void
    {
        $query->where(function (Builder $outer) use ($userId) {
            $outer->where('tournaments.visibility', TournamentVisibility::Public->value);

            if ($userId === null) {
                return;
            }

            $outer->orWhere(function (Builder $organization) use ($userId) {
                $organization->where('tournaments.visibility', TournamentVisibility::Organization->value)
                    ->where(function (Builder $access) use ($userId) {
                        $access->where(function (Builder $member) use ($userId) {
                            $member->where(function (Builder $oneOff) use ($userId) {
                                $oneOff->whereNotNull('tournaments.organization_id')
                                    ->whereExists(function ($related) use ($userId) {
                                        $related->selectRaw('1')
                                            ->from('organization_user')
                                            ->whereColumn('organization_user.organization_id', 'tournaments.organization_id')
                                            ->where('organization_user.user_id', $userId);
                                    });
                            })->orWhere(function (Builder $seasonHost) use ($userId) {
                                $seasonHost->whereNotNull('tournaments.season_id')
                                    ->whereExists(function ($related) use ($userId) {
                                        $related->selectRaw('1')
                                            ->from('seasons')
                                            ->join(
                                                'organization_user',
                                                'organization_user.organization_id',
                                                '=',
                                                'seasons.organization_id',
                                            )
                                            ->whereColumn('seasons.id', 'tournaments.season_id')
                                            ->where('organization_user.user_id', $userId);
                                    });
                            });
                        })->orWhereExists(function ($admin) use ($userId) {
                            $admin->selectRaw('1')
                                ->from('tournament_user_admin')
                                ->whereColumn('tournament_user_admin.tournament_id', 'tournaments.id')
                                ->where('tournament_user_admin.user_id', $userId);
                        })->orWhereExists(function ($seasonAdmin) use ($userId) {
                            $seasonAdmin->selectRaw('1')
                                ->from('seasons')
                                ->join('season_user_admin', 'season_user_admin.season_id', '=', 'seasons.id')
                                ->whereColumn('seasons.id', 'tournaments.season_id')
                                ->where('season_user_admin.user_id', $userId);
                        })->orWhereExists(function ($accepted) use ($userId) {
                            $accepted->selectRaw('1')
                                ->from('tournament_invitations')
                                ->whereColumn('tournament_invitations.tournament_id', 'tournaments.id')
                                ->where('tournament_invitations.user_id', $userId)
                                ->where(
                                    'tournament_invitations.status',
                                    TournamentInvitationStatus::ACCEPTED->value,
                                );
                        });
                    });
            });

            $outer->orWhere(function (Builder $inviteOnly) use ($userId) {
                $inviteOnly->where('tournaments.visibility', TournamentVisibility::InviteOnly->value)
                    ->where(function (Builder $access) use ($userId) {
                        $access->whereExists(function ($admin) use ($userId) {
                            $admin->selectRaw('1')
                                ->from('tournament_user_admin')
                                ->whereColumn('tournament_user_admin.tournament_id', 'tournaments.id')
                                ->where('tournament_user_admin.user_id', $userId);
                        })->orWhereExists(function ($seasonAdmin) use ($userId) {
                            $seasonAdmin->selectRaw('1')
                                ->from('seasons')
                                ->join('season_user_admin', 'season_user_admin.season_id', '=', 'seasons.id')
                                ->whereColumn('seasons.id', 'tournaments.season_id')
                                ->where('season_user_admin.user_id', $userId);
                        })->orWhereExists(function ($invite) use ($userId) {
                            $invite->selectRaw('1')
                                ->from('tournament_invitations')
                                ->whereColumn('tournament_invitations.tournament_id', 'tournaments.id')
                                ->where('tournament_invitations.user_id', $userId)
                                ->whereIn('tournament_invitations.status', [
                                    TournamentInvitationStatus::PENDING->value,
                                    TournamentInvitationStatus::ACCEPTED->value,
                                ]);
                        });
                    });
            });
        });
    }
}
