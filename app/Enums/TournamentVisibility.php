<?php

namespace App\Enums;

enum TournamentVisibility: string
{
    case Public = 'public';
    case Organization = 'organization';
    case InviteOnly = 'invite_only';

    public function label(): string
    {
        return match ($this) {
            self::Public => 'Publiczny',
            self::Organization => 'Tylko organizacja',
            self::InviteOnly => 'Tylko zaproszeni',
        };
    }

    /** Etykieta chipa na listach — null dla publicznych (bez badge). */
    public function badgeLabel(): ?string
    {
        return $this === self::Public ? null : $this->label();
    }

    public function isRestricted(): bool
    {
        return $this !== self::Public;
    }

    public function countsTowardOfficialRecord(): bool
    {
        return $this === self::Public;
    }

    public function informalNotice(): ?string
    {
        if (! $this->isRestricted()) {
            return null;
        }

        return 'Turniej towarzyski — wyniki nie trafiają do oficjalnych statystyk i historii meczów na profilu.';
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
