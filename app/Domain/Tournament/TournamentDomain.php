<?php

namespace App\Domain\Tournament;

use App\Domain\AchievementDomain;
use App\Domain\Concerns\AssertsRelationsLoaded;
use App\Domain\Game\GroupGameDomain;
use App\Domain\GroupStandingDomain;
use App\Domain\SeasonDomain;
use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Enums\TournamentVisibility;
use App\Models\Organization\Organization;
use App\Models\Tournament\Tournament;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class TournamentDomain
{
    use AssertsRelationsLoaded;

    /** @var list<string> */
    private const RELATIONS = ['season', 'achievements', 'games', 'groupStandings', 'pointScheme'];

    /**
     * @param  Collection<AchievementDomain>  $achievements
     * @param  Collection<GroupGameDomain>  $games
     * @param  Collection<GroupStandingDomain>  $groupStandings
     * @param  list<int>|null  $groupAdvances
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly ?Carbon $date,
        public readonly ?SeasonDomain $season,
        public readonly ?Carbon $updatedAt,
        public readonly Collection $achievements,
        public readonly Collection $games,
        public readonly Collection $groupStandings,
        public readonly TournamentStatus $status,
        public readonly ?PointSchemeDomain $pointScheme,
        public readonly ?int $groupsCount = null,
        public readonly ?int $playoffBracketSize = null,
        public readonly ?array $groupAdvances = null,
        public readonly ?int $tabletsCount = null,
        public readonly TournamentFormat $format = TournamentFormat::GroupsPlayoff,
        public readonly ?string $organizationName = null,
        public readonly ?string $organizationLogoPath = null,
        public readonly int $organizationLogoVersion = 0,
        public readonly ?string $description = null,
        public readonly TournamentVisibility $visibility = TournamentVisibility::Public,
    ) {}

    public static function fromEloquent(Tournament $tournament, array $with = []): self
    {
        self::assertRelationsLoaded($tournament, $with, self::RELATIONS);

        return new self(
            id: $tournament->id,
            name: $tournament->name,
            date: $tournament->date,
            season: in_array('season', $with) && $tournament->season
                ? SeasonDomain::fromEloquent($tournament->season, ['organization'])
                : null,
            updatedAt: $tournament->updated_at,
            achievements: in_array('achievements', $with)
                ? $tournament->achievements->map(fn ($achievement) => AchievementDomain::fromEloquent($achievement))->values()
                : collect(),
            games: in_array('games', $with)
                ? $tournament->games->map(fn ($game) => GroupGameDomain::fromEloquent($game))->values()
                : collect(),
            groupStandings: in_array('groupStandings', $with)
                ? $tournament->groupStandings->map(fn ($group) => GroupStandingDomain::fromEloquent($group))->values()
                : collect(),
            status: $tournament->status,
            pointScheme: in_array('pointScheme', $with) && $tournament->pointScheme
                ? PointSchemeDomain::fromEloquent(
                    $tournament->pointScheme,
                    with: in_array('pointScheme.rules', $with) ? ['rules'] : []
                )
                : null,
            groupsCount: $tournament->groups_count,
            playoffBracketSize: $tournament->playoff_bracket_size,
            groupAdvances: $tournament->group_advances,
            tabletsCount: $tournament->tablets_count,
            format: $tournament->format ?? TournamentFormat::GroupsPlayoff,
            organizationName: self::organizationName($tournament, $with),
            organizationLogoPath: self::organizationLogoPath($tournament, $with),
            organizationLogoVersion: self::organizationLogoVersion($tournament, $with),
            description: $tournament->description,
            visibility: $tournament->visibility ?? TournamentVisibility::Public,
        );
    }

    /**
     * @param  list<string>  $with
     */
    private static function hostOrganization(Tournament $tournament, array $with): ?Organization
    {
        if ($tournament->relationLoaded('organization') && $tournament->organization !== null) {
            return $tournament->organization;
        }

        if (! in_array('season', $with, true)) {
            return null;
        }

        return $tournament->season?->organization;
    }

    /**
     * @param  list<string>  $with
     */
    private static function organizationName(Tournament $tournament, array $with): ?string
    {
        $name = self::hostOrganization($tournament, $with)?->name;

        return is_string($name) && $name !== '' ? $name : null;
    }

    /**
     * @param  list<string>  $with
     */
    private static function organizationLogoPath(Tournament $tournament, array $with): ?string
    {
        $path = self::hostOrganization($tournament, $with)?->logo_path;

        return is_string($path) && $path !== '' ? $path : null;
    }

    /**
     * @param  list<string>  $with
     */
    private static function organizationLogoVersion(Tournament $tournament, array $with): int
    {
        if (self::organizationLogoPath($tournament, $with) === null) {
            return 0;
        }

        return (int) (self::hostOrganization($tournament, $with)?->updated_at?->getTimestamp() ?? 0);
    }

    /**
     * Ścieżki Eloquent do eager-load w Repository przed `fromEloquent($tournament, $with)`.
     * Metoda czysta (bez I/O) — tylko tłumaczy $with na relacje wymagane wewnętrznie
     * (np. `season` → `season.organization`, bo `SeasonDomain::fromEloquent` zawsze dociąga `organization`).
     *
     * @param  array<int, string>  $with
     * @return list<string>
     */
    public static function eagerLoadRelationsFor(array $with): array
    {
        $relations = array_intersect($with, self::RELATIONS);

        return array_values(array_map(
            fn (string $relation) => $relation === 'season' ? 'season.organization' : $relation,
            $relations,
        ));
    }

    /** Liczba graczy w drabince playoff. Null przed startem turnieju. */
    public function bracketSize(): ?int
    {
        return $this->playoffBracketSize;
    }

    public function hasStartConfiguration(): bool
    {
        return $this->groupsCount !== null
            && $this->playoffBracketSize !== null
            && is_array($this->groupAdvances)
            && $this->groupAdvances !== []
            && $this->tabletsCount !== null;
    }

    public function getDate(): ?string
    {
        return $this->date?->format('Y-m-d');
    }

    public function hostOrganizationName(): ?string
    {
        if (is_string($this->organizationName) && $this->organizationName !== '') {
            return $this->organizationName;
        }

        $fromSeason = $this->season?->organization?->name;

        return is_string($fromSeason) && $fromSeason !== '' ? $fromSeason : null;
    }

    public function hostLogoUrl(): ?string
    {
        if ($this->organizationLogoPath !== null) {
            $url = url('/storage/'.ltrim($this->organizationLogoPath, '/'));

            return $this->organizationLogoVersion > 0 ? $url.'?v='.$this->organizationLogoVersion : $url;
        }

        return $this->season?->organization?->logoUrl();
    }

    /** Nagłówek listy: „Organizacja – nazwa turnieju”, gdy organizacja jest znana. */
    public function displayTitle(): string
    {
        $organizationName = $this->hostOrganizationName();
        if ($organizationName !== null) {
            return $organizationName.' - '.$this->name;
        }

        return $this->name;
    }

    public function getPlayDateFormatted(): ?string
    {
        if ($this->date === null) {
            return null;
        }

        return $this->date->locale(app()->getLocale())->translatedFormat('j F Y');
    }

    public function getUpdatedAtDate(): string
    {
        return $this->updatedAt?->format('Y-m-d');
    }

    public function isStarted(): bool
    {
        return $this->status !== TournamentStatus::CREATED;
    }

    /** Nazwę można zmienić, dopóki turniej nie jest zakończony. */
    public function canEditDetails(): bool
    {
        return $this->status !== TournamentStatus::FINISHED;
    }

    /** Data rusza tylko przed startem. Anulowanie wraca do tego stanu. */
    public function canEditDate(): bool
    {
        return $this->status === TournamentStatus::CREATED;
    }

    /** Przypisanie do sezonu / odpięcie jest bezpieczne przed startem i po zakończeniu (nie w trakcie rozgrywek). */
    public function canChangeSeasonMembership(): bool
    {
        return in_array($this->status, [TournamentStatus::CREATED, TournamentStatus::FINISHED], true);
    }

    /** Czy admin może wyzerować rozgrywki i wrócić do ekranu startu. */
    public function canCancelPlay(): bool
    {
        return in_array($this->status, [TournamentStatus::GROUP, TournamentStatus::PLAYOFF], true);
    }

    public function showsTabletLoginCodes(): bool
    {
        return in_array($this->status, [TournamentStatus::GROUP, TournamentStatus::PLAYOFF], true);
    }

    public function hasPlayoffBracket(): bool
    {
        return in_array($this->status, [TournamentStatus::PLAYOFF, TournamentStatus::FINISHED]);
    }

    /** Drabinka jest do pokazania od startu, także z pustymi polami w fazie grupowej. */
    public function showsBracketPreview(): bool
    {
        if (! $this->isStarted()) {
            return false;
        }

        if ($this->hasPlayoffBracket() || $this->format->isEliminationOnly()) {
            return true;
        }

        return ($this->playoffBracketSize ?? 0) >= 2;
    }

    /** Faza grupowa albo playoff — strona WWW nasłuchuje końca turnieju. */
    public function isLiveOnWeb(): bool
    {
        return in_array($this->status, [TournamentStatus::GROUP, TournamentStatus::PLAYOFF], true);
    }

    /**
     * @return list<string>
     */
    public function allowedShowTabs(): array
    {
        return $this->format->isEliminationOnly()
            ? ['results', 'playoff', 'achievements']
            : ['results', 'playoff', 'groups', 'achievements'];
    }

    public function tracksSeasonPoints(): bool
    {
        return $this->season !== null && $this->pointScheme !== null;
    }

    /**
     * Domyślna zakładka strony turnieju: grupy w fazie grupowej, drabinka w playoff, wyniki po finale.
     */
    public function defaultShowTab(): string
    {
        return match ($this->status) {
            TournamentStatus::GROUP => $this->format->hasGroupStage() ? 'groups' : 'playoff',
            TournamentStatus::PLAYOFF => 'playoff',
            default => 'results',
        };
    }

    /** Czy turniej w bieżącym statusie może przejść do statusu $target (patrz `TournamentStatus::canTransitionTo`). */
    public function canTransitionTo(TournamentStatus $target): bool
    {
        return $this->status->canTransitionTo($target);
    }
}
