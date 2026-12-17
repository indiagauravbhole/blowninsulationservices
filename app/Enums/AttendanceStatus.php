<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum AttendanceStatus: string implements HasLabel, HasColor
{
    case Present         = 'Present';
    case HalfDay         = 'Half Day';
    case Absent          = 'Absent';
    case PresentWithOT   = 'Present with Overtime';
    case NationalHoliday = 'National Holiday';
    case HeadOffice      = 'Head Office';
    case Travelling      = 'Travelling';
    case PrivilegeLeave  = 'Privilege Leave';
    case CasualLeave     = 'Casual Leave';
    case SickLeave       = 'Sick Leave';
    case SiteTransfer    = 'Site Transfer';
    case OutOfDuty       = 'Out of Duty';

    // ── Filament label ──────────────────────────────────────────────────────

    public function getLabel(): string
    {
        return match ($this) {
            self::HalfDay   => 'Half Day (P/2)',
            self::OutOfDuty => 'Out on Duty',
            default         => $this->value,
        };
    }

    // ── Filament badge colour ───────────────────────────────────────────────

    public function getColor(): string
    {
        return match ($this) {
            self::Present, self::PresentWithOT => 'success',
            self::HalfDay                      => 'warning',
            self::Absent                       => 'danger',
            self::NationalHoliday              => 'info',
            self::OutOfDuty                    => 'gray',
            default                            => 'gray',
        };
    }

    // ── Short codes for the printed & exported muster sheet ─────────────────

    public function shortCode(): string
    {
        return match ($this) {
            self::Present         => 'P',
            self::HalfDay         => 'P/2',
            self::Absent          => 'A',
            self::PresentWithOT   => 'P+OT',
            self::NationalHoliday => 'NH',
            self::HeadOffice      => 'HO',
            self::Travelling      => 'TR',
            self::PrivilegeLeave  => 'PL',
            self::CasualLeave     => 'CL',
            self::SickLeave       => 'SL',
            self::SiteTransfer    => 'ST',
            self::OutOfDuty       => 'OD',
        };
    }

    // ── Business helpers ────────────────────────────────────────────────────

    /**
     * Numeric day weight counted toward working/paid days on the muster sheet.
     * Half Day counts as 0.5; Absent and Out on Duty count as 0.0; all other statuses count as 1.0.
     */
    public function dayWeight(): float
    {
        return match ($this) {
            self::HalfDay                 => 0.5,
            self::Absent, self::OutOfDuty => 0.0,
            default                       => 1.0,
        };
    }

    /** Counts as a working/paid day (full or half) on the muster sheet. */
    public function isPresent(): bool
    {
        return $this->dayWeight() > 0.0;
    }

    /** Does this status allow overtime entry? */
    public function allowsOvertime(): bool
    {
        return $this === self::PresentWithOT;
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    /** All statuses as [value => label] for Filament select options. */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $s) => [$s->value => $s->getLabel()])
            ->all();
    }
}